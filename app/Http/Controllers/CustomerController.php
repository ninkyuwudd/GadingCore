<?php

namespace App\Http\Controllers;

use App\Traits\ResponseAPI;
use App\UseCases\User;
use App\Validators\ServiceValidator;
use Illuminate\Http\Request;
use App\Validators\UserValidator;
use Exception;
use Prettus\Validator\Contracts\ValidatorInterface;
use Prettus\Validator\Exceptions\ValidatorException;

class CustomerController extends Controller
{
    use ResponseAPI;

    private $userUC;
    protected $validator;

    /**
     * UserController constructor.
     *
     * @param User $userUC
     * @param UserValidator $validator
     */
    public function __construct(User $userUC, UserValidator $validator)
    {
        $this->userUC = $userUC;
        $this->validator = $validator;
    }

    public function getProfile(Request $request)
    {
        try {
            $user = Auth()->user();

            $flattened = $request->input('flattened', false);

            // Get customer profile and flatten to array
            $customer = $this->userUC->getCustomer($user->id, $flattened);

            $response = array(
                'user' => $customer
            );

            return $this->success(trans('messages.success'), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function fillProfileData(Request $request)
    {
        try {
            $this->validator->with($request->all())->passesOrFail('customer_fill_profile_data');

            $user = auth()->user();

            $exist = $this->userUC->checkEmailOrMobileNumberWithoutId($request->all(), $user->id);

            if ($exist) {
                throw new Exception(trans('messages.email_or_mobile_number_already_registered'));
            }

            $updated = $this->userUC->customerCompletingData($user->id, $request->all());

            $response = array(
                'user' => $updated
            );

            return $this->success('User registered successfully', $response);
        } catch (ValidatorException $e) {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function fillAddressData(Request $request)
    {
        try {
            $this->validator->with($request->all())->passesOrFail('customer_fill_address_data');

            $user = auth()->user();

            $updated = $this->userUC->customerCompletingData($user->id, $request->all());

            $response = array(
                'user' => $updated
            );

            return $this->success('User registered successfully', $response);
        } catch (ValidatorException $e) {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }
}
