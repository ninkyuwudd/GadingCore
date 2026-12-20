<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Http\Requests;
use Prettus\Validator\Contracts\ValidatorInterface;
use Prettus\Validator\Exceptions\ValidatorException;
use App\Traits\ResponseAPI;
use App\Validators\ServiceValidator;
use App\Constants\Status;
use App\UseCases\Service;
use App\UseCases\Notification as NotificationService;

/**
 * Class ServiceController.
 *
 * @package namespace App\Http\Controllers;
 */
class ServiceController extends Controller
{
    use ResponseAPI;

    private $serviceUC;
    protected $validator;
    protected $notificationService;

    /**
     * ServiceController constructor.
     *
     * @param Service $serviceUC
     * @param ServiceValidator $validator
     */
    public function __construct(Service $serviceUC, ServiceValidator $validator, NotificationService $notificationService)
    {
        $this->serviceUC = $serviceUC;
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
        $params = $request->all();
        $params['user_customer_id'] = auth()->user()->id;
        $services = $this->serviceUC->getPaginated($params);
        return $this->success(trans('messages.success'), $services);
    }

    public function customerBooking(Request $request)
    {
        // A customer must complete their profile (name, phone, address)
        // before ordering. The app shows a pop-up; this is the server guard.
        $missing = $this->missingProfileFields(auth()->user());
        if (!empty($missing)) {
            return $this->error(
                'Lengkapi profil Anda (termasuk alamat dan cabang) sebelum membuat pesanan.',
                ['profile_incomplete' => true, 'missing' => $missing],
                422
            );
        }

        try {
            $this->validator->with($request->all())->passesOrFail('customer_booking');

            $input = $request->all();
            $input['user_customer_id'] = auth()->user()->id;

            $service = $this->serviceUC->customerBooking($input, $input['user_customer_id']);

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

    private function missingProfileFields($user): array
    {
        $profile = $user->profile;
        $required = [
            'full_name' => $profile->full_name ?? null,
            'mobile_number' => $user->mobile_number ?? null,
            'address_detail' => $profile->address_detail ?? null,
            'address_province' => $profile->address_province ?? null,
            'address_city' => $profile->address_city ?? null,
            'address_district' => $profile->address_district ?? null,
            // The branch is part of the order number, so it is required.
            'branch' => $user->branches()->exists() ? 'ok' : null,
        ];

        return array_keys(array_filter($required, fn ($value) => trim((string) $value) === ''));
    }

    public function customerUpdateBooking(Request $request, string $service_id)
    {
        $user = auth()->user();
        $service = $this->serviceUC->find($service_id);

        if ($service->status != Status::PENDING) {
            return $this->error('messages.invalid_status', '', '403');
        }

        if ($service->user_customer_id != $user->id) {
            return $this->error(trans('messages.invalid_user'), '', '403');
        }

        try {
            $this->validator->with($request->all())->passesOrFail('customer_update_booking');

            $service = $this->serviceUC->updateBooking($service_id, $request->all(), $user->id);
            $this->notificationService->serviceStatusChanged($service, $user->id, 'Pemesanan Diperbarui', 'diperbarui');

            $response = [
                'service' => $service
            ];

            return $this->success(trans('messages.success'), $response);

        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function getDetail(string $service_id)
    {
        $service = $this->serviceUC->find($service_id, true);

        if (empty($service)) {
            return $this->error(trans('messages.not_found'), '', '404');
        }

        $user = auth()->user();
        if ($service->user_customer_id != $user->id) {
            return $this->error(trans('messages.invalid_user'), '', '403');
        }

        $response = [
            'service' => $service
        ];

        return $this->success(trans('messages.success'), $response);
    }

    public function cancel(Request $request, string $service_id)
    {
        $user = auth()->user();
        $service = $this->serviceUC->find($service_id);

        if ($service->status != Status::PENDING) {
            return $this->error('messages.invalid_status', '', '403');
        }

        if ($service->user_customer_id != $user->id) {
            return $this->error(trans('messages.invalid_user'), '', '403');
        }

        try {
            $this->validator->with($request->all())->passesOrFail('cancel');

            $service = $this->serviceUC->progressUpdate(Status::CANCELED, $service_id, $user->id, $request->all());
            $this->notificationService->serviceStatusChanged($service, $user->id, 'Pemesanan Dibatalkan', 'dibatalkan');

            $response = [
                'service' => $service
            ];

            return $this->success(trans('messages.success'), $response);

        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }

    }

    public function finish(Request $request, string $service_id)
    {
        $user = auth()->user();
        $service = $this->serviceUC->find($service_id);

        if ($service->status != Status::VALIDATING) {
            return $this->error('messages.invalid_status', '', '403');
        }

        if ($service->user_customer_id != $user->id) {
            return $this->error(trans('messages.invalid_user'), '', '403');
        }

        try {
            $this->validator->with($request->all())->passesOrFail('complete');

            $service = $this->serviceUC->progressUpdate(Status::FINISHED, $service_id, $user->id, $request->all());

            $this->notificationService->serviceStatusChanged($service, $user->id, 'Pelayanan Dikonfirmasi', 'dikonfirmasi selesai oleh pelanggan');


            $response = [
                'service' => $service
            ];

            return $this->success(trans('messages.success'), $response);

        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }

    }

    public function detailLog($service_id)
    {
        $user = auth()->user();
        $service = $this->serviceUC->find($service_id);

        if ($service->user_customer_id != $user->id) {
            return $this->error(trans('messages.invalid_user'), '', '403');
        }

        $service_logs = $this->serviceUC->getLogs($service_id);

        $response = [
            'service' => $service
        ];

        return $this->success(trans('messages.success'), $response);
    }
}
