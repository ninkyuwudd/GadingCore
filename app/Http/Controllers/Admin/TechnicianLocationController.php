<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Constants\Status;
use App\Entities\LocationTrackingLog;
use App\Entities\Service;
use App\Entities\User;
use App\Http\Controllers\Controller;
use App\Traits\ResponseAPI;
use Illuminate\Http\Request;

class TechnicianLocationController extends Controller
{
    use ResponseAPI;

    public function index(Request $request)
    {
        $request->validate(['branch_id' => 'nullable|exists:branches,id']);
        $user = auth()->user();
        abort_unless(in_array($user->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN, Role::TYPE_HEAD_TECH, Role::TYPE_TECH], true), 403);
        $branchId = $request->input('branch_id');
        $branchIds = null;
        if ($user->type !== Role::TYPE_SUPER_ADMIN) {
            $branchIds = $user->branches->pluck('id')->all();
            abort_if($branchId && !in_array($branchId, $branchIds, true), 403);
        }
        if ($branchId) $branchIds = [$branchId];

        $query = Service::query()->with(['latestGeoLocationLog', 'technician:id,name', 'customer:id,name'])
            ->whereNotNull('user_technician_id')
            ->whereIn('status', [Status::ONGOING, Status::ONGOING2, Status::PROCESSING, Status::VALIDATING])
            ->whereHas('latestGeoLocationLog', fn ($q) => $q->whereColumn('location_tracking_logs.user_id', 'services.user_technician_id'));
        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }
        if ($user->type === Role::TYPE_TECH) $query->where('user_technician_id', $user->id);

        $locations = $query->get()->map(function ($service) {
            $log = $service->latestGeoLocationLog;
            return [
                'service_id' => $service->id, 'booking_code' => $service->booking_code,
                'technician_id' => $service->user_technician_id, 'technician_name' => $service->technician?->name,
                'customer_name' => $service->customer?->name, 'status' => Status::$labels[$service->status] ?? 'undefined',
                'latitude' => $log->geo_latitude, 'longitude' => $log->geo_longitude,
                'accuracy_meters' => $log->accuracy_meters === null ? null : (float) $log->accuracy_meters,
                'location' => $log->location, 'recorded_at' => $log->recorded_at ? \Carbon\Carbon::parse($log->recorded_at)->toIso8601String() : null,
            ];
        })->values();
        return $this->success(trans('messages.success'), ['locations' => $locations]);
    }

    /**
     * Latest known position per technician (one row per technician, no
     * duplicates). Positions come from whatever the mobile app already sends:
     * the start-of-work photo (/processing) and the "Perbarui Lokasi Saya"
     * button (/geo-location). Technicians with no position yet are included
     * with null coordinates so the web can list them.
     */
    public function latestByTechnician(Request $request)
    {
        $request->validate(['branch_id' => 'nullable|exists:branches,id']);
        $user = auth()->user();
        abort_unless(in_array($user->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN, Role::TYPE_HEAD_TECH], true), 403);

        $branchId = $request->input('branch_id');
        $branchIds = null;
        if ($user->type !== Role::TYPE_SUPER_ADMIN) {
            $branchIds = $user->branches->pluck('id')->all();
            abort_if($branchId && !in_array($branchId, $branchIds, true), 403);
        }
        if ($branchId) $branchIds = [$branchId];

        $technicians = User::query()
            ->where('type', Role::TYPE_TECH)
            ->when($branchIds !== null, fn ($q) => $q->whereHas('branches', fn ($b) => $b->whereIn('branches.id', $branchIds)))
            ->with('branches:branches.id,branches.name')
            ->orderBy('name')
            ->get(['id', 'name', 'mobile_number', 'is_active']);
        $technicianIds = $technicians->pluck('id')->all();

        // Latest log per technician: a row for which no later row exists.
        $latestLogs = LocationTrackingLog::query()
            ->whereIn('user_id', $technicianIds)
            ->whereNotNull('recorded_at')
            ->whereNotNull('geo_latitude')
            ->whereNotNull('geo_longitude')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('location_tracking_logs as later_location')
                    ->whereColumn('later_location.user_id', 'location_tracking_logs.user_id')
                    ->whereNotNull('later_location.recorded_at')
                    ->whereNotNull('later_location.geo_latitude')
                    ->whereNotNull('later_location.geo_longitude')
                    ->where(function ($query) {
                        $query->whereColumn('later_location.recorded_at', '>', 'location_tracking_logs.recorded_at')
                            ->orWhere(function ($query) {
                                $query->whereColumn('later_location.recorded_at', 'location_tracking_logs.recorded_at')
                                    ->whereColumn('later_location.id', '>', 'location_tracking_logs.id');
                            });
                    });
            })
            ->with('service:id,booking_code')
            ->get()
            ->keyBy('user_id');

        $activeServices = Service::query()
            ->with('customer:id,name')
            ->whereIn('user_technician_id', $technicianIds)
            ->whereIn('status', [Status::ONGOING, Status::ONGOING2, Status::PROCESSING, Status::VALIDATING])
            // Only bookings of the viewer's branches (a technician can belong to several).
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->orderByDesc('updated_at')
            ->get(['id', 'booking_code', 'status', 'user_technician_id', 'user_customer_id'])
            ->groupBy('user_technician_id');

        $technicianLocations = $technicians->map(function ($technician) use ($latestLogs, $activeServices) {
            $log = $latestLogs->get($technician->id);
            return [
                'technician_id' => $technician->id,
                'technician_name' => $technician->name,
                'mobile_number' => $technician->mobile_number,
                'is_active' => (bool) $technician->is_active,
                'branches' => $technician->branches->pluck('name')->values(),
                'latitude' => $log ? (float) $log->geo_latitude : null,
                'longitude' => $log ? (float) $log->geo_longitude : null,
                'accuracy_meters' => $log && $log->accuracy_meters !== null ? (float) $log->accuracy_meters : null,
                'location' => $log?->location,
                'recorded_at' => $log ? \Carbon\Carbon::parse($log->recorded_at)->toIso8601String() : null,
                'recorded_for_booking_code' => $log?->service?->booking_code,
                'active_services' => ($activeServices->get($technician->id) ?? collect())->map(fn ($service) => [
                    'service_id' => $service->id,
                    'booking_code' => $service->booking_code,
                    'status' => Status::$labels[$service->status] ?? 'undefined',
                    'customer_name' => $service->customer?->name,
                ])->values(),
            ];
        })->values();

        return $this->success(trans('messages.success'), ['technicians' => $technicianLocations]);
    }
}
