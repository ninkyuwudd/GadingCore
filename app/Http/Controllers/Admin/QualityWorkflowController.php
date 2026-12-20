<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Constants\Status;
use App\Entities\Service;
use App\Http\Controllers\Controller;
use App\Traits\ResponseAPI;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class QualityWorkflowController extends Controller
{
    use ResponseAPI;

    private const COMPLAINTS = ['new', 'processing', 'waiting_customer', 'resolved', 'cancelled'];
    private const CLAIMS = ['pending', 'approved', 'rejected'];

    private function actor()
    {
        $actor = auth()->user();
        abort_unless($actor && in_array($actor->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN, Role::TYPE_HEAD_TECH], true), 403);
        return $actor;
    }

    private function scope($query, $actor, string $column = 's.branch_id')
    {
        if ($actor->type !== Role::TYPE_SUPER_ADMIN) $query->whereIn($column, $actor->branches()->pluck('branches.id'));
        return $query;
    }

    private function service(string $id, $actor): Service
    {
        $query = Service::query()->where('services.id', $id);
        return $this->scope($query, $actor, 'services.branch_id')->firstOrFail();
    }

    private function assignee(string $id, Service $service): void
    {
        $user = DB::table('users')->where('id', $id)->where('is_active', true)->first();
        abort_unless($user && in_array($user->type, [Role::TYPE_ADMIN, Role::TYPE_HEAD_TECH], true), 422, 'Penanggung jawab harus admin atau kepala teknisi aktif.');
        abort_unless($service->branch_id && DB::table('users_branches')->where('user_id', $id)->where('branch_id', $service->branch_id)->exists(), 422, 'Penanggung jawab harus berasal dari cabang service.');
    }

    private function params(Request $request): array
    {
        return $request->validate(['date_from' => 'required|date_format:Y-m-d', 'date_to' => 'required|date_format:Y-m-d|after_or_equal:date_from',
            'branch_ids' => 'nullable|array|max:100', 'branch_ids.*' => 'distinct|uuid|exists:branches,id', 'repeat_days' => 'nullable|integer|min:1|max:3650']);
    }

    private function reports(Request $request): array
    {
        $actor = $this->actor(); $params = $this->params($request);
        $base = fn ($table) => $this->scope(DB::table($table.' as x')->join('services as s', 's.id', '=', 'x.service_id')
            ->leftJoin('branches as b', 'b.id', '=', 's.branch_id')
            ->leftJoin('users as customer', 'customer.id', '=', 's.user_customer_id')
            ->where('s.created_at', '>=', $params['date_from'].' 00:00:00')
            ->where('s.created_at', '<', Carbon::parse($params['date_to'])->addDay()->startOfDay()), $actor);
        $complaints = $base('service_complaints')->leftJoin('users as assignee', 'assignee.id', '=', 'x.assigned_to');
        $claims = $base('service_warranty_claims')->join('services as prev', 'prev.id', '=', 'x.previous_service_id');
        if (!empty($params['branch_ids'])) { $complaints->whereIn('s.branch_id', $params['branch_ids']); $claims->whereIn('s.branch_id', $params['branch_ids']); }
        abort_if((clone $complaints)->count() > 5000 || (clone $claims)->count() > 5000, 422, 'Persempit periode laporan.');
        $policy = DB::table('service_warranty_policies')->where('effective_from', '<=', now())->orderByDesc('effective_from')->orderByDesc('id')->first();
        return ['filters' => $params, 'warranty_policy' => ['days' => (int) ($policy->days ?? 30), 'effective_from' => $policy->effective_from ?? null],
            // Report order: branch A–Z, then oldest first.
            'complaints' => \App\Support\ReportOrder::sort($complaints->get(['x.*', 's.booking_code', 'b.name as branch', 'customer.name as customer', 'assignee.name as assignee']), 'branch', 'created_at'),
            'claims' => \App\Support\ReportOrder::sort($claims->get(['x.*', 's.booking_code', 's.created_at as ordered_at', 'prev.booking_code as previous_booking', 'b.name as branch', 'customer.name as customer']), 'branch', 'created_at')];
    }

    public function index(Request $request)
    {
        $data = $this->reports($request);
        $actor = $this->actor(); $filters = $data['filters'];
        $end = Carbon::parse($filters['date_to'])->endOfDay()->min(now());
        $latestStatus = DB::table('service_logs as l')->select('l.service_status')->whereColumn('l.service_id', 's.id')
            ->where('l.timestamp', '<=', $end)->orderByDesc('l.timestamp')->orderByDesc('l.id')->limit(1);
        $orders = $this->scope(DB::table('services as s')->leftJoin('machines as m', 'm.id', '=', 's.machine_id')
            ->select('s.id', 's.booking_code', 's.machine_id', 's.created_at', 'm.name as machine')
            ->selectSub($latestStatus, 'historical_status')->whereNotNull('s.machine_id')
            ->where('s.created_at', '>=', $filters['date_from'].' 00:00:00')->where('s.created_at', '<=', $end), $actor);
        if (!empty($filters['branch_ids'])) $orders->whereIn('s.branch_id', $filters['branch_ids']);
        abort_if((clone $orders)->count() > 5000, 422, 'Persempit periode laporan.');
        $orders = $orders->get();
        $finished = $this->scope(DB::table('service_logs as l')->join('services as s', 's.id', '=', 'l.service_id')
            ->whereIn('s.machine_id', $orders->pluck('machine_id')->unique()->all())->where('l.service_status', Status::FINISHED)
            ->whereColumn('l.timestamp', '>=', 's.created_at')->where('l.timestamp', '<=', $end)
            ->selectRaw('s.id, s.booking_code, s.machine_id, MIN(l.timestamp) as finished_at')
            ->groupBy('s.id', 's.booking_code', 's.machine_id')->orderBy('finished_at'), $actor)->get()->groupBy('machine_id');
        $data['candidates'] = [];
        foreach ($orders as $order) {
            if (!in_array((int) $order->historical_status, [Status::PENDING, Status::ACCEPTED, Status::ONGOING, Status::ONGOING2, Status::PROCESSING, Status::VALIDATING, Status::FINISHED], true)) continue;
            $previous = ($finished[$order->machine_id] ?? collect())->last(fn ($item) => $item->id !== $order->id && Carbon::parse($item->finished_at)->lt(Carbon::parse($order->created_at)));
            if ($previous && Carbon::parse($previous->finished_at)->diffInSeconds(Carbon::parse($order->created_at)) <= ((int) ($filters['repeat_days'] ?? 30)) * 86400) {
                $data['candidates'][] = ['id' => $order->id, 'booking_code' => $order->booking_code, 'machine' => $order->machine, 'previous_id' => $previous->id, 'previous_booking' => $previous->booking_code];
            }
        }
        return $this->success('Berhasil', $data);
    }

    public function createComplaint(Request $request)
    {
        $actor = $this->actor();
        $data = $request->validate(['service_id' => 'required|uuid', 'review_id' => 'nullable|uuid', 'description' => 'required|string|max:5000', 'assigned_to' => 'required|uuid']);
        $service = $this->service($data['service_id'], $actor);
        $this->assignee($data['assigned_to'], $service);
        if (!empty($data['review_id'])) abort_unless(DB::table('service_reviews')->where('id', $data['review_id'])->where('service_id', $service->id)->exists(), 422, 'Review tidak sesuai dengan booking.');
        $id = (string) Str::uuid();
        DB::transaction(function () use ($data, $actor, $id) {
            DB::table('service_complaints')->insert(['id' => $id, 'service_id' => $data['service_id'], 'review_id' => $data['review_id'] ?? null, 'description' => $data['description'], 'status' => 'new', 'assigned_to' => $data['assigned_to'], 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('service_complaint_history')->insert(['complaint_id' => $id, 'actor_id' => $actor->id, 'status' => 'new', 'assigned_to' => $data['assigned_to'], 'note' => 'Komplain dibuat', 'created_at' => now(), 'updated_at' => now()]);
        });
        return $this->success('Komplain dibuat', ['id' => $id]);
    }

    public function updateComplaint(Request $request, string $id)
    {
        $actor = $this->actor();
        $data = $request->validate(['status' => ['required', Rule::in(self::COMPLAINTS)], 'assigned_to' => 'required|uuid', 'note' => 'nullable|string|max:5000']);
        if (in_array($data['status'], ['resolved', 'cancelled'], true)) abort_if(empty(trim($data['note'] ?? '')), 422, 'Hasil penyelesaian atau alasan pembatalan wajib diisi.');
        DB::transaction(function () use ($actor, $data, $id) {
            $record = DB::table('service_complaints')->where('id', $id)->lockForUpdate()->first(); abort_unless($record, 404);
            $service = $this->service($record->service_id, $actor); $this->assignee($data['assigned_to'], $service);
            abort_if(in_array($record->status, ['resolved', 'cancelled'], true), 422, 'Komplain yang sudah ditutup tidak dapat diubah.');
            DB::table('service_complaints')->where('id', $id)->update(['status' => $data['status'], 'assigned_to' => $data['assigned_to'],
                'resolution' => in_array($data['status'], ['resolved', 'cancelled'], true) ? $data['note'] : null,
                'resolved_at' => in_array($data['status'], ['resolved', 'cancelled'], true) ? now() : null, 'updated_at' => now()]);
            DB::table('service_complaint_history')->insert(['complaint_id' => $id, 'actor_id' => $actor->id, 'status' => $data['status'], 'assigned_to' => $data['assigned_to'], 'note' => $data['note'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        });
        return $this->success('Komplain diperbarui', []);
    }

    public function createClaim(Request $request)
    {
        $actor = $this->actor();
        $data = $request->validate(['service_id' => 'required|uuid', 'previous_service_id' => 'required|uuid', 'note' => 'nullable|string|max:5000', 'parts_warranty_note' => 'nullable|string|max:5000']);
        $current = $this->service($data['service_id'], $actor);
        // HO may compare branches; branch staff remain scoped to their branches.
        $previous = $this->service($data['previous_service_id'], $actor);
        abort_if($current->id === $previous->id || !$current->machine_id || $current->machine_id !== $previous->machine_id, 422, 'Service harus berbeda dan menggunakan mesin yang sama.');
        abort_if(in_array($current->status, [Status::REJECTED, Status::CANCELED], true), 422, 'Order yang dibatalkan atau ditolak tidak dapat menjadi klaim.');
        $finish = DB::table('service_logs')->where('service_id', $previous->id)->where('service_status', Status::FINISHED)->whereNotNull('timestamp')->orderBy('timestamp')->value('timestamp');
        abort_unless($finish && $previous->created_at && $current->created_at && Carbon::parse($finish)->gte($previous->created_at) && Carbon::parse($finish)->lt($current->created_at), 422, 'Service sebelumnya harus selesai sebelum order baru dibuat.');
        $days = (int) (DB::table('service_warranty_policies')->where('effective_from', '<=', $finish)->orderByDesc('effective_from')->orderByDesc('id')->value('days') ?? 30);
        $end = Carbon::parse($finish)->addDays($days)->endOfDay(); $id = (string) Str::uuid();
        DB::transaction(function () use ($actor, $data, $current, $previous, $finish, $end, $id, $days) {
            $locked = DB::table('services')->where('id', $current->id)->lockForUpdate()->first(); abort_unless($locked, 404);
            abort_if(DB::table('service_warranty_claims')->where('service_id', $current->id)->exists(), 422, 'Order ini sudah memiliki klaim.');
            DB::table('service_warranty_claims')->insert(['id' => $id, 'service_id' => $current->id, 'previous_service_id' => $previous->id, 'previous_finished_at' => $finish, 'warranty_end_at' => $end, 'warranty_days' => $days, 'status' => 'pending', 'note' => $data['note'] ?? null, 'parts_warranty_note' => $data['parts_warranty_note'] ?? null, 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('service_warranty_claim_history')->insert(['claim_id' => $id, 'actor_id' => $actor->id, 'status' => 'pending', 'note' => $data['note'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        });
        return $this->success('Klaim dicatat untuk pemeriksaan', ['id' => $id, 'warranty_end_at' => $end->format('Y-m-d H:i:s'), 'within_warranty' => $current->created_at->lte($end)]);
    }

    public function decideClaim(Request $request, string $id)
    {
        $actor = $this->actor();
        abort_unless(in_array($actor->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_HEAD_TECH], true), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['approved', 'rejected'])], 'same_issue' => 'nullable|boolean', 'note' => 'nullable|string|max:5000']);
        if ($data['status'] === 'rejected') abort_if(empty(trim($data['note'] ?? '')), 422, 'Alasan penolakan wajib diisi.');
        if ($data['status'] === 'approved') abort_unless($request->boolean('same_issue'), 422, 'Pastikan keluhan dan tindakan sama sebelum menerima klaim.');
        DB::transaction(function () use ($actor, $data, $id) {
            $claim = DB::table('service_warranty_claims')->where('id', $id)->lockForUpdate()->first(); abort_unless($claim, 404);
            $service = $this->service($claim->service_id, $actor);
            abort_unless($claim->status === 'pending', 422, 'Klaim sudah diputuskan.');
            if ($data['status'] === 'approved') abort_if($service->created_at->gt(Carbon::parse($claim->warranty_end_at)), 422, 'Order berada di luar masa garansi jasa.');
            DB::table('service_warranty_claims')->where('id', $id)->update(['status' => $data['status'], 'same_issue_confirmed' => $data['status'] === 'approved', 'note' => $data['note'] ?? null, 'decided_by' => $actor->id, 'decided_at' => now(), 'updated_at' => now()]);
            DB::table('service_warranty_claim_history')->insert(['claim_id' => $id, 'actor_id' => $actor->id, 'status' => $data['status'], 'note' => $data['note'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        });
        return $this->success('Keputusan klaim disimpan', []);
    }

    public function history(string $type, string $id)
    {
        $actor = $this->actor(); abort_unless(in_array($type, ['complaints', 'claims'], true), 404);
        $table = $type === 'complaints' ? 'service_complaints' : 'service_warranty_claims';
        $entry = DB::table($table)->where('id', $id)->first(); abort_unless($entry, 404);
        $this->service($entry->service_id, $actor);
        $history = $type === 'complaints' ? 'service_complaint_history' : 'service_warranty_claim_history';
        $key = $type === 'complaints' ? 'complaint_id' : 'claim_id';
        $query = DB::table($history.' as h')->leftJoin('users as u', 'u.id', '=', 'h.actor_id')->where('h.'.$key, $id)->orderBy('h.created_at')->orderBy('h.id');
        if ($type === 'complaints') $query->leftJoin('users as assignee', 'assignee.id', '=', 'h.assigned_to')->addSelect('assignee.name as assignee');
        return $this->success('Berhasil', $query->addSelect('h.*', 'u.name as actor')->get());
    }

    public function updatePolicy(Request $request)
    {
        $actor = $this->actor(); abort_unless($actor->type === Role::TYPE_SUPER_ADMIN, 403);
        $data = $request->validate(['days' => 'required|integer|min:1|max:3650']);
        DB::table('service_warranty_policies')->insert(['days' => (int) $data['days'], 'effective_from' => now(), 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
        return $this->success('Kebijakan berlaku untuk service yang selesai setelah perubahan', []);
    }

    public function export(Request $request)
    {
        $data = $this->reports($request); $book = new Spreadsheet();
        foreach (['Komplain' => $data['complaints'], 'Klaim Garansi' => $data['claims']] as $name => $rows) {
            $sheet = $name === 'Komplain' ? $book->getActiveSheet() : $book->createSheet(); $sheet->setTitle($name);
            $headers = $name === 'Komplain' ? ['Booking', 'Cabang saat ini', 'Pelanggan', 'Komplain', 'Status', 'Penanggung jawab', 'Hasil / alasan', 'Dibuat', 'Ditutup'] : ['Booking', 'Booking sebelumnya', 'Cabang saat ini', 'Pelanggan', 'Selesai sebelumnya', 'Akhir garansi jasa', 'Order baru', 'Keputusan', 'Catatan', 'Dicatat', 'Ketentuan sparepart'];
            $sheet->fromArray([$headers]); $sheet->getStyle('A1:J1')->getFont()->setBold(true); $sheet->freezePane('A2');
            foreach ($rows as $i => $r) {
                $values = $name === 'Komplain' ? [$r->booking_code, $r->branch, $r->customer, $r->description, $r->status, $r->assignee, $r->resolution, $r->created_at, $r->resolved_at] : [$r->booking_code, $r->previous_booking, $r->branch, $r->customer, $r->previous_finished_at, $r->warranty_end_at, $r->ordered_at, $r->status, $r->note, $r->created_at, $r->parts_warranty_note];
                foreach ($values as $j => $value) $sheet->setCellValueExplicit([$j + 1, $i + 2], (string) ($value ?? ''), DataType::TYPE_STRING);
            }
            foreach (range('A', 'J') as $column) $sheet->getColumnDimension($column)->setWidth(24);
        }
        DB::table('service_export_audits')->insert(['user_id' => auth()->id(), 'report' => 'quality_workflows', 'filters' => json_encode($data['filters']), 'created_at' => now(), 'updated_at' => now()]);
        return response()->streamDownload(function () use ($book) { try { (new Xlsx($book))->save('php://output'); } finally { $book->disconnectWorksheets(); } }, 'komplain-dan-garansi.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
