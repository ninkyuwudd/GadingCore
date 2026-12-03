<?php

namespace App\Http\Controllers;

use App\Traits\ResponseAPI;
use App\UseCases\User as UserService;
use App\UseCases\Auth as AuthService;
use App\Validators\ServiceValidator;
use Illuminate\Http\Request;
use App\Validators\UserValidator;
use Exception;
use Prettus\Validator\Contracts\ValidatorInterface;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\URL;

class AuthController extends Controller
{
    use ResponseAPI;

    private $userUC;
    private $authUC;
    protected $validator;

    /**
     * UserController constructor.
     *
     * @param User $userUC
     * @param UserValidator $validator
     */
    public function __construct(UserService $userUC, AuthService $authUC, UserValidator $validator)
    {
        $this->authUC = $authUC;
        $this->userUC = $userUC;
        $this->validator = $validator;
    }

    public function login(Request $request)
    {
        try {
            // Validate request
            $this->validator->with($request->all())->passesOrFail('login');
            $response = $this->authUC->login($request->all());

            if (!$response) {
                return $this->error(trans('messages.invalid_email_or_password'), [], 400);
            }

            return $this->success(trans('messages.user_logged_in'), $response);

        } catch (\Prettus\Validator\Exceptions\ValidatorException $e) {
            $errors = $e->getMessageBag();
            return $this->error(trans('messages.validation_error'), $errors, 400);

        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function updateDeviceToken(Request $request)
    {
        $data = $request->validate([
            'device_token' => 'required|string|max:4096',
            'platform' => 'nullable|string|in:MOBILE,WEB,mobile,web',
        ]);
        $column = strtoupper($data['platform'] ?? 'MOBILE') === 'WEB' ? 'web_device_token' : 'device_token';
        $request->user('api')->update([$column => $data['device_token']]);
        return $this->success(trans('messages.success'), []);
    }

    public function register(Request $request)
    {
        try {
            $error = $this->validator->with($request->all())->passesOrFail('customer_registration');

            $exist = $this->userUC->checkEmailOrMobileNumber($request->all());

            if ($exist) {
                throw new Exception(trans('messages.email_or_mobile_number_already_registered'));
            }

            $response = $this->userUC->customerRegister($request->all());

            return $this->success(trans("messages.user_registered"), $response);

        } catch (\Prettus\Validator\Exceptions\ValidatorException $e) {
            $errors = $e->getMessageBag();

            if ($errors->has('email')) {
                return $this->error(trans('messages.email_already_registered'), $e->getMessageBag(), 400);
            }

            if ($errors->has('mobile_number')) {
                return $this->error(trans('messages.mobile_number_already_registered'), $e->getMessageBag(), 400);
            }

            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);

        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function resendVerifyEmail(Request $request)
    {
        try {
            $user = auth()->user();

            if ($user->is_otp_verified) {
                return $this->error(trans("message.user_already_verified"), [], 400);
            }

            $user = $this->authUC->resendVerifyEmail($user->email);

            if (empty($user)) {
                return $this->error(trans('messages.invalid_user'), [], 400);
            }

            $response = compact('user');

            return $this->success(trans("messages.email_verification_sent"), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function verifyRegistration(Request $request)
    {
        try {
            $user = auth()->user();
            $token = $request->input('otp_token');

            if ($user->is_otp_verified) {
                return $this->error(trans("message.user_already_verified"), [], 400);
            }
            if (empty($token)) {
                return $this->error(trans("message.otp_token_required"), [], 400);
            }
            $response = $this->authUC->verifyRegistration($user, $token);

            return $this->success(trans("messages.user_data_verified"), $response);

        } catch (\Exception $e) {
            $code = $e->getCode() ?? 500;
            $message = $code == 500 ? trans('messages.internal_error') : $e->getMessage();
            return $this->error($message, $e->getMessage(), $code);
        }
    }

    public function requestResetPassword(Request $request)
    {
        try {
            $this->validator->with($request->all())->passesOrFail('request_reset_password');

            $response = $this->authUC->requestResetPassword($request->all());
            $this->userUC->requestOtp([
                'user_id' => $response->id,
                'otp_type' => $request->otp_type,
                'purpose' => 'RESET_PASSWORD',
            ]);

            return $this->success(trans('messages.password_reset_request'), $response);
        } catch (\Prettus\Validator\Exceptions\ValidatorException $e) {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        } catch (\Exception $e) {
            $code = $e->getCode() ?? 500;
            $message = $code == 500 ? trans('messages.internal_error') : $e->getMessage();
            return $this->error($message, $e->getMessage(), $code);
        }
    }

    public function resetPassword(Request $request)
    {
        try {
            $this->validator->with($request->all())->passesOrFail('reset_password');

            $user = $this->authUC->resetPassword($request->all());

            $response = compact('user');

            if ($request->expectsJson()) {
                return $this->success(trans('messages.password_reset'), []);
            }

            return $this->success(trans('messages.password_reset'), $response);
        } catch (\Prettus\Validator\Exceptions\ValidatorException $e) {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);

        } catch (\Exception $e) {
            $code = $e->getCode() ?? 500;
            $message = $code == 500 ? trans('messages.internal_error') : $e->getMessage();
            return $this->error($message, $e->getMessage(), $code);
        }
    }

    public function changePassword(Request $request)
    {
        try {
            $this->validator->with($request->all())->passesOrFail('change_password');

            $user_id = auth()->user()->id;
            $user = $this->authUC->changePassword($user_id, $request->all());

            if (!$user) {
                return $this->error(trans('messages.invalid_old_password'), [], 400);
            }

            $response = compact('user');

            return $this->success(trans('messages.password_changed'), $response);

        } catch (\Prettus\Validator\Exceptions\ValidatorException $e) {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);

        } catch (\Exception $e) {
            $code = $e->getCode() ?? 500;
            $message = $code == 500 ? trans('messages.internal_error') : $e->getMessage();
            return $this->error($message, $e->getMessage(), $code);
        }
    }

    public function verificationNotice() {
        return view('auth.verify-email');
    }

    public function verifyEmail(Request $request) {
        try {
            $user = $this->userUC->find($request->route('id'));

            if ($user->hasVerifiedEmail()) {
                return redirect()->route('messages', [ 'type' => 'success', 'status' => 'email_already_verified' ]);
            }

            $url = $request->url();

            if (!URL::hasValidSignature($request)) {
                throw new AuthorizationException;
            }

            if (!hash_equals((string) $request->route('hash'), sha1($user->getEmailForVerification()))) {
                throw new AuthorizationException;
            }

            $user = $this->userUC->setAsVerified($user->id);

            $response = compact('user');

            if ($request->expectsJson()) {
                return $this->success(trans('messages.email_verified'), $response);
            }

            return redirect()->route('messages', [ 'type' => 'success', 'status' => 'email_verified' ]);
        } catch (\Exception $e) {
            return redirect()->route('messages', [ 'type' => 'error', 'status' => 'email_failed_to_verify' ]);
        }
    }

    public function resendEmailVerification(Request $request) {
        try {
            $request->user()->sendEmailVerificationNotification();

            if ($request->expectsJson()) {
                return $this->success(trans('messages.email_verification_sent'), []);
            }
            return redirect()->route('messages', [ 'type' => 'success', 'status' => 'email_verification_sent' ]);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function requestOtp(Request $request)
    {
        try {
            $this->validator->with($request->all())->passesOrFail('request_otp');

            $data = $request->all();

            $user = auth()->user();

            $data['user_id'] = $user->id;

            $response = $this->userUC->requestOtp($data);

            return $this->success(trans("messages.success"), []);

        } catch (\Prettus\Validator\Exceptions\ValidatorException $e) {
            $errors = $e->getMessageBag();
            return $this->error(trans('messages.validation_error'), $errors, 400);

        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }
}
