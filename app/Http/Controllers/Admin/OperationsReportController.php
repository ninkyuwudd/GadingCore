<?php

namespace App\Http\Controllers\Admin;

use App\Support\ReportOrder;
use App\Constants\Role;
use App\Constants\Status;
use App\Http\Controllers\Controller;
use App\Traits\ResponseAPI;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class OperationsReportController extends Controller
{
    use ResponseAPI;

    private const ISSUES = ['print_quality' => 'Kualitas cetak', 'paper_jam' => 'Kertas macet', 'power' => 'Daya / tidak menyala', 'network' => 'Koneksi', 'mechanical' => 'Mekanis', 'other' => 'Lainnya'];
    private const ACTIONS = ['inspection' => 'Pemeriksaan', 'cleaning' => 'Pembersihan', 'adjustment' => 'Penyetelan', 'repair' => 'Perbaikan', 'replacement' => 'Penggantian komponen', 'installation' => 'Instalasi', 'other' => 'Lainnya'];

    private function authorizeHo(): void
    {
        abort_unless(auth()->user()?->type === Role::TYPE_SUPER_ADMIN, 403);
    }

    private function filters(Request $request): array
    {
        $this->authorizeHo();
        return $request->validate([
            'date_from' => 'required|date_format:Y-m-d|before_or_equal:today',
            'date_to' => 'required|date_format:Y-m-d|after_or_equal:date_from|before_or_equal:today',
            'branch_ids' => 'nullable|array|max:100', 'branch_ids.*' => 'distinct|exists:branches,id',
            'issue_category' => ['nullable', Rule::in(array_merge(array_keys(self::ISSUES), ['unclassified']))],
            'event_type' => ['nullable', Rule::in(['status', 'branch', 'export', 'classification', 'assignment'])],
            'issue_page' => 'nullable|integer|min:1', 'activity_page' => 'nullable|integer|min:1',
        ]);
    }

    private function issueRows(array $filters)
    {
        $query = DB::table('services as s')
            ->leftJoin('service_details as d', 'd.service_id', '=', 's.id')
            ->leftJoin('service_issue_classifications as c', 'c.service_id', '=', 's.id')
            ->leftJoin('branches as b', 'b.id', '=', 's.branch_id')
            ->leftJoin('machines as m', 'm.id', '=', 's.machine_id')
            ->leftJoin('users as customer', 'customer.id', '=', 's.user_customer_id')
            ->where('s.created_at', '>=', $filters['date_from'].' 00:00:00')
            ->where('s.created_at', '<', Carbon::parse($filters['date_to'])->addDay()->startOfDay());
        if (!empty($filters['branch_ids'])) $query->whereIn('s.branch_id', $filters['branch_ids']);
        if (($filters['issue_category'] ?? null) === 'unclassified') $query->whereNull('c.issue_category');
        elseif (!empty($filters['issue_category'])) $query->where('c.issue_category', $filters['issue_category']);
        abort_if((clone $query)->count() > 5000, 422, 'Terlalu banyak order; persempit periode atau cabang.');
        // Report order: branch A–Z, then oldest first.
        return ReportOrder::sort($query->get([
            's.id', 's.booking_code', 's.created_at', 'b.name as branch', 'customer.name as customer',
            'm.name as machine', 'm.serial_number', 'd.problem', 'd.description', 'c.issue_category', 'c.action_category',
        ])->map(fn ($r) => (array) $r), 'branch', 'created_at');
    }

    private function activityRows(array $filters)
    {
        $start = $filters['date_from'].' 00:00:00';
        $end = Carbon::parse($filters['date_to'])->addDay()->startOfDay();
        $branches = $filters['branch_ids'] ?? [];
        $event = $filters['event_type'] ?? null;
        $rows = collect();
        if (!$event || $event === 'status') {
            $q = DB::table('service_logs as l')->join('services as s', 's.id', '=', 'l.service_id')
                ->leftJoin('users as u', 'u.id', '=', 'l.user_id')->leftJoin('branches as b', 'b.id', '=', 's.branch_id')
                ->where('l.timestamp', '>=', $start)->where('l.timestamp', '<', $end);
            if ($branches) $q->whereIn('s.branch_id', $branches);
            abort_if((clone $q)->count() > 5000, 422, 'Terlalu banyak aktivitas; persempit periode.');
            foreach ($q->get(['l.id', 'l.timestamp as time', 'l.service_status', 'l.actor_role', 'u.name as actor', 's.booking_code', 'b.name as branch']) as $r) {
                $rows->push(['id' => 'status-'.$r->id, 'time' => $r->time, 'type' => 'status', 'actor' => $r->actor, 'actor_role' => $r->actor_role, 'booking' => $r->booking_code, 'branch' => $r->branch, 'detail' => 'Status tercatat: '.(Status::$labels[$r->service_status] ?? 'Tidak diketahui')]);
            }
        }
        if (!$event || $event === 'branch') {
            $q = DB::table('service_branch_history as h')->join('services as s', 's.id', '=', 'h.service_id')
                ->leftJoin('users as u', 'u.id', '=', 'h.user_id')->leftJoin('branches as old_branch', 'old_branch.id', '=', 'h.from_branch_id')
                ->leftJoin('branches as new_branch', 'new_branch.id', '=', 'h.to_branch_id')
                ->where('h.created_at', '>=', $start)->where('h.created_at', '<', $end);
            if ($branches) $q->where(fn ($q) => $q->whereIn('h.from_branch_id', $branches)->orWhereIn('h.to_branch_id', $branches));
            abort_if((clone $q)->count() > 5000, 422, 'Terlalu banyak aktivitas; persempit periode.');
            foreach ($q->get(['h.id', 'h.created_at as time', 'h.reason', 'u.name as actor', 's.booking_code', 'old_branch.name as old_branch', 'new_branch.name as branch']) as $r) {
                $rows->push(['id' => 'branch-'.$r->id, 'time' => $r->time, 'type' => 'branch', 'actor' => $r->actor, 'actor_role' => null, 'booking' => $r->booking_code, 'branch' => $r->branch, 'detail' => ($r->old_branch ?: 'Belum ditentukan').' → '.($r->branch ?: 'Tidak diketahui').($r->reason ? ': '.$r->reason : '')]);
            }
        }
        if (!$event || $event === 'classification') {
            $q = DB::table('service_classification_audits as a')->join('services as s', 's.id', '=', 'a.service_id')
                ->leftJoin('users as u', 'u.id', '=', 'a.user_id')->leftJoin('branches as b', 'b.id', '=', 's.branch_id')
                ->where('a.created_at', '>=', $start)->where('a.created_at', '<', $end);
            if ($branches) $q->whereIn('s.branch_id', $branches);
            abort_if((clone $q)->count() > 5000, 422, 'Terlalu banyak aktivitas; persempit periode.');
            foreach ($q->get(['a.id', 'a.created_at as time', 'a.old_issue', 'a.new_issue', 'a.old_action', 'a.new_action', 'u.name as actor', 's.booking_code', 'b.name as branch']) as $r) {
                $rows->push(['id' => 'classification-'.$r->id, 'time' => $r->time, 'type' => 'classification', 'actor' => $r->actor, 'actor_role' => null, 'booking' => $r->booking_code, 'branch' => $r->branch, 'detail' => 'Kerusakan: '.(self::ISSUES[$r->old_issue] ?? 'Belum dikategorikan').' → '.(self::ISSUES[$r->new_issue] ?? 'Belum dikategorikan').'; Tindakan: '.(self::ACTIONS[$r->old_action] ?? 'Belum dikategorikan').' → '.(self::ACTIONS[$r->new_action] ?? 'Belum dikategorikan')]);
            }
        }
        if (!$event || $event === 'assignment') {
            $q = DB::table('service_assignment_audits as a')->join('services as s', 's.id', '=', 'a.service_id')
                ->leftJoin('users as u', 'u.id', '=', 'a.user_id')->leftJoin('users as old_tech', 'old_tech.id', '=', 'a.previous_technician_id')
                ->leftJoin('users as new_tech', 'new_tech.id', '=', 'a.technician_id')->leftJoin('branches as b', 'b.id', '=', 's.branch_id')
                ->where('a.created_at', '>=', $start)->where('a.created_at', '<', $end);
            if ($branches) $q->whereIn('s.branch_id', $branches);
            abort_if((clone $q)->count() > 5000, 422, 'Terlalu banyak aktivitas; persempit periode.');
            foreach ($q->get(['a.id', 'a.created_at as time', 'u.name as actor', 's.booking_code', 'b.name as branch', 'old_tech.name as old_tech', 'new_tech.name as new_tech']) as $r) {
                $rows->push(['id' => 'assignment-'.$r->id, 'time' => $r->time, 'type' => 'assignment', 'actor' => $r->actor, 'actor_role' => null, 'booking' => $r->booking_code, 'branch' => $r->branch, 'detail' => 'Teknisi: '.($r->old_tech ?: 'Belum ditugaskan').' → '.($r->new_tech ?: 'Tidak diketahui')]);
            }
        }
        // An export can contain multiple branches; do not claim a specific branch.
        if (!$branches && (!$event || $event === 'export')) {
            $q = DB::table('service_export_audits as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->where('a.created_at', '>=', $start)->where('a.created_at', '<', $end);
            abort_if((clone $q)->count() > 5000, 422, 'Terlalu banyak aktivitas; persempit periode.');
            foreach ($q->get(['a.id', 'a.created_at as time', 'a.report', 'u.name as actor']) as $r) {
                $rows->push(['id' => 'export-'.$r->id, 'time' => $r->time, 'type' => 'export', 'actor' => $r->actor, 'actor_role' => null, 'booking' => null, 'branch' => null, 'detail' => 'Ekspor laporan: '.$r->report]);
            }
        }
        abort_if($rows->count() > 5000, 422, 'Terlalu banyak aktivitas; persempit periode.');
        return ReportOrder::sort($rows, 'branch', 'time');
    }

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $issues = $this->issueRows($filters);
        $activity = $this->activityRows($filters);
        $counts = $issues->countBy(fn ($r) => $r['issue_category'] ?? 'unclassified');
        $categories = collect(self::ISSUES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'count' => $counts[$key] ?? 0])->values()->all();
        $categories[] = ['key' => 'unclassified', 'label' => 'Belum dikategorikan', 'count' => $counts['unclassified'] ?? 0];
        return $this->success('Berhasil', ['filters' => $filters, 'issue_categories' => self::ISSUES, 'action_categories' => self::ACTIONS,
            'issue_counts' => $categories, 'issue_total' => $issues->count(), 'issues' => $issues->forPage((int) ($filters['issue_page'] ?? 1), 25)->values(),
            'activity_total' => $activity->count(), 'activity_counts' => $activity->countBy('type'), 'activities' => $activity->forPage((int) ($filters['activity_page'] ?? 1), 25)->values()]);
    }

    public function classify(Request $request, string $id)
    {
        $this->authorizeHo();
        $values = $request->validate(['issue_category' => ['present', 'nullable', Rule::in(array_keys(self::ISSUES))], 'action_category' => ['present', 'nullable', Rule::in(array_keys(self::ACTIONS))]]);
        DB::transaction(function () use ($id, $values) {
            abort_unless(DB::table('services')->where('id', $id)->lockForUpdate()->exists(), 404);
            $old = DB::table('service_issue_classifications')->where('service_id', $id)->first();
            if (($old->issue_category ?? null) === $values['issue_category'] && ($old->action_category ?? null) === $values['action_category']) return;
            DB::table('service_issue_classifications')->updateOrInsert(['service_id' => $id], [
                'issue_category' => $values['issue_category'], 'action_category' => $values['action_category'], 'updated_by' => auth()->id(),
                'created_at' => $old->created_at ?? now(), 'updated_at' => now(),
            ]);
            DB::table('service_classification_audits')->insert(['service_id' => $id, 'user_id' => auth()->id(), 'old_issue' => $old->issue_category ?? null,
                'new_issue' => $values['issue_category'], 'old_action' => $old->action_category ?? null, 'new_action' => $values['action_category'], 'created_at' => now(), 'updated_at' => now()]);
        });
        return $this->success('Kategori berhasil disimpan', []);
    }

    public function export(Request $request)
    {
        $filters = $this->filters($request);
        $kind = $request->validate(['kind' => ['required', Rule::in(['issues', 'activities'])]])['kind'];
        $rows = $kind === 'issues' ? $this->issueRows($filters) : $this->activityRows($filters);
        $book = new Spreadsheet(); $sheet = $book->getActiveSheet();
        $headers = $kind === 'issues' ? ['Booking', 'Dibuat', 'Cabang Saat Ini', 'Pelanggan', 'Mesin', 'Serial', 'Keluhan Asli', 'Deskripsi Service', 'Kategori Kerusakan', 'Kategori Tindakan'] : ['Waktu', 'Jenis', 'Petugas', 'Peran Saat Dicatat', 'Booking', 'Cabang', 'Rincian'];
        $sheet->setTitle($kind === 'issues' ? 'Jenis Kerusakan' : 'Aktivitas Sistem');
        $sheet->fromArray([$headers]); $sheet->getStyle('A1:J1')->getFont()->setBold(true); $sheet->freezePane('A2');
        foreach ($rows as $i => $r) {
            $values = $kind === 'issues' ? [$r['booking_code'], $r['created_at'], $r['branch'], $r['customer'], $r['machine'], $r['serial_number'], $r['problem'], $r['description'], self::ISSUES[$r['issue_category']] ?? 'Belum dikategorikan', self::ACTIONS[$r['action_category']] ?? 'Belum dikategorikan'] : [$r['time'], $r['type'], $r['actor'], $r['actor_role'], $r['booking'], $r['branch'], $r['detail']];
            foreach ($values as $j => $value) $sheet->setCellValueExplicit([$j + 1, $i + 2], (string) ($value ?? ''), DataType::TYPE_STRING);
        }
        foreach (range('A', 'J') as $column) $sheet->getColumnDimension($column)->setWidth(24);
        DB::table('service_export_audits')->insert(['user_id' => auth()->id(), 'report' => 'operations_'.$kind, 'filters' => json_encode($filters), 'created_at' => now(), 'updated_at' => now()]);
        return response()->streamDownload(function () use ($book) { try { (new Xlsx($book))->save('php://output'); } finally { $book->disconnectWorksheets(); } }, 'laporan-'.$kind.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
