<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Constants\Status;
use App\Entities\Service;
use App\Entities\ServiceReview;
use App\Entities\User;
use App\Http\Controllers\Controller;
use App\Support\ReportOrder;
use App\Traits\ResponseAPI;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 *   GET /api/v1/admin/technician-status            dashboard: what each technician is doing now
 *   GET /api/v1/admin/technician/{id}/profile      technician profile: data, numbers, jobs, reviews
 *
 * Super Admin sees every branch; Admin and Kepala Teknisi their own branches.
 * Status: "service" = service started (incl. waiting for customer approval),
 * "assigned" = assigned but not started, "idle" = no open job. Same rules as
 * the dashboard map.
 */
class TechnicianOverviewController extends Controller
{
    use ResponseAPI;

    private const SERVICE_STATUSES = [Status::PROCESSING, Status::VALIDATING];
    private const ASSIGNED_STATUSES = [Status::ONGOING, Status::ONGOING2];

    private function viewer(): User
    {
        $user = auth()->user();
        abort_unless(in_array($user->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN, Role::TYPE_HEAD_TECH], true), 403);
        return $user;
    }

    /** null = every branch. */
    private function allowedBranches(User $viewer): ?array
    {
        return $viewer->type === Role::TYPE_SUPER_ADMIN ? null : $viewer->branches->pluck('id')->all();
    }

    private function time($value): ?string
    {
        return $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null;
    }

    /** Current state of each technician, from their open jobs. */
    private function currentStates($technicianIds): array
    {
        $open = Service::query()->with(['customer:id,name', 'logs' => fn ($q) => $q->orderBy('timestamp')])
            ->whereIn('user_technician_id', $technicianIds)
            ->whereIn('status', array_merge(self::SERVICE_STATUSES, self::ASSIGNED_STATUSES))
            ->get(['id', 'booking_code', 'status', 'user_technician_id', 'user_customer_id']);
        $lastDone = Service::query()->join('service_details as d', 'd.service_id', '=', 'services.id')
            ->whereIn('user_technician_id', $technicianIds)->whereNotNull('d.finish_datetime')
            ->groupBy('user_technician_id')->selectRaw('user_technician_id, MAX(d.finish_datetime) as finished_at')
            ->pluck('finished_at', 'user_technician_id');

        $states = [];
        foreach ($technicianIds as $id) {
            $jobs = $open->where('user_technician_id', $id);
            $current = $jobs->first(fn ($s) => in_array((int) $s->status, self::SERVICE_STATUSES, true))
                ?? $jobs->first();
            if (!$current) {
                $states[$id] = ['status' => 'idle', 'job' => null, 'since' => $this->time($lastDone[$id] ?? null), 'open_jobs' => 0];
                continue;
            }
            $isService = in_array((int) $current->status, self::SERVICE_STATUSES, true);
            $log = $current->logs->first(fn ($l) => in_array((int) $l->service_status, $isService ? [Status::PROCESSING] : self::ASSIGNED_STATUSES, true));
            $states[$id] = [
                'status' => $isService ? 'service' : 'assigned',
                'job' => ['id' => $current->id, 'booking_code' => $current->booking_code, 'customer' => $current->customer?->name,
                    'waiting_approval' => (int) $current->status === Status::VALIDATING],
                'since' => $this->time($log?->timestamp),
                'open_jobs' => $jobs->count(),
            ];
        }

        return $states;
    }

    public function status(Request $request)
    {
        $viewer = $this->viewer();
        $request->validate(['branch_id' => 'nullable|exists:branches,id', 'status' => 'nullable|in:idle,assigned,service']);
        $allowed = $this->allowedBranches($viewer);
        $branchId = $request->input('branch_id');
        abort_if($branchId && $allowed !== null && !in_array($branchId, $allowed, true), 403);
        $branchIds = $branchId ? [$branchId] : $allowed;

        $technicians = User::query()->with('branches:id,name,code')
            ->where('type', Role::TYPE_TECH)->where('is_active', true)
            ->when($branchIds !== null, fn ($q) => $q->whereHas('branches', fn ($b) => $b->whereIn('branches.id', $branchIds)))
            ->get(['id', 'name', 'mobile_number']);
        $states = $this->currentStates($technicians->pluck('id')->all());

        $rows = $technicians->map(fn ($t) => array_merge([
            'id' => $t->id, 'name' => $t->name, 'mobile_number' => $t->mobile_number,
            'branch' => $t->branches->sortBy('name')->pluck('name')->implode(', ') ?: 'Belum diketahui',
        ], $states[$t->id]));
        $counts = ['all' => $rows->count(), 'idle' => 0, 'assigned' => 0, 'service' => 0];
        foreach ($rows as $row) $counts[$row['status']]++;
        if ($request->filled('status')) $rows = $rows->where('status', $request->input('status'));
        // Branch A–Z, then name.
        $rows = $rows->sortBy(fn ($r) => [$r['branch'] === 'Belum diketahui' ? 1 : 0, mb_strtolower($r['branch']), mb_strtolower($r['name'])])->values();

        return $this->success('Berhasil', ['counts' => $counts, 'technicians' => $rows->all(), 'updated_at' => now()->format('Y-m-d H:i:s')]);
    }

    public function profile(Request $request, string $id)
    {
        $viewer = $this->viewer();
        $input = $request->validate([
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d|after_or_equal:date_from',
        ]);
        $technician = User::withTrashed()->with('branches:id,name,code')
            ->whereIn('type', [Role::TYPE_TECH, Role::TYPE_HEAD_TECH])->find($id);
        if (!$technician) return $this->error('Teknisi tidak ditemukan.', [], 404);
        $allowed = $this->allowedBranches($viewer);
        if ($allowed !== null && $technician->branches->pluck('id')->intersect($allowed)->isEmpty()) {
            return $this->error('Teknisi ini bukan dari cabang Anda.', [], 403);
        }

        $from = Carbon::parse($input['date_from'] ?? now()->startOfMonth()->format('Y-m-d'))->startOfDay();
        $to = Carbon::parse($input['date_to'] ?? now()->format('Y-m-d'))->endOfDay();
        $services = Service::query()->with(['branch:id,name', 'customer:id,name', 'detail', 'reviews', 'machine:id,name,serial_number'])
            ->where('user_technician_id', $id)
            ->where('services.created_at', '>=', $from)->where('services.created_at', '<=', $to)
            ->get();

        $finished = $services->filter(fn ($s) => (int) $s->status === Status::FINISHED);
        $durations = $finished->map(fn ($s) => $s->detail?->finish_datetime && $s->created_at
            ? $s->created_at->diffInMinutes(Carbon::parse($s->detail->finish_datetime)) : null)->filter();
        $reviews = ServiceReview::query()->with(['service:id,booking_code,user_customer_id,branch_id', 'service.customer:id,name'])
            ->whereIn('service_id', $services->pluck('id'))->get();
        $ratings = $reviews->pluck('rating')->filter(fn ($r) => is_numeric($r) && $r >= 1 && $r <= 5);

        $jobs = ReportOrder::sort($services->map(fn ($s) => [
            'id' => $s->id, 'booking_code' => $s->booking_code, 'created_at' => $this->time($s->created_at),
            'branch' => $s->branch?->name ?? 'Belum diketahui', 'customer' => $s->customer?->name,
            'machine' => $s->machine?->name, 'status' => Status::$labels[(int) $s->status] ?? 'undefined',
            'finished_at' => $this->time($s->detail?->finish_datetime),
            'rating' => ($r = $s->reviews->first()?->rating) && is_numeric($r) ? (float) $r : null,
        ]), 'branch', 'created_at')->all();

        $state = $technician->trashed() || !$technician->is_active
            ? ['status' => 'inactive', 'job' => null, 'since' => null, 'open_jobs' => 0]
            : $this->currentStates([$technician->id])[$technician->id];

        return $this->success('Berhasil', [
            'technician' => [
                'id' => $technician->id, 'name' => $technician->name, 'email' => $technician->email,
                'mobile_number' => $technician->mobile_number, 'type' => $technician->type,
                'is_active' => (bool) $technician->is_active && !$technician->trashed(),
                'branches' => $technician->branches->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'code' => $b->code])->values(),
            ],
            'current' => $state,
            'period' => ['date_from' => $from->format('Y-m-d'), 'date_to' => $to->format('Y-m-d')],
            'summary' => [
                'jobs' => $services->count(),
                'finished' => $finished->count(),
                'open' => $services->whereIn('status', [Status::ACCEPTED, Status::ONGOING, Status::ONGOING2, Status::PROCESSING, Status::VALIDATING])->count(),
                'canceled' => $services->whereIn('status', [Status::CANCELED, Status::REJECTED])->count(),
                'avg_rating' => $ratings->count() ? round($ratings->avg(), 2) : null,
                'review_count' => $ratings->count(),
                'avg_finish_hours' => $durations->count() ? round($durations->avg() / 60, 1) : null,
            ],
            'jobs' => $jobs,
            'reviews' => ReportOrder::sort($reviews->map(fn ($r) => [
                'id' => $r->id, 'booking_code' => $r->service?->booking_code, 'service_id' => $r->service_id,
                'customer' => $r->service?->customer?->name, 'branch' => $services->firstWhere('id', $r->service_id)?->branch?->name,
                'rating' => is_numeric($r->rating) ? (float) $r->rating : null, 'review' => $r->review,
                'created_at' => $this->time($r->created_at),
            ]), 'branch', 'created_at')->all(),
        ]);
    }
}
