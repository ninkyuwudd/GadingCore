<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Constants\Status;
use App\Entities\Service;
use App\Http\Controllers\Controller;
use App\Support\ReportOrder;
use App\Traits\ResponseAPI;
use Carbon\Carbon;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Laporan › Perjalanan Pesanan: every order with its steps, who did each step
 * and when, read from the status history (service_logs).
 *
 *   GET /api/v1/admin/order-journey          Super Admin: all branches; Admin: own branches
 *   GET /api/v1/admin/order-journey/export   same, as Excel
 *
 * Order: branch A–Z, then oldest first.
 */
class OrderJourneyController extends Controller
{
    use ResponseAPI;

    private const MAX_ORDERS = 1000;

    private const STEPS = [
        ['key' => 'created', 'label' => 'Pesanan masuk', 'status' => Status::PENDING],
        ['key' => 'accepted', 'label' => 'Diterima', 'status' => Status::ACCEPTED],
        ['key' => 'assigned', 'label' => 'Ditugaskan', 'status' => Status::ONGOING],
        ['key' => 'started', 'label' => 'Mulai service', 'status' => Status::PROCESSING],
        ['key' => 'serviced', 'label' => 'Selesai service', 'status' => Status::VALIDATING],
        ['key' => 'approved', 'label' => 'Persetujuan', 'status' => Status::FINISHED],
        ['key' => 'finished', 'label' => 'Selesai', 'status' => Status::FINISHED],
    ];

    /** How far each status is (index of the last step done). */
    private const DONE_UPTO = [
        Status::PENDING => 0, Status::ACCEPTED => 1, Status::ONGOING => 2, Status::ONGOING2 => 2,
        Status::PROCESSING => 3, Status::VALIDATING => 4, Status::FINISHED => 6,
    ];

    /** Text of the step in progress, by current status. */
    private const WAITING_TEXT = [
        Status::PENDING => 'Menunggu diterima', Status::ACCEPTED => 'Menunggu penugasan',
        Status::ONGOING => 'Menuju lokasi', Status::ONGOING2 => 'Outstanding',
        Status::PROCESSING => 'Sedang dikerjakan', Status::VALIDATING => 'Menunggu persetujuan',
    ];

    private function filters(Request $request): array
    {
        $user = auth()->user();
        abort_unless(in_array($user->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN], true), 403);
        $input = $request->validate([
            'date_from' => 'required|date_format:Y-m-d',
            'date_to' => 'required|date_format:Y-m-d|after_or_equal:date_from',
            'branch_ids' => 'nullable|array|max:100', 'branch_ids.*' => 'distinct|exists:branches,id',
            'technician_id' => 'nullable|uuid',
            'service_type' => 'nullable|in:SERVICES,NEW_INSTALL',
            'status' => 'nullable|string|in:' . implode(',', array_unique(Status::$labels)),
        ]);
        if ($user->type !== Role::TYPE_SUPER_ADMIN) {
            // Branch admins see their own branches only.
            $own = $user->branches->pluck('id')->all();
            $input['branch_ids'] = empty($input['branch_ids']) ? $own : array_values(array_intersect($input['branch_ids'], $own));
            if (empty($input['branch_ids'])) $input['branch_ids'] = ['00000000-0000-0000-0000-000000000000'];
        }

