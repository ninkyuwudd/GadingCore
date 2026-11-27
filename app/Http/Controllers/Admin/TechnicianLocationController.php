<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Constants\Status;
use App\Entities\Service;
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
            $query->whereHas('customer.branches', fn ($q) => $q->whereIn('branches.id', $branchIds));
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
}
