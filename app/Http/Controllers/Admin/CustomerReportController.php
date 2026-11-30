<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Constants\Status;
use App\Entities\Machine;
use App\Entities\Service;
use App\Entities\User;
use App\Http\Controllers\Controller;
use App\Traits\ResponseAPI;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class CustomerReportController extends Controller
{
    use ResponseAPI;

    public function customer(string $id): User
    {
        $viewer = auth()->user();
        abort_unless(in_array($viewer->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN, Role::TYPE_HEAD_TECH], true), 403);
        $customer = User::with(['customer', 'profile', 'branches'])->where('type', Role::TYPE_CUSTOMER)->findOrFail($id);
        if ($viewer->type !== Role::TYPE_SUPER_ADMIN) {
            $branchIds = $viewer->branches->pluck('id')->all();
            $registered = $customer->branches->pluck('id')->intersect($branchIds)->isNotEmpty();
            $hasService = Service::where('user_customer_id', $id)->whereIn('branch_id', $branchIds)->exists();
            abort_unless($registered || $hasService, 403);
            $customer->setRelation('branches', $customer->branches->whereIn('id', $branchIds)->values());
        }
        return $customer;
    }

    private function services(string $id): Builder
    {
        $viewer = auth()->user();
        $query = Service::query()->where('user_customer_id', $id);
        if ($viewer->type !== Role::TYPE_SUPER_ADMIN) {
            $branches = $viewer->branches->pluck('id')->all();
            $query->where(function ($q) use ($viewer, $branches) {
                $q->whereIn('services.branch_id', $branches);
                if ($viewer->type === Role::TYPE_ADMIN) {
                    $q->orWhere(function ($pending) use ($branches) {
                        $pending->whereNull('services.branch_id')->where('services.status', Status::PENDING)
                            ->whereHas('customer.branches', fn ($b) => $b->whereIn('branches.id', $branches));
                    });
                }
            });
            if ($viewer->type === Role::TYPE_HEAD_TECH) $query->where('services.status', '!=', Status::PENDING);
        }
        return $query;
    }

    private function machines(string $id): Builder
    {
        $query = Machine::query()->where('user_id', $id);
        if (auth()->user()->type !== Role::TYPE_SUPER_ADMIN) {
            $query->whereIn('id', $this->services($id)->select('machine_id')->whereNotNull('machine_id'));
        }
        return $query;
    }

    private function summary(string $id): array
    {
        return [
            'machine_count' => $this->machines($id)->count(),
            'service_count' => $this->services($id)->count(),
            'last_service_at' => $this->services($id)->max('services.created_at'),
        ];
    }

    public function overview(Request $request, string $id)
    {
        $request->validate(['page' => 'nullable|integer|min:1', 'size' => 'nullable|integer|min:1|max:100']);
        $customer = $this->customer($id);
        $services = $this->services($id)->selectRaw('count(*)')->whereColumn('services.machine_id', 'machines.id');
        $machines = $this->machines($id)->with('masterMachine')
            ->select('machines.*')->selectSub($services, 'service_count')->orderBy('machines.id')
            ->paginate((int) $request->input('size', 10));
        return $this->success('Berhasil', ['user' => $customer, 'summary' => $this->summary($id), 'machines_paginated' => $machines]);
    }

    public function export(string $id)
    {
        $customer = $this->customer($id);
        $summary = $this->summary($id);
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Profil Pelanggan');
        $headers = ['ID Pelanggan', 'Nama', 'Perusahaan', 'Email', 'Telepon', 'Cabang Terdaftar', 'Alamat', 'Kota', 'Tanggal Registrasi', 'Jumlah Mesin', 'Jumlah WO', 'Order Terakhir Dibuat'];
        $values = [$customer->id, $customer->name, $customer->customer?->company_name, $customer->email, $customer->mobile_number,
            $customer->branches->pluck('name')->implode(', '), $customer->profile?->address_detail, $customer->profile?->address_city,
            $customer->created_at?->format('Y-m-d H:i:s'), $summary['machine_count'], $summary['service_count'], $summary['last_service_at']];
        $sheet->fromArray([$headers]);
        $sheet->getStyle('A1:L1')->getFont()->setBold(true);
        foreach ($values as $i => $value) {
            $sheet->setCellValueExplicit([$i + 1, 2], in_array($i, [9, 10], true) ? (int) $value : (string) ($value ?? ''),
                in_array($i, [9, 10], true) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
        }
        foreach (range('A', 'L') as $column) $sheet->getColumnDimension($column)->setWidth(24);
        DB::table('service_export_audits')->insert(['user_id' => auth()->id(), 'report' => 'customer_profile', 'filters' => json_encode(['customer_id' => $id]), 'created_at' => now(), 'updated_at' => now()]);
        return response()->streamDownload(function () use ($book) {
            try { (new Xlsx($book))->save('php://output'); } finally { $book->disconnectWorksheets(); }
        }, 'profil-pelanggan.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function exportMaster(Request $request)
    {
        $viewer = auth()->user();
        abort_unless(in_array($viewer->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN, Role::TYPE_HEAD_TECH], true), 403);
        $filters = $request->validate(['keyword' => 'nullable|string|max:255']);
        $query = User::query()->where('type', Role::TYPE_CUSTOMER)->with(['customer', 'profile', 'branches']);
        if (!empty($filters['keyword'])) $query->where('name', (\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'), '%' . $filters['keyword'] . '%');
        if ($viewer->type !== Role::TYPE_SUPER_ADMIN) {
            $ids = $viewer->branches->pluck('id')->all();
            $query->whereHas('branches', fn ($b) => $b->whereIn('branches.id', $ids));
        }
        abort_if((clone $query)->count() > 2000, 422, 'Terlalu banyak pelanggan; persempit pencarian nama.');
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Master Pelanggan');
        $sheet->fromArray([['ID Pelanggan', 'Nama', 'Perusahaan', 'Email', 'Telepon', 'Cabang Terdaftar', 'Alamat', 'Kota', 'Tanggal Registrasi', 'Jumlah Mesin', 'Jumlah WO', 'Order Terakhir Dibuat']]);
        $sheet->getStyle('A1:L1')->getFont()->setBold(true);
        $row = 2;
        foreach ($query->orderBy('users.created_at', 'desc')->get() as $customer) {
            $summary = $this->summary($customer->id);
            $branches = $viewer->type === Role::TYPE_SUPER_ADMIN ? $customer->branches : $customer->branches->whereIn('id', $ids);
            $values = [$customer->id, $customer->name, $customer->customer?->company_name, $customer->email, $customer->mobile_number,
                $branches->pluck('name')->implode(', '), $customer->profile?->address_detail, $customer->profile?->address_city,
                $customer->created_at?->format('Y-m-d H:i:s'), $summary['machine_count'], $summary['service_count'], $summary['last_service_at']];
            foreach ($values as $i => $value) {
                $sheet->setCellValueExplicit([$i + 1, $row], in_array($i, [9, 10], true) ? (int) $value : (string) ($value ?? ''),
                    in_array($i, [9, 10], true) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
            $row++;
        }
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:L1');
        foreach (range('A', 'L') as $column) $sheet->getColumnDimension($column)->setWidth(24);
        DB::table('service_export_audits')->insert(['user_id' => $viewer->id, 'report' => 'customer_master', 'filters' => json_encode($filters), 'created_at' => now(), 'updated_at' => now()]);
        return response()->streamDownload(function () use ($book) {
            try { (new Xlsx($book))->save('php://output'); } finally { $book->disconnectWorksheets(); }
        }, 'master-pelanggan.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
