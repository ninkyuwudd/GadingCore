<?php

namespace App\Http\Controllers\Admin;

use App\Support\ReportOrder;
use App\Constants\Role;
use App\Constants\Status;
use App\Entities\Service;
use App\Entities\ServiceReview;
use App\Http\Controllers\Controller;
use App\Traits\ResponseAPI;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AdvancedReportController extends Controller
{
    use ResponseAPI;

    private function buildReport(Request $request): array
    {
        abort_unless(auth()->user()->type === Role::TYPE_SUPER_ADMIN, 403);
        $input = $request->validate([
            'date_from' => 'required|date_format:Y-m-d|before_or_equal:today',
            'date_to' => 'required|date_format:Y-m-d|after_or_equal:date_from|before_or_equal:today',
            'branch_ids' => 'nullable|array|max:100', 'branch_ids.*' => 'distinct|exists:branches,id',
            'repeat_days' => 'nullable|integer|min:1|max:3650',
            'inactive_days' => 'nullable|integer|min:1|max:3650',
            'review_technician_id' => 'nullable|uuid|exists:users,id',
            'review_rating' => 'nullable|integer|between:1,5',
        ]);
        $input['repeat_days'] = $input['repeat_days'] ?? 30;
        $input['inactive_days'] = $input['inactive_days'] ?? 90;
        $from = Carbon::parse($input['date_from'])->startOfDay();
        $cutoff = Carbon::parse($input['date_to'])->endOfDay()->min(now());
        // Read history across branches to avoid calling a cross-branch customer new or inactive.
        $all = Service::query()->with(['customer:id,name', 'branch:id,name', 'machine:id,name,serial_number',
            'logs' => fn ($q) => $q->whereNotNull('timestamp')->where('timestamp', '<=', $cutoff)->orderBy('timestamp')->orderBy('id')])
            ->where('services.created_at', '<=', $cutoff)->orderBy('services.created_at')->orderBy('services.id')->get();
        $branches = $input['branch_ids'] ?? [];
        $scoped = $all->filter(fn ($s) => !$branches || in_array($s->branch_id, $branches, true));
        $orders = $scoped->filter(fn ($s) => $s->created_at && $s->created_at->gte($from));

        $customerHistory = $all->filter(fn ($s) => $s->user_customer_id)->groupBy('user_customer_id');
        $active = $orders->filter(fn ($s) => $s->user_customer_id)->groupBy('user_customer_id');
        $new = 0; $repeatCustomers = 0; $top = [];
        foreach ($active as $customerId => $periodOrders) {
            $history = $customerHistory[$customerId];
            $first = $history->first();
            $lastPeriod = $periodOrders->last();
            if ($first->created_at->gte($from)) $new++;
            if ($first->id !== $lastPeriod->id && $first->created_at->lt($lastPeriod->created_at)) $repeatCustomers++;
            $top[] = ['customer_id' => $customerId, 'name' => $lastPeriod->customer?->name ?? 'Tidak diketahui',
                'orders' => $periodOrders->count(), 'last_order' => $lastPeriod->created_at->format('Y-m-d H:i:s')];
        }
        usort($top, fn ($a, $b) => ($b['orders'] <=> $a['orders']) ?: strcmp($a['name'], $b['name']));
        $inactive = null;
        if (!empty($input['inactive_days'])) {
            $inactive = [];
            foreach ($scoped->filter(fn ($s) => $s->user_customer_id)->groupBy('user_customer_id') as $customerId => $unused) {
                $last = $customerHistory[$customerId]->last();
                $days = (int) floor($last->created_at->diffInSeconds($cutoff) / 86400);
                if ($days >= (int) $input['inactive_days']) $inactive[] = ['customer_id' => $customerId, 'name' => $last->customer?->name ?? 'Tidak diketahui',
                    'last_order' => $last->created_at->format('Y-m-d H:i:s'), 'days_since_order' => $days];
            }
            usort($inactive, fn ($a, $b) => $b['days_since_order'] <=> $a['days_since_order']);
        }

        $repeat = null; $repeatUnknown = 0; $repeatEligible = 0;
        if (!empty($input['repeat_days'])) {
            $finishedByMachine = [];
            foreach ($all as $service) {
                if (!$service->machine_id) continue;
                $finish = $service->logs->first(fn ($log) => (int) $log->service_status === Status::FINISHED);
                if ($finish && $service->created_at && Carbon::parse($finish->timestamp)->gte($service->created_at)) {
                    $finishedByMachine[$service->machine_id][] = ['id' => $service->id, 'code' => $service->booking_code, 'at' => Carbon::parse($finish->timestamp)];
                }
            }
            foreach ($finishedByMachine as &$history) usort($history, fn ($a, $b) => $a['at']->timestamp <=> $b['at']->timestamp);
            unset($history);
            $repeat = [];
            foreach ($orders as $order) {
                if (!$order->machine_id) continue;
                $lastLog = $order->logs->last();
                if (!$lastLog) { $repeatUnknown++; continue; }
                $status = (int) $lastLog->service_status;
                if (!in_array($status, [Status::PENDING, Status::ACCEPTED, Status::ONGOING, Status::ONGOING2, Status::PROCESSING, Status::VALIDATING, Status::FINISHED, Status::REJECTED, Status::CANCELED], true)) { $repeatUnknown++; continue; }
                if (in_array($status, [Status::REJECTED, Status::CANCELED], true)) continue;
                $repeatEligible++;
                $history = $finishedByMachine[$order->machine_id] ?? [];
                $low = 0; $high = count($history) - 1; $previous = null;
                while ($low <= $high) {
                    $middle = intdiv($low + $high, 2);
                    if ($history[$middle]['at']->lt($order->created_at)) {
                        $previous = $history[$middle]; $low = $middle + 1;
                    } else {
                        $high = $middle - 1;
                    }
                }
                if (!$previous) continue;
                $gapSeconds = $previous['at']->diffInSeconds($order->created_at);
                if ($gapSeconds > (int) $input['repeat_days'] * 86400) continue;
                $repeat[] = ['id' => $order->id, 'previous_id' => $previous['id'], 'booking_code' => $order->booking_code,
                    'customer' => $order->customer?->name, 'branch' => $order->branch?->name ?? 'Belum diketahui',
                    'machine' => $order->machine?->name, 'serial' => $order->machine?->serial_number,
                    'previous_booking' => $previous['code'], 'previous_finished_at' => $previous['at']->format('Y-m-d H:i:s'),
                    'ordered_at' => $order->created_at->format('Y-m-d H:i:s'), 'gap_days' => round($gapSeconds / 86400, 1)];
            }
        }

        $reviewQuery = ServiceReview::query()->with(['service.branch:id,name', 'service.customer:id,name', 'service.technician:id,name'])
            ->where('created_at', '>=', $from)->where('created_at', '<=', $cutoff)
            ->whereHas('service', function ($q) use ($branches, $input) { if ($branches) $q->whereIn('branch_id', $branches); if (!empty($input['review_technician_id'])) $q->where('user_technician_id', $input['review_technician_id']); });
        if (!empty($input['review_rating'])) $reviewQuery->where('rating', (int) $input['review_rating']);
        $reviews = $reviewQuery->orderBy('created_at', 'desc')->get();
        $valid = $reviews->filter(fn ($r) => is_numeric($r->rating) && $r->rating >= 1 && $r->rating <= 5);
        $distribution = [];
        for ($star = 1; $star <= 5; $star++) $distribution[] = ['rating' => $star, 'count' => $valid->filter(fn ($r) => (float) $r->rating === (float) $star)->count()];
        $fractional = $valid->filter(fn ($r) => (float) $r->rating !== floor((float) $r->rating))->count();
        $reviewRows = $reviews->map(fn ($r) => ['id' => $r->id, 'service_id' => $r->service_id, 'booking_code' => $r->service?->booking_code,
            'branch' => $r->service?->branch?->name ?? 'Belum diketahui', 'customer' => $r->service?->customer?->name, 'technician' => $r->service?->technician?->name,
            'rating' => $r->rating >= 1 && $r->rating <= 5 ? (float) $r->rating : null,
            'review' => $r->review, 'reviewed_at' => $r->created_at?->format('Y-m-d H:i:s')])->values()->all();
        // Report order: branch A–Z, then oldest first.
        $reviewRows = ReportOrder::sort($reviewRows, 'branch', 'reviewed_at')->all();
        if ($repeat !== null) $repeat = ReportOrder::sort($repeat, 'branch', 'ordered_at')->all();
        $ratingBy = function ($key) use ($valid) {
            return $valid->groupBy(fn ($r) => $key === 'branch' ? ($r->service?->branch_id ?? 'unknown') : ($r->service?->user_technician_id ?? 'unknown'))
                ->map(function ($group, $id) use ($key) { $first = $group->first(); return ['id' => $id, 'name' => ($key === 'branch' ? $first->service?->branch?->name : $first->service?->technician?->name) ?? 'Belum diketahui', 'count' => $group->count(), 'average' => round($group->avg('rating'), 2)]; })->values()->all();
        };

        return [
            'filters' => $input, 'cutoff' => $cutoff->format('Y-m-d H:i:s'),
            'customers' => ['active' => $active->count(), 'new' => $new, 'repeat' => $repeatCustomers, 'top' => array_slice($top, 0, 20),
                'inactive_count' => $inactive === null ? null : count($inactive), 'inactive' => $inactive],
            'repeat_service' => ['window_days' => $input['repeat_days'] ?? null, 'candidates' => $repeat === null ? null : count($repeat),
                'eligible_orders' => $repeat === null ? null : $repeatEligible,
                'candidate_rate' => $repeat !== null && $repeatEligible ? round(count($repeat) * 100 / $repeatEligible, 1) : null,
                'unknown_status' => $repeat === null ? null : $repeatUnknown, 'items' => $repeat],
            'satisfaction' => ['review_count' => $reviews->count(), 'valid_ratings' => $valid->count(), 'invalid_or_unrated' => $reviews->count() - $valid->count(),
                'average' => $valid->count() ? round($valid->avg('rating'), 2) : null,
                'distribution' => $distribution, 'fractional_ratings' => $fractional, 'by_branch' => $ratingBy('branch'), 'by_technician' => $ratingBy('technician'), 'items' => $reviewRows],
            'unavailable' => ['revenue' => 'Pencatatan pembayaran dan definisi pendapatan belum dapat diverifikasi.',
                'maintenance' => 'Jadwal atau aturan maintenance berkala belum tersedia.'],
        ];
    }

    public function index(Request $request)
    {
        return $this->success('Berhasil', $this->buildReport($request));
    }

    public function export(Request $request)
    {
        $report = $this->buildReport($request);
        $book = new Spreadsheet();
        $sheets = [
            'Top 20 Pelanggan' => [['ID', 'Pelanggan', 'Order Periode', 'Order Terakhir Dalam Periode'], array_map(fn ($r) => [$r['customer_id'], $r['name'], $r['orders'], $r['last_order']], $report['customers']['top'])],
            'Pelanggan Tidak Aktif' => [['ID', 'Pelanggan', 'Order Terakhir Semua Cabang', 'Hari Sejak Order'], array_map(fn ($r) => [$r['customer_id'], $r['name'], $r['last_order'], $r['days_since_order']], $report['customers']['inactive'] ?? [])],
            'Kandidat Service Ulang' => [['Booking', 'Pelanggan', 'Cabang Saat Ini', 'Mesin', 'Serial', 'Booking Sebelumnya', 'Selesai Sebelumnya', 'Order Baru', 'Jeda Hari'], array_map(fn ($r) => [$r['booking_code'], $r['customer'], $r['branch'], $r['machine'], $r['serial'], $r['previous_booking'], $r['previous_finished_at'], $r['ordered_at'], $r['gap_days']], $report['repeat_service']['items'] ?? [])],
            'Review' => [['Booking', 'Cabang Saat Ini', 'Pelanggan', 'Rating', 'Review', 'Tanggal Review', 'Teknisi Saat Ini'], array_map(fn ($r) => [$r['booking_code'], $r['branch'], $r['customer'], $r['rating'], $r['review'], $r['reviewed_at'], $r['technician']], $report['satisfaction']['items'])],
            'Rating Cabang' => [['Cabang Saat Ini', 'Jumlah Rating', 'Rata-rata'], array_map(fn ($r) => [$r['name'], $r['count'], $r['average']], $report['satisfaction']['by_branch'])],
            'Rating Teknisi' => [['Teknisi Saat Ini', 'Jumlah Rating', 'Rata-rata'], array_map(fn ($r) => [$r['name'], $r['count'], $r['average']], $report['satisfaction']['by_technician'])],
            'Keterangan' => [['Indikator', 'Nilai atau definisi'], [
                ['Periode', $report['filters']['date_from'] . ' s.d. ' . $report['filters']['date_to']], ['Cutoff', $report['cutoff']],
                ['Pelanggan aktif', $report['customers']['active']], ['Pelanggan baru', $report['customers']['new']], ['Pelanggan repeat', $report['customers']['repeat']],
                ['Tidak aktif', $report['customers']['inactive_count']], ['Ambang tidak aktif (hari)', $report['filters']['inactive_days'] ?? 'Belum dipilih'],
                ['Kandidat service ulang', $report['repeat_service']['candidates']], ['Order layak dievaluasi', $report['repeat_service']['eligible_orders']],
                ['Ambang service ulang (hari)', $report['filters']['repeat_days'] ?? 'Belum dipilih'],
                ['Kandidat', 'Order mesin yang sama setelah pekerjaan sebelumnya berstatus selesai. Kandidat bukan klaim garansi terkonfirmasi.'],
                ['Retensi', 'Pelanggan dengan order pada cabang terpilih; riwayat pertama dan terakhir diperiksa lintas semua cabang. Order batal tetap termasuk.'],
                ['Review', 'Periode berdasarkan tanggal review. Rating di luar 1-5 dipisahkan dari rata-rata.'],
                ['Teknisi review', 'Menggunakan teknisi yang saat ini ditugaskan pada order.'],
                ['Pendapatan / maintenance', 'Belum dapat dihitung; periksa definisi dan data sumber.'],
                ['Filter', json_encode($report['filters'], JSON_UNESCAPED_UNICODE)],
            ]],
        ];
        $first = true;
        foreach ($sheets as $name => [$headers, $rows]) {
            $sheet = $first ? $book->getActiveSheet() : $book->createSheet(); $first = false;
            $sheet->setTitle($name); $sheet->fromArray([$headers]); $sheet->getStyle('A1:I1')->getFont()->setBold(true); $sheet->freezePane('A2');
            foreach ($rows as $i => $row) foreach ($row as $j => $value) $sheet->setCellValueExplicit([$j + 1, $i + 2], is_numeric($value) && !is_string($value) ? $value : (string) ($value ?? ''), is_numeric($value) && !is_string($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            foreach (range('A', 'I') as $column) $sheet->getColumnDimension($column)->setWidth(25);
        }
        DB::table('service_export_audits')->insert(['user_id' => auth()->id(), 'report' => 'advanced_analysis', 'filters' => json_encode($report['filters']), 'created_at' => now(), 'updated_at' => now()]);
        return response()->streamDownload(function () use ($book) {
            try { (new Xlsx($book))->save('php://output'); } finally { $book->disconnectWorksheets(); }
        }, 'analisis-lanjutan.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
