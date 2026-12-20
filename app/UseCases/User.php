<?php

namespace App\UseCases;

use App\Mail\RegistrationVerifyMail;
use App\Mail\ResetPasswordMail;
use Illuminate\Support\Facades\Log;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\Hash;
use Illuminate\Auth\Events\Registered;
use App\Mail\UserCreatedMail;
use Illuminate\Support\Facades\Mail;
use Tzsk\Otp\Facades\Otp;
use App\UseCases\Whatsapp as WhatsappService;

class User
{
    public UserRepository $userRepo;
    public WhatsappService $whatsappService;

    public function __construct(UserRepository $userRepo, WhatsappService $whatsappService)
    {
        $this->userRepo = $userRepo;
        $this->whatsappService = $whatsappService;
    }

    public function getDetail(string $user_id)
    {
        $user = $this->userRepo->with(['profile', 'customer', 'branches'])->find($user_id);
        foreach ($user->roles as &$role) {
            $role->access_menus = json_decode($role->access_menus ?? '');
        }
        return $user;
    }

    public function getPaginated(array $request)
    {
        return $this->userRepo->getPaginated($request);
    }

    public function create(array $data, $admin)
    {
        // Generate six digit random alphabetical password
        $data['password'] = substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 6);

        $user = $this->userRepo->createFromAdmin($data);

        // TODO: Send email to user to inform generated password
        if (!empty($user)) {
            $mail = array(
                'user_name' => $user->name,
                'company_name' => config('app.name'),
                'created_by_name' => $admin->name,
                'user_email' => $user->email,
                'user_password' => $data['password'],
            );

            $responseMail = Mail::to($user->email)->send(new UserCreatedMail($mail));
        }

        return $user;
    }

    public function update(string $user_id, array $data)
    {
        return $this->userRepo->updateFromAdmin($user_id, $data);
    }

    public function customerRegister(array $data)
    {
        // $otp_type = $data['otp_type'] !== null ? ($data['otp_type'] === 'EMAIL' ? 'EMAIL' : 'WHATSAPP') : 'EMAIL';

        $user = $this->userRepo->createCustomer($data)?->fresh();
        if (!empty($user)) {
            // $user_otp = Otp::digits(4)->expiry(30)->generate($user->id.config('jwt.secret'));

            // $mail = array(
            //     'user_name' => $user->name,
            //     'company_name' => config('app.name'),
            //     'user_email' => $user->email,
            //     'user_otp' => $user_otp,
            // );

            // if ($otp_type === 'EMAIL') {
            //     $responseMail = Mail::to($user->email)->send(new RegistrationVerifyMail($mail));
            // } else {
            //     $this->whatsappService->send($user['mobile_number'], view('whatsapp.registration-verify', ['data' => $mail])->render());
            // }

        }
        $credentials = array(
            'email' => $data['email'],
            'password' => $data['password']
        );
        // Registration happens in the mobile app: long-lived session.
        auth()->setTTL((int) config('jwt.mobile_ttl'));
        $token = auth()->attempt($credentials);
        $response = array(
            'token' => $token,
            'token_type' => 'bearer',
            'otp_verified' => $user->is_otp_verified,
            'user_type' => $user->type,
            'user' => $user,
        );

        return $response;
    }

    public function login(array $data)
    {
        $user = $this->userRepo->findByField('email', $data['email'])->first();
        if ($user && Hash::check($data['password'], $user->password)) {
            return $user;
        }
        return false;
    }

    /* public function resetPassword(array $data)
    {
        $user = $this->userRepo->findByField('email', $data['email'])->first();
        if ($user) {
            $user->password = Hash::make($data['password']);
            $user->save();
            return $user;
        }
        return false;
    } */

    public function getCustomer(string $user_id, $flatten = false)
    {
        $user = $this->userRepo->getCustomerProfile($user_id);
        if ($flatten) {
            $basic = $user->toArray();
            $profile = $user->profile;
            $customer = $user->customer;
            $user = collect($basic)->merge($profile ? $profile->toArray() : []);
            $user = $user->merge($customer ? $customer->toArray() : []);
        } else {
            $user->profile;
            $user->customer;
        }
        return $user;
    }

    public function customerFillData(string $user_id, array $data)
    {
        return $this->userRepo->updateCustomerData($user_id, $data);
    }

    public function adminUpdateProfile(string $user_id, array $data)
    {
        return $this->userRepo->adminUpdateProfile($user_id, $data);
    }

    public function customerCompletingData(string $user_id, array $data)
    {
        return $this->userRepo->customerCompletingData($user_id, $data);
    }

    public function setAsVerified(string $user_id)
    {
        return $this->userRepo->setAsVerified($user_id);
    }

    public function simpleSearch(string $keyword, string $type, array $branches)
    {
        return $this->userRepo->simpleSearch($keyword, $type, $branches);
    }

    public function checkEmailOrMobileNumber($data)
    {
        $item = $this->userRepo->where('email', $data['email'])->orWhere('mobile_number', $data['mobile_number'])->first();

        return $item !== null;
    }

    public function checkEmailOrMobileNumberWithoutId($data, $id)
    {
        $item = $this->userRepo
                    ->where(function ($query) use ($data) {
                        $query->where('email', $data['email'])
                        ->orWhere('mobile_number', $data['mobile_number']);
                    })
                    ->where('id', '!=', $id)
                    ->first();

        return $item !== null;
    }

    public function checkEmailWithoutId($data, $id)
    {
        $item = $this->userRepo->where('email', $data['email'])
                            ->where('id', '!=', $id)
                            ->first();

        return $item !== null;
    }

    public function requestOtp($data)
    {
        $user = $this->userRepo->findOne($data['user_id']);

        if ($user !== null) {
            $user_otp = Otp::digits(4)->expiry(30)->generate($user->id.config('jwt.secret'));

            $dataOtp = array(
                'user_name' => $user->name,
                'company_name' => config('app.name'),
                'user_email' => $user->email,
                'user_otp' => $user_otp,
            );

            switch ($data['otp_type']) {
                case 'EMAIL':
                    $mailable = ($data['purpose'] ?? null) === 'RESET_PASSWORD'
                        ? new ResetPasswordMail($dataOtp)
                        : new RegistrationVerifyMail($dataOtp);
                    try {
                        Mail::to($user->email)->send($mailable);
                    } catch (\Throwable $e) {
                        Log::error('OTP email failed: '.$e->getMessage(), ['user_id' => $user->id]);
                        throw new \Exception(trans('messages.otp_send_failed'), 503);
                    }
                    break;
                case 'WHATSAPP':
                        $this->whatsappService->send($user['mobile_number'], view('whatsapp.registration-verify', ['data' => $dataOtp])->render());
                    break;
            }
        }

        return [];
    }
}
