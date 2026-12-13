<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Constants\Status;
use App\Entities\LocationTrackingLog;
use App\Entities\Service;
use App\Entities\User;
use App\Entities\UserCustomer;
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

        $latestLogs = $this->latestLogsFor($technicianIds);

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

    /**
     * Statuses in which the assigned technician counts as "busy" (hidden on
     * the map, no location stored): from arriving and starting the work until
     * the customer approves it.
     */
    private const BUSY_STATUSES = [Status::PROCESSING, Status::VALIDATING];

    /**
     * Assigned but not yet arrived: the technician stays on the map as an
     * orange circle and keeps sending location.
     */
    private const ASSIGNED_STATUSES = [Status::ACCEPTED, Status::ONGOING, Status::ONGOING2];

    /**
     * POST /v1/admin/service/technician-locations/idle
     * Sent by the technician app when it is opened. The position is stored
     * only when the technician has no job; while busy nothing is stored
     * (the map shows the customer instead).
     */
    public function storeIdle(Request $request)
    {
        $user = auth()->user();
        abort_unless($user->type === Role::TYPE_TECH, 403);
        $request->validate([
            'geo_latitude' => 'required|numeric|between:-90,90',
            'geo_longitude' => 'required|numeric|between:-180,180',
            'accuracy_meters' => 'nullable|numeric|min:0',
        ]);

        $busy = Service::query()
            ->where('user_technician_id', $user->id)
            ->whereIn('status', self::BUSY_STATUSES)
            ->exists();
        if ($busy) {
            return $this->success(trans('messages.success'), ['stored' => false, 'reason' => 'busy']);
        }

        LocationTrackingLog::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'user_id' => $user->id,
            'service_id' => null,
            'service_status' => Status::UNDEFINED,
            'location' => 'Teknisi tidak bertugas',
            'geo_latitude' => $request->input('geo_latitude'),
            'geo_longitude' => $request->input('geo_longitude'),
            'accuracy_meters' => $request->input('accuracy_meters'),
            'recorded_at' => now()->format('Y-m-d H:i:s.u'),
        ]);
        // Keep the technician's own "last position" in step, as logGeoLocation does.
        $user->technician()->first()?->forceFill([
            'location' => 'Teknisi tidak bertugas',
            'geo_latitude' => $request->input('geo_latitude'),
            'geo_longitude' => $request->input('geo_longitude'),
        ])->save();

        return $this->success(trans('messages.success'), ['stored' => true]);
    }

    /**
     * GET /v1/admin/service/map-overview?branch_id=
     * Dashboard map: customers as triangles coloured by their booking state,
     * plus technicians (black circles) only while they have no job.
     *   green  = no active booking (new, finished, rejected, canceled)
     *   red    = ordered, accepted, technician assigned / on the way
     *   blue   = technician on site, work in progress
     *   yellow = work done, waiting for the customer's approval
     * Technicians: black = no job, orange = assigned but not yet on site,
     * hidden while working or waiting for approval.
     * A customer with several bookings gets the most urgent colour, so a new
     * request is never hidden (red > yellow > blue > green).
     */
    public function mapOverview(Request $request)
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

        // Open bookings (anything not finished / rejected / canceled).
        $openServices = Service::query()
            ->whereIn('status', [Status::PENDING, Status::ACCEPTED, Status::ONGOING, Status::ONGOING2, Status::PROCESSING, Status::VALIDATING])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->orderByDesc('updated_at')
            ->get(['id', 'booking_code', 'status', 'user_technician_id', 'user_customer_id']);

        // Customers of the branch(es), plus anyone with an open booking there.
        $customers = User::query()
            ->where('type', Role::TYPE_CUSTOMER)
            ->when($branchIds !== null, fn ($q) => $q->where(function ($q) use ($branchIds, $openServices) {
                $q->whereHas('branches', fn ($b) => $b->whereIn('branches.id', $branchIds))
                    ->orWhereIn('id', $openServices->pluck('user_customer_id')->filter()->unique()->values());
            }))
            ->with(['customer:user_id,geo_latitude,geo_longitude', 'profile:user_id,full_name,address_detail,address_city'])
            ->get(['id', 'name', 'mobile_number']);

        $rank = ['red' => 4, 'yellow' => 3, 'blue' => 2, 'green' => 1];
        $servicesByCustomer = $openServices->groupBy('user_customer_id');
        $technicianNames = User::query()
            ->whereIn('id', $openServices->pluck('user_technician_id')->filter()->unique()->values())
            ->pluck('name', 'id');

        $customerSummary = ['green' => 0, 'red' => 0, 'blue' => 0, 'yellow' => 0, 'without_location' => 0];
        $customerMarkers = [];
        foreach ($customers as $customer) {
            $color = 'green';
            $services = [];
            foreach ($servicesByCustomer->get($customer->id, collect()) as $service) {
                $serviceColor = $this->colorForService($service);
                if ($rank[$serviceColor] > $rank[$color]) $color = $serviceColor;
                $services[] = [
                    'service_id' => $service->id,
                    'booking_code' => $service->booking_code,
                    'status' => Status::$labels[$service->status] ?? 'undefined',
                    'color' => $serviceColor,
                    'technician_name' => $technicianNames->get($service->user_technician_id),
                ];
            }
            $customerSummary[$color]++;

            $lat = $customer->customer?->geo_latitude;
            $lng = $customer->customer?->geo_longitude;
            if ($lat === null || $lng === null || ((float) $lat === 0.0 && (float) $lng === 0.0)) {
                $customerSummary['without_location']++;
                continue;
            }
            $customerMarkers[] = [
                'customer_id' => $customer->id,
                'name' => $customer->profile?->full_name ?: $customer->name,
                'mobile_number' => $customer->mobile_number,
                'address' => trim(($customer->profile?->address_detail ?? '') . ', ' . ($customer->profile?->address_city ?? ''), ', '),
                'latitude' => (float) $lat,
                'longitude' => (float) $lng,
                'color' => $color,
                'services' => $services,
            ];
        }

        // Technicians: circle at the last known position, black when idle,
        // orange when assigned but not yet on site; hidden while busy.
        $technicians = User::query()
            ->where('type', Role::TYPE_TECH)
            ->where('is_active', 1)
            ->when($branchIds !== null, fn ($q) => $q->whereHas('branches', fn ($b) => $b->whereIn('branches.id', $branchIds)))
            ->orderBy('name')
            ->get(['id', 'name', 'mobile_number']);
        $busyIds = Service::query()
            ->whereIn('user_technician_id', $technicians->pluck('id'))
            ->whereIn('status', self::BUSY_STATUSES)
            ->pluck('user_technician_id')->unique()->flip();
        $assignedServices = Service::query()
            ->whereIn('user_technician_id', $technicians->pluck('id'))
            ->whereIn('status', self::ASSIGNED_STATUSES)
            ->get(['booking_code', 'user_technician_id'])
            ->groupBy('user_technician_id');
        $latestLogs = $this->latestLogsFor($technicians->pluck('id')->all());

        $technicianSummary = ['total' => $technicians->count(), 'busy' => 0, 'assigned' => 0, 'idle' => 0, 'idle_without_location' => 0];
        $technicianMarkers = [];
        foreach ($technicians as $technician) {
            if ($busyIds->has($technician->id)) {
                $technicianSummary['busy']++;
                continue;
            }
            $assigned = $assignedServices->get($technician->id);
            $technicianSummary[$assigned ? 'assigned' : 'idle']++;
            $log = $latestLogs->get($technician->id);
            if (!$log) {
                $technicianSummary['idle_without_location']++;
                continue;
            }
            $technicianMarkers[] = [
                'technician_id' => $technician->id,
                'name' => $technician->name,
                'status' => $assigned ? 'assigned' : 'idle',
                'booking_codes' => $assigned ? $assigned->pluck('booking_code')->values() : [],
                'mobile_number' => $technician->mobile_number,
                'latitude' => (float) $log->geo_latitude,
                'longitude' => (float) $log->geo_longitude,
                'recorded_at' => \Carbon\Carbon::parse($log->recorded_at)->toIso8601String(),
            ];
        }

        return $this->success(trans('messages.success'), [
            'customers' => $customerMarkers,
            'technicians' => $technicianMarkers,
            'summary' => ['customers' => $customerSummary, 'technicians' => $technicianSummary],
        ]);
    }

    private function colorForService($service): string
    {
        $status = (int) $service->status;
        if ($status === Status::PROCESSING) return 'blue';
        if ($status === Status::VALIDATING) return 'yellow';
        return 'red'; // ordered, accepted, assigned / on the way
    }

    /** Latest log per technician: a row for which no later row exists. */
    private function latestLogsFor(array $technicianIds)
    {
        return LocationTrackingLog::query()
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
    }
}
