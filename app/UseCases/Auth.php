<?php

namespace App\UseCases;

use App\Entities\User;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use Tzsk\Otp\Facades\Otp;
use Illuminate\Support\Facades\Mail;
use App\Mail\RegistrationVerifyMail;
use Illuminate\Support\Facades\Hash;

class Auth
{
    public RoleRepository $roleRepo;
    public UserRepository $userRepo;

    public function __construct(UserRepository $userRepo, RoleRepository $roleRepo)
    {
        $this->userRepo = $userRepo;
        $this->roleRepo = $roleRepo;
    }

    public function login($request)
    {

        // Log in with e-mail, or with the WhatsApp number (customers activated
        // on site may have no e-mail). 0812…, 62812… and +62812… are the same.
        $username = trim((string) $request['username']);
        $token = null;
        // Mobile app: stay logged in (no automatic logout). Web: normal lifetime.
        if (strtoupper((string) ($request['platform'] ?? 'MOBILE')) !== 'WEB') {
            auth()->setTTL((int) config('jwt.mobile_ttl'));
        }
        if (filter_var($username, FILTER_VALIDATE_EMAIL)) {
            $token = auth()->attempt(['email' => $username, 'password' => $request['password']]);
        } else {
            $phone = preg_replace('/[\s()\-]/', '', $username);
            if (str_starts_with($phone, '+62')) $phone = '0' . substr($phone, 3);
            elseif (str_starts_with($phone, '62')) $phone = '0' . substr($phone, 2);
            if (preg_match('/^08[1-9][0-9]{5,11}$/', $phone)) {
                $rest = substr($phone, 1);
                foreach ([$phone, '62' . $rest, '+62' . $rest] as $variant) {
                    if ($token = auth()->attempt(['mobile_number' => $variant, 'password' => $request['password']])) {
                        break;
                    }
                }
            }
        }

        if (!$token) {
            return null;
        }
        $user = auth()->user();

        if ($user->is_active != true) {
            return null;
        }

        // Extract user first role with permissions
        $role = $user->roles->first();

        if ($role != null) {
            $role->access_menus = json_decode($role->access_menus ?? '');
            // $permissions = $role->permissions->pluck('name')->toArray();
            // $role = $role->only('id', 'name', 'name_alias');
            $user->role = $role;
            unset($user->roles);
            // $user->permissions = $permissions;
        }

        $device_token = $request['device_token'] ?? null;

        if ($device_token !== null && $device_token !== "") {
            $platform = strtoupper((string) ($request['platform'] ?? 'MOBILE')) === 'WEB' ? 'WEB' : 'MOBILE';
            $this->userRepo->updateDeviceToken($user->id, $device_token, $platform);

            if ($platform === 'MOBILE') {
                $user->device_token = $device_token;
            }
        }

        $response = array(
            'token' => $token,
            'token_type' => 'bearer',
            'otp_verified' => $user->is_otp_verified,
            'user_type' => $user->type,
            'user' => $user
        );

        return $response;
    }

    public function requestResetPassword($data)
    {
        $user = null;

        if ($data['otp_type'] === 'WHATSAPP') {
            $user = $this->userRepo->where('mobile_number', $data['account'])->first();
        } else if ($data['otp_type'] === 'EMAIL') {
            $user = $this->userRepo->where('email', $data['account'])->first();
        }

        if ($user === null) {
            throw new \Exception(trans('messages.account_not_registered'), 404);
        }

        // $mail = array(
        //     'user_name' => $user->name,
        //     'company_name' => config('app.name'),
        //     'user_email' => $user_otp,
        //     'user_otp' => Otp::digits(4)->expiry(30)->generate($user->id.config('jwt.secret')),
        // );

        // $responseMail = Mail::to($user->email)->send(new RegistrationVerifyMail($mail));

        return $user;
    }

    public function resetPassword($data)
    {
        $user = null;

        if ($data['otp_type'] === 'WHATSAPP') {
            $user = $this->userRepo->where('mobile_number', $data['account'])->first();
        } else if ($data['otp_type'] === 'EMAIL') {
            $user = $this->userRepo->where('email', $data['account'])->first();
        }

        if ($user === null) {
            throw new \Exception(trans('messages.account_not_registered'), 404);
        }

        $valid = Otp::digits(4)->expiry(30)->check($data['otp'], $user->id.config('jwt.secret'));

        if (!$valid) {
            throw new \Exception(trans('messages.invalid_otp'), 400);
        }

        $user = $this->userRepo->updatePassword($user->id, $data['new_password']);

        return $user;
    }

    public function changePassword(string $user_id, array $request) {
        $user = $this->userRepo->find($user_id);
        if ($user && Hash::check($request['old_password'], $user->password)) {
            $user->password = Hash::make($request['new_password']);
            $user->save();
            return $user;
        }
        return false;
    }

    public function resendVerifyEmail($email)
    {
        $user = $this->userRepo->where('email', $email)->first();
        if (!$user) {
            return null;
        }

        $mail = array(
            'user_name' => $user->name,
            'company_name' => config('app.name'),
            'user_email' => $user->email,
            'user_otp' => Otp::digits(4)->expiry(30)->generate($user->id.config('jwt.secret')),
        );

        $responseMail = Mail::to($user->email)->send(new RegistrationVerifyMail($mail));

        return $user;
    }

    public function verifyRegistration(User $user, string $otp)
    {
        $valid = Otp::digits(4)->expiry(30)->check($otp, $user->id.config('jwt.secret'));

        if (!$valid) {
            throw new \Exception(trans('messages.invalid_otp'), 400);
        }

        $this->userRepo->setAsVerified($user->id);

        return $user->refresh();
    }
}
