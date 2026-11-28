<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Constants\Status;
use App\Entities\Service;
use App\Entities\Branch;
use App\Http\Controllers\Controller;
use App\Traits\ResponseAPI;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class PerformanceReportController extends Controller
{
    use ResponseAPI;

    private function report(Request $request): array
    {
        abort_unless(auth()->user()->type === Role::TYPE_SUPER_ADMIN, 403);
        $input = $request->validate([
            'date_from' => 'required|date_format:Y-m-d|before_or_equal:today',
            'date_to' => 'required|date_format:Y-m-d|after_or_equal:date_from|before_or_equal:today',
            'branch_ids' => 'nullable|array|max:100', 'branch_ids.*' => 'distinct|exists:branches,id',
            'technician_id' => 'nullable|exists:users,id',
            'service_type' => 'nullable|in:SERVICES,NEW_INSTALL',
            'status' => 'nullable|in:pending,accepted,on_going,on_process,waiting_approval,finish,rejected,cancel',
        ]);
        $from = Carbon::parse($input['date_from'])->startOfDay();
        $cutoff = Carbon::parse($input['date_to'])->endOfDay()->min(now());
        $query = Service::query()->with(['branch:id,name', 'technician:id,name', 'customer:id,name', 'machine:id,name,serial_number', 'detail', 'latestGeoLocationLog',
            'logs' => fn ($q) => $q->whereNotNull('timestamp')->where('timestamp', '<=', $cutoff)->orderBy('timestamp')->orderBy('id')])
            ->where('services.created_at', '<=', $cutoff);
        if (!empty($input['branch_ids'])) $query->whereIn('services.branch_id', $input['branch_ids']);
        if (!empty($input['technician_id'])) $query->where('user_technician_id', $input['technician_id']);
        if (!empty($input['service_type'])) $query->where('service_type', $input['service_type']);
        if (!empty($input['status'])) $query->whereIn('status', array_keys(Status::$labels, $input['status'], true));

        $services = $query->get();
        $openStatuses = [Status::PENDING, Status::ACCEPTED, Status::ONGOING, Status::ONGOING2, Status::PROCESSING, Status::VALIDATING];
        $cohort = $services->filter(fn ($s) => $s->created_at && $s->created_at->gte($from));
        $branchData = []; $technicianData = []; $visits = []; $unknown = 0; $backlog = 0;
        $branchQuery = Branch::query()->orderBy('name');
        if (!empty($input['branch_ids'])) $branchQuery->whereIn('id', $input['branch_ids']);
        foreach ($branchQuery->get(['id', 'name']) as $branch) {
            $branchData[$branch->id] = ['id' => $branch->id, 'name' => $branch->name, 'incoming' => 0, 'completed' => 0, 'backlog' => 0, 'unknown' => 0, 'unknown_cohort' => 0];
        }
        $statusCounts = ['pending' => 0, 'processing' => 0, 'finished' => 0, 'cancelled' => 0, 'unknown' => 0];
        $completed = 0; $seconds = []; $responseSeconds = [];
        foreach ($services as $service) {
            $latest = $service->logs->last();
            $statusAtCutoff = $latest ? (int) $latest->service_status : null;
            if ($statusAtCutoff !== null && !in_array($statusAtCutoff, array_merge($openStatuses, [Status::FINISHED, Status::REJECTED, Status::CANCELED]), true)) $statusAtCutoff = null;
            $isOpen = $statusAtCutoff !== null && in_array($statusAtCutoff, $openStatuses, true);
            $isCohort = $service->created_at && $service->created_at->gte($from);
            $branchId = $service->branch_id ?: 'unknown';
            if (!isset($branchData[$branchId])) $branchData[$branchId] = ['id' => $branchId, 'name' => $service->branch?->name ?? 'Belum diketahui', 'incoming' => 0, 'completed' => 0, 'backlog' => 0, 'unknown' => 0, 'unknown_cohort' => 0];
            if ($isOpen) { $backlog++; $branchData[$branchId]['backlog']++; }
            if ($statusAtCutoff === null) { $unknown++; $branchData[$branchId]['unknown']++; }
            if ($isCohort) {
                $branchData[$branchId]['incoming']++;
                $accepted = $service->logs->first(fn ($log) => (int) $log->service_status === Status::ACCEPTED);
                if ($accepted && Carbon::parse($accepted->timestamp)->gte($service->created_at)) $responseSeconds[] = $service->created_at->diffInSeconds(Carbon::parse($accepted->timestamp));
                if ($statusAtCutoff === null) { $statusCounts['unknown']++; $branchData[$branchId]['unknown_cohort']++; }
                elseif ($statusAtCutoff === Status::PENDING) $statusCounts['pending']++;
                elseif ($statusAtCutoff === Status::FINISHED) $statusCounts['finished']++;
                elseif (in_array($statusAtCutoff, [Status::REJECTED, Status::CANCELED], true)) $statusCounts['cancelled']++;
                elseif (in_array($statusAtCutoff, $openStatuses, true)) $statusCounts['processing']++;
                if ($statusAtCutoff === Status::FINISHED) {
                    $completed++; $branchData[$branchId]['completed']++;
                    $finished = $service->logs->first(fn ($log) => (int) $log->service_status === Status::FINISHED);
                    if ($finished && Carbon::parse($finished->timestamp)->gte($service->created_at)) $seconds[] = $service->created_at->diffInSeconds(Carbon::parse($finished->timestamp));
                }
            }
            if ($service->user_technician_id) {
                $id = $service->user_technician_id;
                if (!isset($technicianData[$id])) $technicianData[$id] = ['id' => $id, 'name' => $service->technician?->name ?? 'Tidak diketahui', 'assigned_in_cohort' => 0, 'completed_in_period' => 0, 'active_at_cutoff' => 0, 'duration_seconds' => 0, 'duration_count' => 0];
                if ($isCohort) $technicianData[$id]['assigned_in_cohort']++;
                if ($isOpen) $technicianData[$id]['active_at_cutoff']++;
                $firstFinish = $service->logs->first(fn ($log) => (int) $log->service_status === Status::FINISHED);
                if ($firstFinish && Carbon::parse($firstFinish->timestamp)->betweenIncluded($from, $cutoff)) {
                    $technicianData[$id]['completed_in_period']++;
                    if ($service->created_at && Carbon::parse($firstFinish->timestamp)->gte($service->created_at)) {
                        $technicianData[$id]['duration_seconds'] += $service->created_at->diffInSeconds(Carbon::parse($firstFinish->timestamp));
                        $technicianData[$id]['duration_count']++;
                    }
                }
            }
            $arrival = $service->detail?->tech_arrive_datetime;
            $location = $service->latestGeoLocationLog;
            if ($location && (!$location->recorded_at || Carbon::parse($location->recorded_at)->gt($cutoff))) $location = null;
            if ($arrival && Carbon::parse($arrival)->betweenIncluded($from, $cutoff)) $visits[] = [
                'id' => $service->id, 'booking_code' => $service->booking_code, 'branch' => $service->branch?->name ?? 'Belum diketahui',
                'technician' => $service->technician?->name, 'customer' => $service->customer?->name,
                'schedule' => $service->detail?->schedule_datetime, 'arrival' => $arrival,
                'repair_finished' => $service->detail?->finish_datetime, 'status' => Status::$labels[$service->status] ?? 'undefined',
                'latitude' => $location?->geo_latitude, 'longitude' => $location?->geo_longitude, 'location_recorded_at' => $location?->recorded_at,
            ];
        }
        foreach ($branchData as &$branch) $branch['completion_rate'] = $branch['incoming'] && !$branch['unknown_cohort'] ? round(100 * $branch['completed'] / $branch['incoming'], 1) : null;
        unset($branch);
        foreach ($technicianData as &$technician) {
            $technician['avg_resolution_hours'] = $technician['duration_count'] ? round($technician['duration_seconds'] / $technician['duration_count'] / 3600, 1) : null;
            unset($technician['duration_seconds'], $technician['duration_count']);
        }
        unset($technician);
        usort($visits, fn ($a, $b) => strcmp($b['arrival'], $a['arrival']));
        return [
            'filters' => $input, 'cutoff' => $cutoff->format('Y-m-d H:i:s'),
            'status_counts' => $statusCounts,
            'summary' => ['incoming' => $cohort->count(), 'completed_cohort' => $completed,
                'completion_rate' => $cohort->count() && !$statusCounts['unknown'] ? round(100 * $completed / $cohort->count(), 1) : null,
                'backlog' => $backlog, 'unknown_status' => $unknown,
                'avg_resolution_hours' => count($seconds) ? round(array_sum($seconds) / count($seconds) / 3600, 1) : null,
                'avg_response_hours' => count($responseSeconds) ? round(array_sum($responseSeconds) / count($responseSeconds) / 3600, 1) : null,
                'customers' => $cohort->pluck('user_customer_id')->filter()->unique()->count(),
                'sla' => null],
            'branches' => array_values($branchData), 'technicians' => array_values($technicianData),
            'visits' => $visits, 'visit_count' => count($visits),
        ];
    }

    public function index(Request $request)
    {
        return $this->success('Berhasil', $this->report($request));
    }

    public function export(Request $request)
    {
        $data = $this->report($request);
        $book = new Spreadsheet();
        $sheets = [
            'Cabang' => [['Cabang', 'Order Masuk', 'Selesai dari Order Masuk', 'Completion Rate (%)', 'Backlog', 'Status Tidak Diketahui'], array_map(fn ($r) => [$r['name'], $r['incoming'], $r['completed'], $r['completion_rate'], $r['backlog'], $r['unknown']], $data['branches'])],
            'Teknisi' => [['Teknisi Saat Ini', 'Order Masuk Ditugaskan Saat Ini', 'Selesai Dalam Periode', 'Aktif Pada Cutoff', 'Rata-rata Order ke Selesai (jam)'], array_map(fn ($r) => [$r['name'], $r['assigned_in_cohort'], $r['completed_in_period'], $r['active_at_cutoff'], $r['avg_resolution_hours']], $data['technicians'])],
            'Kunjungan' => [['No. Booking', 'Cabang Saat Ini', 'Teknisi Saat Ini', 'Pelanggan', 'Jadwal', 'Tiba', 'Selesai Perbaikan', 'Status Saat Ini', 'Latitude', 'Longitude', 'Waktu Lokasi'], array_map(fn ($r) => [$r['booking_code'], $r['branch'], $r['technician'], $r['customer'], $r['schedule'], $r['arrival'], $r['repair_finished'], $r['status'], $r['latitude'], $r['longitude'], $r['location_recorded_at']], $data['visits'])],
        ];
        $sheets['Keterangan'] = [['Indikator', 'Nilai atau definisi'], [
            ['Periode order dibuat', $data['filters']['date_from'] . ' s.d. ' . $data['filters']['date_to']],
            ['Cutoff', $data['cutoff']], ['Order masuk', $data['summary']['incoming']],
            ['Selesai dari order masuk', $data['summary']['completed_cohort']], ['Completion rate (%)', $data['summary']['completion_rate']],
            ['Backlog', $data['summary']['backlog']], ['Status historis tidak diketahui', $data['summary']['unknown_status']],
            ['Rata-rata respons (jam)', $data['summary']['avg_response_hours']],
            ['Definisi respons', 'Selisih waktu order dibuat dan pertama kali diterima admin, hanya untuk order yang memiliki waktu penerimaan valid.'],
            ['Definisi backlog', 'Order sebelum cutoff yang status terakhirnya pada cutoff masih terbuka. Riwayat kosong tidak dihitung.'],
            ['Definisi completion', 'Order masuk periode dengan status selesai setelah persetujuan pelanggan pada cutoff.'],
            ['Cabang dan teknisi', 'Menggunakan cabang dan teknisi saat ini; data historis penugasan belum lengkap.'],
            ['SLA', 'Belum dikonfigurasi.'], ['Filter', json_encode($data['filters'], JSON_UNESCAPED_UNICODE)],
        ]];
        foreach ($sheets as $name => [$headers, $rows]) {
            $sheet = $name === 'Cabang' ? $book->getActiveSheet() : $book->createSheet();
            $sheet->setTitle($name); $sheet->fromArray([$headers]); $sheet->getStyle('A1:K1')->getFont()->setBold(true); $sheet->freezePane('A2');
            foreach ($rows as $i => $row) foreach ($row as $j => $value) $sheet->setCellValueExplicit([$j + 1, $i + 2], is_numeric($value) && !is_string($value) ? $value : (string) ($value ?? ''), is_numeric($value) && !is_string($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            foreach (range('A', 'K') as $column) $sheet->getColumnDimension($column)->setWidth(24);
        }
        DB::table('service_export_audits')->insert(['user_id' => auth()->id(), 'report' => 'performance', 'filters' => json_encode($data['filters']), 'created_at' => now(), 'updated_at' => now()]);
        return response()->streamDownload(function () use ($book) {
            try { (new Xlsx($book))->save('php://output'); } finally { $book->disconnectWorksheets(); }
        }, 'laporan-performa.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