        return $input;
    }

    private function report(array $input): array
    {
        $query = Service::query()->with([
            'branch:id,name,code', 'customer:id,name', 'technician:id,name',
            'machine' => fn ($q) => $q->withTrashed()->select('id', 'name', 'serial_number'),
            'logs' => fn ($q) => $q->with('user:id,name')->orderBy('timestamp')->orderBy('id'),
            'cancel', 'reject',
        ])
            ->where('services.created_at', '>=', $input['date_from'] . ' 00:00:00')
            ->where('services.created_at', '<', Carbon::parse($input['date_to'])->addDay()->startOfDay());
        if (!empty($input['branch_ids'])) $query->whereIn('services.branch_id', $input['branch_ids']);
        if (!empty($input['technician_id'])) $query->where('user_technician_id', $input['technician_id']);
        if (!empty($input['service_type'])) $query->where('service_type', $input['service_type']);
        if (!empty($input['status'])) {
            $query->whereIn('status', array_keys(array_filter(Status::$labels, fn ($label) => $label === $input['status'])));
        }
        abort_if((clone $query)->count() > self::MAX_ORDERS, 422, 'Terlalu banyak pesanan; persempit periode atau cabang.');

        $orders = $query->get()->map(fn (Service $service) => $this->journey($service));
        $orders = ReportOrder::sort($orders, 'branch', 'created_at');

        $branches = $orders->groupBy(fn ($o) => $o['branch'] ?? 'Belum diketahui')
            ->map(fn ($rows, $name) => ['name' => $name, 'count' => $rows->count(), 'orders' => $rows->values()->all()])
            ->values()->all();

        return ['filters' => $input, 'total' => $orders->count(), 'branches' => $branches];
    }

    private function journey(Service $service): array
    {
        $firstLog = fn (int $status) => $service->logs->first(fn ($log) => (int) $log->service_status === $status);
        $time = fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null;
        $current = (int) $service->status;
        $stopped = in_array($current, [Status::CANCELED, Status::REJECTED], true);

        // Steps reached before a cancel / reject: those with a log.
        $doneUpto = self::DONE_UPTO[$current] ?? -1;
        if ($stopped) {
            $doneUpto = 0;
            foreach (self::STEPS as $i => $step) {
                if ($i > 0 && $firstLog($step['status'])) $doneUpto = $i;
            }
        }

        $steps = [];
        foreach (self::STEPS as $i => $step) {
            $log = $firstLog($step['status']);
            if ($i === 2 && !$log) $log = $firstLog(Status::ONGOING2);
            $state = $i <= $doneUpto ? 'done' : ($i === $doneUpto + 1 && !$stopped ? 'now' : 'wait');
            $who = match ($step['key']) {
                'created', 'approved' => $service->customer?->name,
                'assigned' => $service->technician?->name,
                'started', 'serviced' => $log?->user?->name ?? $service->technician?->name,
                'finished' => null,
                default => $log?->user?->name,
            };
            $at = $step['key'] === 'created' ? ($log?->timestamp ?? $service->created_at) : $log?->timestamp;
            if ($stopped && $i > $doneUpto) break;
            $steps[] = [
                'key' => $step['key'], 'label' => $step['label'], 'state' => $state,
                'by' => $state === 'wait' ? null : $who,
                'at' => $state === 'done' ? $time($at) : null,
                'note' => $state === 'now' ? (self::WAITING_TEXT[$current] ?? null) : ($state === 'wait' ? 'Menunggu' : null),
            ];
        }
        if ($stopped) {
            $progress = $current === Status::CANCELED ? $service->cancel : $service->reject;
            $log = $firstLog($current);
            $steps[] = [
                'key' => $current === Status::CANCELED ? 'canceled' : 'rejected',
                'label' => $current === Status::CANCELED ? 'Dibatalkan' : 'Ditolak', 'state' => 'stop',
                'by' => $log?->user?->name, 'at' => $time($log?->timestamp ?? $progress?->datetime),
                'note' => $progress?->reason,
            ];
        }

        return [
            'id' => $service->id, 'booking_code' => $service->booking_code,
            'created_at' => $time($service->created_at),
            'service_type' => $service->service_type,
            'branch' => $service->branch?->name ?? 'Belum diketahui',
            'customer' => $service->customer?->name,
            'machine' => $service->machine?->name, 'serial_number' => $service->machine?->serial_number,
            'status' => Status::$labels[$current] ?? 'undefined',
            'steps' => $steps,
        ];
    }

    public function index(Request $request)
    {
        return $this->success('Berhasil', $this->report($this->filters($request)));
    }

    public function export(Request $request)
    {
        $data = $this->report($this->filters($request));
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Perjalanan Pesanan');
        $headers = ['Cabang', 'No. Pesanan', 'Dibuat', 'Pelanggan', 'Mesin', 'Nomor Seri'];
        foreach (self::STEPS as $step) $headers[] = $step['label'];
        $headers[] = 'Dibatalkan / Ditolak';
        $sheet->fromArray([$headers]);
        $sheet->getStyle('A1:N1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        $row = 2;
        foreach ($data['branches'] as $branch) {
            foreach ($branch['orders'] as $order) {
                $cells = [$order['branch'], $order['booking_code'], $order['created_at'], $order['customer'], $order['machine'], $order['serial_number']];
                $byKey = collect($order['steps'])->keyBy('key');
                foreach (self::STEPS as $step) {
                    $s = $byKey[$step['key']] ?? null;
                    $cells[] = !$s ? '' : ($s['state'] === 'done'
                        ? trim(($s['by'] ? $s['by'] . ' · ' : '') . ($s['at'] ?? ''))
                        : ($s['note'] ?? ''));
                }
                $stop = $byKey['canceled'] ?? $byKey['rejected'] ?? null;
                $cells[] = $stop ? trim(($stop['by'] ?? '') . ' · ' . ($stop['at'] ?? '') . ($stop['note'] ? ' · ' . $stop['note'] : ''), ' ·') : '';
                foreach ($cells as $col => $value) {
                    $sheet->setCellValueExplicit([$col + 1, $row], (string) ($value ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
                $row++;
            }
        }
        foreach (range('A', 'N') as $column) $sheet->getColumnDimension($column)->setWidth(24);
        \Illuminate\Support\Facades\DB::table('service_export_audits')->insert(['user_id' => auth()->id(), 'report' => 'order-journey',
            'filters' => json_encode($data['filters']), 'created_at' => now(), 'updated_at' => now()]);

        return response()->streamDownload(function () use ($book) {
            try { (new Xlsx($book))->save('php://output'); } finally { $book->disconnectWorksheets(); }
        }, 'perjalanan-pesanan.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
