<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Role;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Constants\Status;
use App\Traits\ResponseAPI;
use App\UseCases\Analytics;
use App\Validators\ServiceValidator;
use Prettus\Validator\Exceptions\ValidatorException;
use App\UseCases\Service;
use Exception;
use Prettus\Validator\Contracts\ValidatorInterface;
use App\UseCases\Notification as NotificationService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Illuminate\Support\Facades\DB;

class ServiceController extends Controller
{
    use ResponseAPI;

    private $serviceUC;
    private $analyticUC;
    protected $validator;
    protected $notificationService;

    /**
     * ServiceController constructor.
     *
     * @param Service $serviceUC
     * @param ServiceValidator $validator
     */
    public function __construct(Service $serviceUC, Analytics $analyticUC, ServiceValidator $validator, NotificationService $notificationService)
    {
        $this->serviceUC = $serviceUC;
        $this->analyticUC = $analyticUC;
        $this->validator = $validator;
        $this->notificationService = $notificationService;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $params = $this->serviceFilters($request);

        $services_paginated = $this->serviceUC->getPaginated($params);
        $response = [
            'services_paginated' => $services_paginated
        ];
        return $this->success(trans('messages.success'), $response);
    }

    private function serviceFilters(Request $request): array
    {
        $user = auth()->user();
        abort_unless(in_array($user->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN, Role::TYPE_HEAD_TECH, Role::TYPE_TECH], true), 403);
        $request->validate([
            'branch_id' => 'nullable|exists:branches,id',
            'branch_ids' => 'nullable|array|max:100',
            'branch_ids.*' => 'distinct|exists:branches,id',
            'from_booking_date' => 'nullable|date_format:Y-m-d',
            'to_booking_date' => 'nullable|date_format:Y-m-d|after_or_equal:from_booking_date',
            'from_created_date' => 'nullable|date_format:Y-m-d',
            'to_created_date' => 'nullable|date_format:Y-m-d|after_or_equal:from_created_date',
        ]);
        $params = $request->only(['page', 'size', 'booking_code', 'customer_name', 'technician_name', 'status',
            'from_booking_date', 'to_booking_date', 'from_created_date', 'to_created_date', 'user_customer_id', 'user_technician_id', 'service_type', 'branch_unknown', 'machine_id', 'sort']);
        if ($user->type !== Role::TYPE_SUPER_ADMIN) unset($params['branch_unknown']);
        $params['status_filtered'] = in_array($user->type, [Role::TYPE_TECH, Role::TYPE_HEAD_TECH], true) ? [Status::PENDING] : [];
        $branchId = $request->input('branch_id');
        $branchIds = $request->input('branch_ids', []);
        abort_if($branchId && $branchIds, 422, 'Gunakan satu filter cabang.');
        if ($user->type !== Role::TYPE_SUPER_ADMIN) {
            $allowedBranches = $user->branches->pluck('id')->all();
            abort_if($branchId && !in_array($branchId, $allowedBranches, true), 403);
            abort_if(array_diff($branchIds, $allowedBranches), 403);
            $params['branches'] = $branchId ? [$branchId] : ($branchIds ?: $allowedBranches);
            $params['include_unassigned_pending'] = $user->type === Role::TYPE_ADMIN && !$branchId && !$branchIds;
        } elseif ($branchId) {
            $params['branches'] = [$branchId];
        } elseif ($branchIds) {
            $params['branches'] = $branchIds;
        }
        if ($user->type === Role::TYPE_TECH) {
            $params['user_technician_id'] = $user->id;
        }
        return $params;
    }

    private function authorizeService(string $id, array $roles): void
    {
        $user = auth()->user();
        abort_unless(in_array($user->type, $roles, true), 403);
        $service = \App\Entities\Service::with('customer.branches')->findOrFail($id);
        if ($user->type === Role::TYPE_SUPER_ADMIN) return;
        $branches = $user->branches->pluck('id');
        $pending = $user->type === Role::TYPE_ADMIN && !$service->branch_id && $service->status === Status::PENDING
            && $service->customer->branches->pluck('id')->intersect($branches)->isNotEmpty();
        abort_unless(($service->branch_id && $branches->contains($service->branch_id)) || $pending, 403);
        if ($user->type === Role::TYPE_TECH) abort_unless($service->user_technician_id === $user->id, 403);
    }

    public function export(Request $request)
    {
        $params = $this->serviceFilters($request);
        $services = $this->serviceUC->getForExport($params);
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Data Service');
        $headers = ['No. Booking', 'Tanggal Dibuat', 'Tanggal Booking', 'Pelanggan', 'Perusahaan', 'Cabang Penanggung Jawab', 'Teknisi', 'Jadwal Service', 'Mesin', 'Layanan', 'Status', 'ID WO', 'ID Pelanggan', 'ID Mesin', 'Nomor Seri', 'Keluhan', 'Mulai Service', 'Selesai Perbaikan Teknisi', 'Waktu Diterima', 'Respons (menit)', 'Order ke Selesai Perbaikan (menit)', 'Deskripsi Service', 'Cabang Pelanggan Saat Ini (belum diverifikasi)'];
        $sheet->fromArray([$headers]);
        $sheet->getStyle('A1:W1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:W1');
        foreach ($services as $index => $service) {
            $acceptedAt = $service->logs->where('service_status', Status::ACCEPTED)->whereNotNull('timestamp')->sortBy('timestamp')->first()?->timestamp;
            $finishedAt = $service->detail?->finish_datetime;
            $values = [
                $service->booking_code, $service->created_at?->format('Y-m-d H:i:s'), $service->booking_datetime,
                $service->customer?->name, $service->customer?->customer?->company_name, $service->branch?->name ?? 'Belum diketahui',
                $service->technician?->name, $service->detail?->schedule_datetime,
                $service->machine?->masterMachine?->name ?? $service->machine?->name,
                ['SERVICES' => 'Servis', 'NEW_INSTALL' => 'Install Baru'][$service->service_type] ?? $service->service_type,
                [Status::PENDING => 'Menunggu', Status::ACCEPTED => 'Diterima', Status::ONGOING => 'Outstanding',
                    Status::ONGOING2 => 'Outstanding', Status::PROCESSING => 'Proses Perbaikan',
                    Status::VALIDATING => 'Persetujuan Customer', Status::FINISHED => 'Finish',
                    Status::REJECTED => 'Ditolak', Status::CANCELED => 'Cancel'][$service->status] ?? 'Tidak diketahui',
                $service->id, $service->user_customer_id, $service->machine_id, $service->machine?->serial_number,
                $service->detail?->problem, $service->detail?->start_datetime, $finishedAt, $acceptedAt,
                $acceptedAt && $service->created_at ? \Carbon\Carbon::parse($service->created_at)->diffInMinutes(\Carbon\Carbon::parse($acceptedAt), false) : null,
                $finishedAt && $service->created_at ? \Carbon\Carbon::parse($service->created_at)->diffInMinutes(\Carbon\Carbon::parse($finishedAt), false) : null,
                $service->detail?->description,
                auth()->user()->type === Role::TYPE_SUPER_ADMIN && !$service->branch_id ? $service->customer?->branches->pluck('name')->implode(', ') : '',
            ];
            foreach ($values as $column => $value) {
                $sheet->setCellValueExplicit([$column + 1, $index + 2], (string) ($value ?? ''), DataType::TYPE_STRING);
            }
            foreach ([19, 20] as $column) {
                if ($values[$column] !== null) $sheet->setCellValueExplicit([$column + 1, $index + 2], (float) $values[$column], DataType::TYPE_NUMERIC);
            }
            foreach (['B' => $service->created_at, 'C' => $service->booking_datetime, 'H' => $service->detail?->schedule_datetime, 'Q' => $service->detail?->start_datetime, 'R' => $finishedAt, 'S' => $acceptedAt] as $column => $date) {
                if ($date) {
                    $cell = $column . ($index + 2);
                    $sheet->setCellValue($cell, ExcelDate::PHPToExcel(\Carbon\Carbon::parse($date)));
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('yyyy-mm-dd hh:mm:ss');
                }
            }
        }
        foreach (range('A', 'W') as $column) $sheet->getColumnDimension($column)->setWidth(22);
        DB::table('service_export_audits')->insert(['user_id' => auth()->id(), 'report' => 'service', 'filters' => json_encode($params), 'created_at' => now(), 'updated_at' => now()]);
        return response()->streamDownload(function () use ($book) {
            try {
                (new Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, 'data-service-' . now()->format('Y-m-d') . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function exportActivity(Request $request)
    {
        $request->validate([
            'activity_from' => 'nullable|date_format:Y-m-d',
            'activity_to' => 'nullable|date_format:Y-m-d|after_or_equal:activity_from',
        ]);
        $params = $this->serviceFilters($request);
        $params['activity_from'] = $request->input('activity_from');
        $params['activity_to'] = $request->input('activity_to');
        $logs = $this->serviceUC->getActivityForExport($params);
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Aktivitas Service');
        $sheet->fromArray([['Waktu Aktivitas', 'No. Booking', 'Pelanggan', 'Cabang WO Saat Ini', 'Mesin',
            'Teknisi Saat Ini', 'Status Tercatat', 'Petugas', 'Peran Saat Dicatat']]);
        $sheet->getStyle('A1:I1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:I1');
        $statusNames = [Status::PENDING => 'Menunggu', Status::ACCEPTED => 'Diterima', Status::ONGOING => 'Outstanding',
            Status::ONGOING2 => 'Outstanding', Status::PROCESSING => 'Proses Perbaikan', Status::VALIDATING => 'Persetujuan Customer',
            Status::FINISHED => 'Finish', Status::REJECTED => 'Ditolak', Status::CANCELED => 'Cancel'];
        foreach ($logs as $index => $log) {
            $service = $log->service;
            $values = ['', $service?->booking_code, $service?->customer?->name, $service?->branch?->name ?? 'Belum diketahui',
                $service?->machine?->masterMachine?->name ?? $service?->machine?->name,
                $service?->technician?->name, $statusNames[(int) $log->service_status] ?? 'Tidak diketahui',
                $log->user?->name, $log->actor_role];
            foreach ($values as $column => $value) {
                $sheet->setCellValueExplicit([$column + 1, $index + 2], (string) ($value ?? ''), DataType::TYPE_STRING);
            }
            if ($log->timestamp) {
                $cell = 'A' . ($index + 2);
                $sheet->setCellValue($cell, ExcelDate::PHPToExcel(\Carbon\Carbon::parse($log->timestamp)));
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('yyyy-mm-dd hh:mm:ss');
            }
        }
        foreach (range('A', 'I') as $column) $sheet->getColumnDimension($column)->setWidth(25);
        DB::table('service_export_audits')->insert(['user_id' => auth()->id(), 'report' => 'service_activity', 'filters' => json_encode($params), 'created_at' => now(), 'updated_at' => now()]);
        return response()->streamDownload(function () use ($book) {
            try {
                (new Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, 'aktivitas-service-' . now()->format('Y-m-d') . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function create(Request $request)
    {
        try {
            $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_CREATE);

            // The customer's branch is part of the order number.
            $customerHasBranch = \App\Entities\User::whereKey($request->input('user_customer_id'))->whereHas('branches')->exists();
            if (!$customerHasBranch) {
                return $this->error('Customer ini belum punya cabang. Isi cabangnya dulu di data customer.', [], 422);
            }

            $service = $this->serviceUC->customerBooking($request->all(), auth()->user()->id);
            $this->notificationService->serviceStatusChanged($service, auth()->id(), 'Pemesanan Baru', 'dibuat');

            $response = [
                'service' => $service
            ];

            return $this->success('messages.success', $response);
        } catch (\Prettus\Validator\Exceptions\ValidatorException $e) {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);

        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function getDetail($service_id)
    {
        $user = auth()->user();
        abort_unless(in_array($user->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN, Role::TYPE_HEAD_TECH, Role::TYPE_TECH], true), 403);
        $service = $this->serviceUC->find($service_id, true);
        abort_if(!$service, 404);
        if ($user->type !== Role::TYPE_SUPER_ADMIN) {
            $allowed = $user->branches->pluck('id')->all();
            $pendingAllowed = $user->type === Role::TYPE_ADMIN && !$service->branch_id && $service->status === Status::PENDING
                && $service->customer->branches->pluck('id')->intersect($allowed)->isNotEmpty();
            abort_unless(in_array($service->branch_id, $allowed, true) || $pendingAllowed, 403);
            if ($user->type === Role::TYPE_TECH) abort_unless($service->user_technician_id === $user->id, 403);
        }
        $service->branch_history = DB::table('service_branch_history as h')
            ->leftJoin('branches as f', 'f.id', '=', 'h.from_branch_id')
            ->join('branches as t', 't.id', '=', 'h.to_branch_id')
            ->join('users as u', 'u.id', '=', 'h.user_id')
            ->where('h.service_id', $service_id)->orderBy('h.id')
            ->select('h.created_at', 'h.reason', 'f.name as from_branch', 't.name as to_branch', 'u.name as actor')->get();

        $response = [
            'service' => $service
        ];

        return $this->success(trans('messages.success'), $response);
    }

    public function updateData(Request $request, $service_id)
    {
        $this->authorizeService($service_id, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN, Role::TYPE_HEAD_TECH]);
        try
        {
            $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_UPDATE);

            $item = $this->serviceUC->find($service_id, false);
            $item->load('detail');

            if ($item === null) {
                throw new Exception(trans('messages.not_found'));
            }

            $exist = $this->serviceUC->checkEmailOrMobileNumberWithoutId($request->all(), $item->user_customer_id);

            if ($exist) {
                throw new Exception(trans('messages.email_or_mobile_number_already_registered'));
            }

            $previousSchedule = $item->detail?->schedule_datetime;
            // The app saves the data right before accepting a new booking; the
            // acceptance then sends ONE notification that includes the schedule,
            // so this save stays silent. Only for a booking not accepted yet.
            $partOfAcceptance = $request->boolean('accepting')
                && $item->status === Status::PENDING && !$item->branch_id;
            $service = $this->serviceUC->updateDataByAdmin($service_id, $request->all(), auth()->user()->id);

            if ($partOfAcceptance) {
                // no notification here (see above)
            } elseif ($request->schedule_datetime !== null &&
                strtotime($request->schedule_datetime) !== ($previousSchedule ? strtotime($previousSchedule) : false)
            ) {
                $this->notificationService->serviceStatusChanged($service, auth()->id(), 'Perubahan Jadwal', 'diubah jadwalnya');
            } else {
                $this->notificationService->serviceStatusChanged($service, auth()->id(), 'Pemesanan Diperbarui', 'diperbarui');
            }

            $response = [
                'service' => $service
            ];
            return $this->success(trans('messages.success'), $response);

        }
        catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e)
        {
            throw $e;
        }
        catch (ValidatorException $e)
        {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        }
        catch (\Exception $e)
        {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function accept(Request $request, $service_id)
    {
        $user = auth()->user();
        abort_unless(in_array($user->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN], true), 403);
        $data = $request->validate([
            'branch_id' => 'required|exists:branches,id',
            // Written once, on acceptance; shown to admin, technician and customer.
            'note' => 'nullable|string|max:500',
        ]);
        abort_unless(DB::table('branches')->where('id', $data['branch_id'])->where('is_active', true)->exists(), 422, 'Cabang tidak aktif.');
        if ($user->type !== Role::TYPE_SUPER_ADMIN) {
            abort_unless($user->branches->pluck('id')->contains($data['branch_id']), 403);
        }
        try
        {
            $this->validator->with($request->all())->passesOrFail('accept_booking');
            $service = DB::transaction(function () use ($service_id, $data, $user) {
                $target = \App\Entities\Service::with('customer.branches')->whereKey($service_id)->lockForUpdate()->firstOrFail();
                abort_unless($target->status === Status::PENDING && !$target->branch_id, 422, 'Booking sudah diproses.');
                if ($user->type !== Role::TYPE_SUPER_ADMIN) {
                    abort_unless($target->customer->branches->pluck('id')->intersect($user->branches->pluck('id'))->isNotEmpty(), 403);
                }
                $target->branch_id = $data['branch_id'];
                // The order number carries the branch code; another branch
                // than the customer's gives it that branch's next number.
                $target->booking_code = \App\Support\BookingCode::forBranch($target->booking_code, \App\Entities\Branch::find($data['branch_id']));
                $note = trim((string) ($data['note'] ?? ''));
                if ($note !== '' && empty($target->admin_note)) {
                    $target->admin_note = $note;
                    $target->admin_note_by = $user->id;
                    $target->admin_note_by_name = $user->name;
                    $target->admin_note_at = now();
                }
                $target->save();
                DB::table('service_branch_history')->insert(['service_id' => $target->id, 'from_branch_id' => null,
                    'to_branch_id' => $data['branch_id'], 'user_id' => $user->id, 'reason' => 'Penerimaan booking',
                    'created_at' => now(), 'updated_at' => now()]);
                return $this->serviceUC->progressUpdate(Status::ACCEPTED, $service_id, $user->id);
            });

            if (empty($service)) {
                return $this->error(trans('messages.validation_error'), 'Service not found', 404);
            }

            // One notification for acceptance + schedule (the schedule may have
            // been set in the same step, see updateData).
            $action = 'diterima';
            $schedule = \App\Entities\ServiceDetail::where('service_id', $service_id)->value('schedule_datetime');
            if ($schedule) {
                $action .= '. Jadwal service: ' . \Carbon\Carbon::parse($schedule)->locale('id')->translatedFormat('d F Y, H:i');
            }
            $this->notificationService->serviceStatusChanged($service, auth()->id(), 'Pemesanan Diterima', $action);

            $response = [
                'service' => $service
            ];
            return $this->success(trans('messages.success'), $response);
        }
        catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e)
        {
            throw $e;
        }
        catch (ValidatorException $e)
        {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        }
        catch (\Exception $e)
        {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function reject(Request $request, $service_id)
    {
        $this->authorizeService($service_id, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN]);
        try
        {
            $this->validator->with($request->all())->passesOrFail('reject_booking');

            $service = $this->serviceUC->progressUpdate(Status::REJECTED, $service_id, auth()->user()->id, $request->all());
            $this->notificationService->serviceStatusChanged($service, auth()->id(), 'Pemesanan Ditolak', 'ditolak');
            $response = [
                'service' => $service
            ];
            return $this->success(trans('messages.success'), $response);
        }
        catch (ValidatorException $e)
        {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        }
        catch (\Exception $e)
        {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function assignTechnician(Request $request, $service_id)
    {
        try
        {
            $this->validator->with($request->all())->passesOrFail('assign_technician');
            $user = auth()->user();
            if (!in_array($user->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN, Role::TYPE_HEAD_TECH], true)) {
                return $this->error('Tidak memiliki akses untuk menugaskan teknisi', [], 403);
            }
            $existing = $this->serviceUC->find($service_id);
            if (!$existing) return $this->error('Service tidak ditemukan', [], 404);
            $technician = \App\Entities\User::with('branches')->where('type', Role::TYPE_TECH)
                ->where('is_active', true)->find($request->input('user_technician_id'));
            $technicianBranches = $technician?->branches->where('is_active', true)->pluck('id')->all() ?? [];
            if (!$existing->branch_id || !$technician || !in_array($existing->branch_id, $technicianBranches, true)
                || ($user->type !== Role::TYPE_SUPER_ADMIN && !$user->branches->pluck('id')->contains($existing->branch_id))) {
                return $this->error('Teknisi dan service harus berada di cabang yang dapat diakses', [], 403);
            }

            $previousTechnician = $existing->user_technician_id;
            $service = $this->serviceUC->progressUpdate(Status::ONGOING, $service_id, auth()->user()->id, $request->all());

            $this->notificationService->serviceStatusChanged(
                $service,
                auth()->id(),
                'Penugasan Teknisi',
                $previousTechnician ? 'dialihkan kepada teknisi' : 'ditugaskan kepada teknisi',
                array_filter([$previousTechnician])
            );

            $response = [
                'service' => $service
            ];
            return $this->success(trans('messages.success'), $response);
        }
        catch (ValidatorException $e)
        {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        }
        catch (\Exception $e)
        {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function processing(Request $request, $service_id)
    {
        $target = $this->serviceUC->find($service_id);
        if (!$target) return $this->error('Service tidak ditemukan', [], 404);
        if (auth()->user()->type !== Role::TYPE_TECH || $target->user_technician_id !== auth()->id()) {
            return $this->error('Lokasi hanya dapat dikirim oleh teknisi yang ditugaskan', [], 403);
        }
        try
        {
            $this->validator->with($request->all())->passesOrFail('processing');

            $service = $this->serviceUC->progressUpdate(Status::PROCESSING, $service_id, auth()->user()->id, $request->all());

            $this->notificationService->serviceStatusChanged($service, auth()->id(), 'Pelayanan Dimulai', 'mulai dikerjakan');

            $response = [
                'service' => $service
            ];
            return $this->success(trans('messages.success'), $response);
        }
        catch (ValidatorException $e)
        {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        }
        catch (\Exception $e)
        {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function toApproval(Request $request, $service_id)
    {
        try
        {
            $this->validator->with($request->all())->passesOrFail('validating');

            $service = $this->serviceUC->progressUpdate(Status::VALIDATING, $service_id, auth()->user()->id, $request->all());

            $this->notificationService->serviceStatusChanged($service, auth()->id(), 'Menunggu Konfirmasi', 'selesai dikerjakan dan menunggu konfirmasi pelanggan');

            $response = [
                'service' => $service
            ];
            return $this->success(trans('messages.success'), $response);
        }
        catch (ValidatorException $e)
        {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        }
        catch (\Exception $e)
        {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function updateList(Request $request, $service_id)
    {
        try
        {
            $this->validator->with($request->all())->passesOrFail('update_list');

            $user_id = auth()->user()->id;
            $service = $this->serviceUC->updateList($service_id, $request->all(), $user_id);
            $this->notificationService->serviceStatusChanged($service, $user_id, 'Rincian Service Diperbarui', 'diperbarui rincian servicenya');
            $response = [
                'service' => $service
            ];
            return $this->success(trans('messages.success'), $response);
        }
        catch (ValidatorException $e)
        {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        }
        catch (\Exception $e)
        {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function logGeoLocation(Request $request, $service_id)
    {
        $target = $this->serviceUC->find($service_id);
        if (!$target) return $this->error('Service tidak ditemukan', [], 404);
        if (auth()->user()->type !== Role::TYPE_TECH || $target->user_technician_id !== auth()->id()) {
            return $this->error('Lokasi hanya dapat dikirim oleh teknisi yang ditugaskan', [], 403);
        }
        if (!in_array($target->status, [Status::ONGOING, Status::ONGOING2, Status::PROCESSING, Status::VALIDATING], true)) {
            return $this->error('Lokasi hanya dapat dikirim untuk pekerjaan aktif', [], 422);
        }
        try
        {
            $this->validator->with($request->all())->passesOrFail('log_geo_location');

            $input = $request->all();

            $input['user_id'] = auth()->user()->id;

            $service = $this->serviceUC->logGeoLocation($service_id, $input);
            $response = [
                'service' => $service
            ];
            return $this->success(trans('messages.success'), $response);
        }
        catch (ValidatorException $e)
        {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        }
        catch (\Exception $e)
        {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function analytics(Request $request)
    {
        try {
            $this->validator->with($request->all())->passesOrFail('dashboard_params');

            $input = $request->only(['date_from', 'date_to', 'branch_id', 'technician_id']);

            $user = auth()->user();
            if (!in_array($user->type, [Role::TYPE_SUPER_ADMIN, Role::TYPE_ADMIN, Role::TYPE_HEAD_TECH, Role::TYPE_TECH], true)) {
                return $this->error('Tidak memiliki akses ke dashboard', [], 403);
            }
            if ($user->type !== Role::TYPE_SUPER_ADMIN) {
                $branchIds = $user->branches->pluck('id')->all();
                if (!empty($input['branch_id']) && !in_array($input['branch_id'], $branchIds, true)) {
                    return $this->error('Tidak memiliki akses ke cabang tersebut', [], 403);
                }
                $input['allowed_branch_ids'] = $branchIds;
            }
            if ($user->type === Role::TYPE_TECH) {
                if (!empty($input['technician_id']) && $input['technician_id'] !== $user->id) {
                    return $this->error('Tidak memiliki akses ke teknisi tersebut', [], 403);
                }
                $input['technician_id'] = $user->id;
            }

            $analytics = $this->analyticUC->analytics($input);
            return $this->success(trans('messages.success'), $analytics);
        }
        catch (ValidatorException $e)
        {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        }
        catch (\Exception $e)
        {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }
}
