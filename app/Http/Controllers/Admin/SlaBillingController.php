<?php

namespace App\Http\Controllers\Admin;

use App\Support\ReportOrder;
use App\Constants\Role;
use App\Constants\Status;
use App\Entities\Service;
use App\Http\Controllers\Controller;
use App\Traits\ResponseAPI;
use App\UseCases\SlaCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class SlaBillingController extends Controller
{
    use ResponseAPI;

    private function ho(): void { abort_unless(auth()->user()?->type === Role::TYPE_SUPER_ADMIN, 403); }
    private function filters(Request $request): array
    {
        $this->ho();
        return $request->validate(['date_from' => 'required|date_format:Y-m-d|before_or_equal:today', 'date_to' => 'required|date_format:Y-m-d|after_or_equal:date_from|before_or_equal:today', 'branch_ids' => 'nullable|array|max:100', 'branch_ids.*' => 'distinct|uuid|exists:branches,id']);
    }
    private function cents($value): int
    {
        $value = (string) $value;
        abort_unless(preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?$/', $value), 422, 'Nominal tidak valid.');
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
    private function rupiah(int $cents): string { return number_format($cents / 100, 2, '.', ''); }
    private function policyFor($policies, ?string $branchId, Carbon $created)
    {
        $applicable = $policies->filter(fn ($p) => Carbon::parse($p->effective_from)->lte($created));
        return $applicable->first(fn ($p) => $branchId && $p->branch_id === $branchId) ?? $applicable->first(fn ($p) => $p->branch_id === null);
    }
    private function report(Request $request): array
    {
        $input = $this->filters($request); $from = Carbon::parse($input['date_from'])->startOfDay();
        $cutoff = Carbon::parse($input['date_to'])->endOfDay()->min(now()); $branches = $input['branch_ids'] ?? [];
        $policies = DB::table('service_sla_policies')->where('effective_from', '<=', $cutoff)->orderByDesc('effective_from')->orderByDesc('id')->get();
        $holidays = DB::table('service_sla_holidays')->whereNull('removed_at')->get();
        $query = Service::query()->with(['branch:id,name', 'customer:id,name', 'logs' => fn ($q) => $q->whereNotNull('timestamp')->where('timestamp', '<=', $cutoff)->orderBy('timestamp')->orderBy('id')])
            ->where('services.created_at', '>=', $from)->where('services.created_at', '<=', $cutoff);
        if ($branches) $query->whereIn('services.branch_id', $branches);
        abort_if((clone $query)->count() > 5000, 422, 'Persempit periode atau cabang.');
        $slaRows = []; $calculator = app(SlaCalculator::class);
        foreach ($query->get() as $service) {
            $policy = $this->policyFor($policies, $service->branch_id, $service->created_at);
            if (!$policy) continue;
            $holidayMap = $holidays->filter(fn ($h) => !$h->branch_id || $h->branch_id === $service->branch_id)->pluck('date')->mapWithKeys(fn ($date) => [(string) $date => true])->all();
            $values = $calculator->calculate($service->created_at, $service->logs, $cutoff, $policy, $holidayMap);
            $slaRows[] = array_merge(['id' => $service->id, 'booking_code' => $service->booking_code, 'branch_id' => $service->branch_id, 'branch' => $service->branch?->name, 'customer' => $service->customer?->name,
                'created_at' => $service->created_at->format('Y-m-d H:i:s'), 'timezone' => $policy->timezone, 'response_target_minutes' => $policy->response_minutes, 'resolution_target_minutes' => $policy->resolution_minutes], $values);
        }
        $invoices = DB::table('service_billing_invoices as i')->join('services as s', 's.id', '=', 'i.service_id')->join('branches as b', 'b.id', '=', 'i.branch_id')
            ->leftJoin('users as customer', 'customer.id', '=', 's.user_customer_id')->where('i.issued_at', '<=', $cutoff);
        if ($branches) $invoices->whereIn('i.branch_id', $branches);
        abort_if((clone $invoices)->count() > 5000, 422, 'Terlalu banyak tagihan; persempit cabang.');
        $invoiceRows = $invoices->orderByDesc('i.issued_at')->get(['i.*', 's.booking_code', 's.status as service_status', 'b.name as branch', 'customer.name as customer']);
        $receipts = DB::table('service_billing_receipts')->whereIn('invoice_id', $invoiceRows->pluck('id'))->where('paid_at', '<=', $cutoff)->get()->groupBy('invoice_id');
        $billing = []; $issuedPeriod = 0; $receivedPeriod = 0; $outstanding = 0;
        foreach ($invoiceRows as $invoice) {
            $active = !$invoice->voided_at || Carbon::parse($invoice->voided_at)->gt($cutoff);
            $excluded = in_array((int) $invoice->service_status, [Status::CANCELED, Status::REJECTED], true);
            $paid = 0; $items = [];
            foreach ($receipts[$invoice->id] ?? [] as $receipt) {
                $receiptActive = !$receipt->voided_at || Carbon::parse($receipt->voided_at)->gt($cutoff);
                if ($receiptActive) { $paid += (int) $receipt->amount_cents; if ($active && Carbon::parse($receipt->paid_at)->gte($from)) $receivedPeriod += (int) $receipt->amount_cents; }
                $items[] = ['id' => $receipt->id, 'amount' => $this->rupiah((int) $receipt->amount_cents), 'paid_at' => $receipt->paid_at, 'method' => $receipt->method, 'reference' => $receipt->reference, 'voided_at' => $receipt->voided_at, 'void_reason' => $receipt->void_reason];
            }
            if ($active && !$excluded && Carbon::parse($invoice->issued_at)->gte($from)) $issuedPeriod += (int) $invoice->total_cents;
            if ($active && !$excluded) $outstanding += max(0, (int) $invoice->total_cents - $paid);
            $billing[] = ['id' => $invoice->id, 'service_id' => $invoice->service_id, 'booking_code' => $invoice->booking_code, 'branch' => $invoice->branch, 'customer' => $invoice->customer,
                'issued_at' => $invoice->issued_at, 'service_amount' => $this->rupiah((int) $invoice->service_cents), 'parts_amount' => $this->rupiah((int) $invoice->parts_cents),
                'total' => $this->rupiah((int) $invoice->total_cents), 'paid' => $this->rupiah($paid), 'remaining' => $this->rupiah(max(0, (int) $invoice->total_cents - $paid)),
                'voided_at' => $invoice->voided_at, 'void_reason' => $invoice->void_reason, 'excluded' => $excluded, 'receipts' => $items, 'items' => json_decode($invoice->items_snapshot, true)];
        }
        // Report order: branch A–Z, then oldest first.
        $slaRows = ReportOrder::sort($slaRows, 'branch', 'created_at')->all();
        $billing = ReportOrder::sort($billing, 'branch', 'issued_at')->all();
        return ['filters' => $input, 'cutoff' => $cutoff->format('Y-m-d H:i:s'), 'sla' => $slaRows,
            'policies' => $policies, 'holidays' => $holidays, 'invoices' => $billing,
            'billing_summary' => ['billed_period' => $this->rupiah($issuedPeriod), 'received_period' => $this->rupiah($receivedPeriod), 'outstanding_at_cutoff' => $this->rupiah($outstanding)]];
    }
    public function index(Request $request) { return $this->success('Berhasil', $this->report($request)); }
    public function savePolicy(Request $request)
    {
        $this->ho(); $data = $request->validate(['branch_id' => 'nullable|uuid|exists:branches,id', 'timezone' => 'required|timezone', 'work_start' => 'required|date_format:H:i', 'work_end' => 'required|date_format:H:i|after:work_start', 'response_minutes' => 'required|integer|min:1|max:525600', 'resolution_minutes' => 'required|integer|min:1|max:525600']);
        DB::table('service_sla_policies')->insert(array_merge($data, ['effective_from' => now(), 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]));
        return $this->success('Kebijakan berlaku untuk order baru', []);
    }
    public function addHoliday(Request $request)
    {
        $this->ho(); $data = $request->validate(['branch_id' => 'nullable|uuid|exists:branches,id', 'date' => 'required|date_format:Y-m-d', 'name' => 'required|string|max:255']);
        $query = DB::table('service_sla_holidays')->where('date', $data['date'])->whereNull('removed_at');
        if (!empty($data['branch_id'])) $query->where('branch_id', $data['branch_id']); else $query->whereNull('branch_id');
        abort_if($query->exists(), 422, 'Tanggal libur sudah tercatat.');
        DB::table('service_sla_holidays')->insert(array_merge($data, ['created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]));
        return $this->success('Hari libur ditambahkan', []);
    }
    public function removeHoliday(int $id)
    {
        $this->ho(); $count = DB::table('service_sla_holidays')->where('id', $id)->whereNull('removed_at')->update(['removed_at' => now(), 'removed_by' => auth()->id(), 'updated_at' => now()]); abort_unless($count, 404);
        return $this->success('Hari libur dihapus', []);
    }
    public function issue(Request $request)
    {
        $this->ho(); $data = $request->validate(['service_id' => 'required|uuid']); $id = (string) Str::uuid();
        DB::transaction(function () use ($data, $id) {
            $service = DB::table('services')->where('id', $data['service_id'])->lockForUpdate()->first(); abort_unless($service, 404);
            abort_unless($service->branch_id && in_array((int) $service->status, [Status::VALIDATING, Status::FINISHED], true), 422, 'Tagihan dapat dibuat setelah perbaikan dan cabang tercatat.');
            abort_if(DB::table('service_billing_invoices')->where('service_id', $service->id)->whereNull('voided_at')->exists(), 422, 'Tagihan aktif untuk order ini sudah ada.');
            $items = DB::table('service_lists')->where('service_id', $service->id)->get(); abort_if($items->isEmpty(), 422, 'Rincian biaya belum tersedia.');
            $jasa = 0; $parts = 0; $snapshot = [];
            foreach ($items as $item) {
                abort_unless(in_array((int) $item->type, [1, 2], true), 422, 'Jenis biaya belum dapat dipastikan.');
                $amount = $this->cents($item->total_cost); if ((int) $item->type === 1) $parts += $amount; else $jasa += $amount;
                $snapshot[] = ['name' => $item->sparepart_name, 'type' => (int) $item->type, 'amount' => $this->rupiah($amount)];
            }
            abort_if($jasa + $parts <= 0, 422, 'Nilai tagihan harus lebih dari nol.');
            DB::table('service_billing_invoices')->insert(['id' => $id, 'service_id' => $service->id, 'branch_id' => $service->branch_id, 'service_cents' => $jasa, 'parts_cents' => $parts, 'total_cents' => $jasa + $parts, 'items_snapshot' => json_encode($snapshot), 'issued_at' => now(), 'issued_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        });
        return $this->success('Tagihan diterbitkan', ['id' => $id]);
    }
    public function recordPayment(Request $request, string $id)
    {
        $this->ho(); $data = $request->validate(['amount' => ['required', 'regex:/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?$/'], 'paid_at' => 'required|date|before_or_equal:now', 'method' => 'required|string|max:64', 'reference' => 'nullable|string|max:255']);
        $amount = $this->cents($data['amount']); abort_if($amount <= 0, 422, 'Pembayaran harus lebih dari nol.');
        DB::transaction(function () use ($id, $data, $amount) {
            $invoice = DB::table('service_billing_invoices')->where('id', $id)->lockForUpdate()->first(); abort_unless($invoice, 404);
            abort_if($invoice->voided_at, 422, 'Tagihan sudah dibatalkan.');
            abort_if(Carbon::parse($data['paid_at'])->lt(Carbon::parse($invoice->issued_at)), 422, 'Tanggal pembayaran tidak boleh sebelum tagihan diterbitkan.');
            $service = DB::table('services')->where('id', $invoice->service_id)->first(); abort_if(!$service || in_array((int) $service->status, [Status::CANCELED, Status::REJECTED], true), 422, 'Order sudah dibatalkan atau ditolak.');
            $paid = (int) DB::table('service_billing_receipts')->where('invoice_id', $id)->whereNull('voided_at')->sum('amount_cents');
            abort_if($amount > (int) $invoice->total_cents - $paid, 422, 'Pembayaran melebihi sisa tagihan.');
            DB::table('service_billing_receipts')->insert(['id' => (string) Str::uuid(), 'invoice_id' => $id, 'amount_cents' => $amount, 'paid_at' => Carbon::parse($data['paid_at']), 'method' => $data['method'], 'reference' => $data['reference'] ?? null, 'recorded_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        });
        return $this->success('Pembayaran dicatat', []);
    }
    public function voidEntry(Request $request, string $type, string $id)
    {
        $this->ho(); abort_unless(in_array($type, ['invoice', 'receipt'], true), 404);
        $data = $request->validate(['reason' => 'required|string|max:5000']); abort_if(trim($data['reason']) === '', 422);
        DB::transaction(function () use ($id, $type, $data) {
            if ($type === 'receipt') {
                $receipt = DB::table('service_billing_receipts')->where('id', $id)->first(); abort_unless($receipt, 404);
                DB::table('service_billing_invoices')->where('id', $receipt->invoice_id)->lockForUpdate()->first();
                $receipt = DB::table('service_billing_receipts')->where('id', $id)->lockForUpdate()->first(); abort_if($receipt->voided_at, 422, 'Pembayaran sudah dibatalkan.');
                DB::table('service_billing_receipts')->where('id', $id)->update(['voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => $data['reason'], 'updated_at' => now()]);
            } else {
                $invoice = DB::table('service_billing_invoices')->where('id', $id)->lockForUpdate()->first(); abort_unless($invoice, 404); abort_if($invoice->voided_at, 422, 'Tagihan sudah dibatalkan.');
                abort_if(DB::table('service_billing_receipts')->where('invoice_id', $id)->whereNull('voided_at')->exists(), 422, 'Batalkan pembayaran terlebih dahulu.');
                DB::table('service_billing_invoices')->where('id', $id)->update(['voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => $data['reason'], 'updated_at' => now()]);
            }
        });
        return $this->success('Pembatalan tercatat', []);
    }
    public function export(Request $request)
    {
        $data = $this->report($request); $book = new Spreadsheet();
        $sheets = ['SLA' => [['Booking', 'Cabang saat ini', 'Pelanggan', 'Dibuat', 'Status respons', 'Respons menit kerja', 'Target respons', 'Status penyelesaian', 'Penyelesaian menit kerja', 'Target penyelesaian', 'Jeda menit kerja'], array_map(fn ($r) => [$r['booking_code'], $r['branch'], $r['customer'], $r['created_at'], $r['response_state'], $r['response_minutes'], $r['response_target_minutes'], $r['resolution_state'], $r['resolution_minutes'], $r['resolution_target_minutes'], $r['paused_minutes']], $data['sla'])],
            'Tagihan' => [['Booking', 'Cabang tagihan', 'Pelanggan', 'Tanggal terbit', 'Jasa', 'Sparepart', 'Tagihan', 'Dibayar s d cutoff', 'Sisa', 'Dibatalkan'], array_map(fn ($r) => [$r['booking_code'], $r['branch'], $r['customer'], $r['issued_at'], $r['service_amount'], $r['parts_amount'], $r['total'], $r['paid'], $r['remaining'], $r['voided_at']], $data['invoices'])],
            'Pembayaran' => [['Booking', 'Cabang tagihan', 'Tanggal bayar', 'Nominal', 'Metode', 'Referensi', 'Dibatalkan', 'Alasan'], []]];
        foreach ($data['invoices'] as $invoice) foreach ($invoice['receipts'] as $r) $sheets['Pembayaran'][1][] = [$invoice['booking_code'], $invoice['branch'], $r['paid_at'], $r['amount'], $r['method'], $r['reference'], $r['voided_at'], $r['void_reason']];
        $first = true; foreach ($sheets as $name => [$headers, $rows]) { $sheet = $first ? $book->getActiveSheet() : $book->createSheet(); $first = false; $sheet->setTitle($name); $sheet->fromArray([$headers]); $sheet->freezePane('A2');
            foreach ($rows as $i => $row) foreach ($row as $j => $value) $sheet->setCellValueExplicit([$j + 1, $i + 2], (string) ($value ?? ''), DataType::TYPE_STRING);
            foreach (range('A', 'K') as $col) $sheet->getColumnDimension($col)->setWidth(23);
        }
        DB::table('service_export_audits')->insert(['user_id' => auth()->id(), 'report' => 'sla_billing', 'filters' => json_encode($data['filters']), 'created_at' => now(), 'updated_at' => now()]);
        return response()->streamDownload(function () use ($book) { try { (new Xlsx($book))->save('php://output'); } finally { $book->disconnectWorksheets(); } }, 'sla-tagihan-pembayaran.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
