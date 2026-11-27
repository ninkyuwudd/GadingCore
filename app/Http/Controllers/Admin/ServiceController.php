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
            'from_booking_date' => 'nullable|date_format:Y-m-d',
            'to_booking_date' => 'nullable|date_format:Y-m-d|after_or_equal:from_booking_date',
        ]);
        $params = $request->only(['page', 'size', 'booking_code', 'customer_name', 'technician_name', 'status',
            'from_booking_date', 'to_booking_date', 'user_customer_id', 'user_technician_id']);
        $params['status_filtered'] = in_array($user->type, [Role::TYPE_TECH, Role::TYPE_HEAD_TECH], true) ? [Status::PENDING] : [];
        $branchId = $request->input('branch_id');
        if ($user->type !== Role::TYPE_SUPER_ADMIN) {
            $allowedBranches = $user->branches->pluck('id')->all();
            abort_if($branchId && !in_array($branchId, $allowedBranches, true), 403);
            $params['branches'] = $branchId ? [$branchId] : $allowedBranches;
        } elseif ($branchId) {
            $params['branches'] = [$branchId];
        }
        if ($user->type === Role::TYPE_TECH) {
            $params['user_technician_id'] = $user->id;
        }
        return $params;
    }

    public function export(Request $request)
    {
        $params = $this->serviceFilters($request);
        $services = $this->serviceUC->getForExport($params);
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Data Service');
        $headers = ['No. Booking', 'Tanggal Dibuat', 'Tanggal Booking', 'Pelanggan', 'Perusahaan', 'Cabang', 'Teknisi', 'Jadwal Service', 'Mesin', 'Layanan', 'Status'];
        $sheet->fromArray([$headers]);
        $sheet->getStyle('A1:K1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:K1');
        foreach ($services as $index => $service) {
            $branches = $service->customer?->branches ?? collect();
            if (array_key_exists('branches', $params)) $branches = $branches->whereIn('id', $params['branches']);
            $values = [
                $service->booking_code, $service->created_at?->format('Y-m-d H:i:s'), $service->booking_datetime,
                $service->customer?->name, $service->customer?->customer?->company_name, $branches->pluck('name')->implode(', '),
                $service->technician?->name, $service->detail?->schedule_datetime,
                $service->machine?->masterMachine?->name ?? $service->machine?->name,
                ['SERVICES' => 'Servis', 'NEW_INSTALL' => 'Install Baru'][$service->service_type] ?? $service->service_type,
                [Status::PENDING => 'Menunggu', Status::ACCEPTED => 'Diterima', Status::ONGOING => 'Outstanding',
                    Status::ONGOING2 => 'Outstanding', Status::PROCESSING => 'Proses Perbaikan',
                    Status::VALIDATING => 'Persetujuan Customer', Status::FINISHED => 'Finish',
                    Status::REJECTED => 'Ditolak', Status::CANCELED => 'Cancel'][$service->status] ?? 'Tidak diketahui',
            ];
            foreach ($values as $column => $value) {
                $sheet->setCellValueExplicit([$column + 1, $index + 2], (string) ($value ?? ''), DataType::TYPE_STRING);
            }
            foreach (['B' => $service->created_at, 'C' => $service->booking_datetime, 'H' => $service->detail?->schedule_datetime] as $column => $date) {
                if ($date) {
                    $cell = $column . ($index + 2);
                    $sheet->setCellValue($cell, ExcelDate::PHPToExcel(\Carbon\Carbon::parse($date)));
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('yyyy-mm-dd hh:mm:ss');
                }
            }
        }
        foreach (range('A', 'K') as $column) $sheet->getColumnDimension($column)->setWidth(22);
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
        $sheet->fromArray([['Waktu Aktivitas', 'No. Booking', 'Pelanggan', 'Cabang Pelanggan Saat Ini', 'Mesin',
            'Teknisi Saat Ini', 'Status Tercatat', 'Petugas', 'Peran Saat Dicatat']]);
        $sheet->getStyle('A1:I1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:I1');
        $statusNames = [Status::PENDING => 'Menunggu', Status::ACCEPTED => 'Diterima', Status::ONGOING => 'Outstanding',
            Status::ONGOING2 => 'Outstanding', Status::PROCESSING => 'Proses Perbaikan', Status::VALIDATING => 'Persetujuan Customer',
            Status::FINISHED => 'Finish', Status::REJECTED => 'Ditolak', Status::CANCELED => 'Cancel'];
        foreach ($logs as $index => $log) {
            $service = $log->service;
            $branches = $service?->customer?->branches ?? collect();
            if (array_key_exists('branches', $params)) $branches = $branches->whereIn('id', $params['branches']);
            $values = ['', $service?->booking_code, $service?->customer?->name, $branches->pluck('name')->implode(', '),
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
        $service = $this->serviceUC->find($service_id, true);

        $response = [
            'service' => $service
        ];

        return $this->success(trans('messages.success'), $response);
    }

    public function updateData(Request $request, $service_id)
    {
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
            $service = $this->serviceUC->updateDataByAdmin($service_id, $request->all(), auth()->user()->id);

            if ($request->schedule_datetime !== null &&
                strtotime($request->schedule_datetime) !== ($previousSchedule ? strtotime($previousSchedule) : false)
            ) {
                $this->notificationService->scheduleChange(
                    auth()->user()->id,
                    $item->user_customer_id,
                    $item->id,
                    $item->booking_code
                );
            }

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

    public function accept(Request $request, $service_id)
    {
        try
        {
            $this->validator->with($request->all())->passesOrFail('accept_booking');

            $service = $this->serviceUC->progressUpdate(Status::ACCEPTED, $service_id, auth()->user()->id);

            if (empty($service)) {
                return $this->error(trans('messages.validation_error'), 'Service not found', 404);
            }

            $this->notificationService->bookingAccepted(auth()->user()->id, $service->user_customer_id, $service->user_admin_id, $service->id, $service->booking_code);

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

    public function reject(Request $request, $service_id)
    {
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
            $customerBranches = $existing->customer?->branches()->where('branches.is_active', true)->pluck('branches.id')->all() ?? [];
            $technicianBranches = $technician?->branches->where('is_active', true)->pluck('id')->all() ?? [];
            $sharedBranches = array_intersect($customerBranches, $technicianBranches);
            if ($user->type !== Role::TYPE_SUPER_ADMIN) $sharedBranches = array_intersect($sharedBranches, $user->branches->pluck('id')->all());
            if (!$technician || !$sharedBranches) return $this->error('Teknisi dan service harus berada di cabang yang dapat diakses', [], 403);

            $previousTechnician = $existing->user_technician_id;
            $service = $this->serviceUC->progressUpdate(Status::ONGOING, $service_id, auth()->user()->id, $request->all());

            if ($previousTechnician !== null) {
                $this->notificationService->technicianReAssign(
                    auth()->user()->id,
                    $service->user_technician_id,
                    $service->user_customer_id,
                    $service->user_admin_id,
                    $service->id,
                    $service->booking_code,
                    $previousTechnician
                );
            } else {
                $this->notificationService->bookingAssignedTechnician(
                    auth()->user()->id,
                    $service->user_technician_id,
                    $service->user_customer_id,
                    $service->user_admin_id,
                    $service->id,
                    $service->booking_code
                );
            }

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

            $this->notificationService->technicianStartService(
                auth()->user()->id,
                $service->user_technician_id,
                $service->user_customer_id,
                $service->user_admin_id,
                $service->user_head_technician_id,
                $service->id,
                $service->booking_code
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

    public function toApproval(Request $request, $service_id)
    {
        try
        {
            $this->validator->with($request->all())->passesOrFail('validating');

            $service = $this->serviceUC->progressUpdate(Status::VALIDATING, $service_id, auth()->user()->id, $request->all());

            $this->notificationService->technicianFinishService(
                auth()->user()->id,
                $service->user_technician_id,
                $service->user_customer_id,
                $service->user_admin_id,
                $service->user_head_technician_id,
                $service->id,
                $service->booking_code,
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

    public function updateList(Request $request, $service_id)
    {
        try
        {
            $this->validator->with($request->all())->passesOrFail('update_list');

            $user_id = auth()->user()->id;
            $service = $this->serviceUC->updateList($service_id, $request->all(), $user_id);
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
