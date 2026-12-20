<?php

namespace App\Http\Controllers;

use App\Entities\CustomerActivation;
use App\Entities\User;
use App\Traits\ResponseAPI;
use App\UseCases\Whatsapp as WhatsappService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tzsk\Otp\Facades\Otp;

/**
 * Activating a customer account that an admin pre-registered (QR Aktivasi).
 *
 *   GET  /api/v1/auth/activation/{code}          what the admin filled in
 *   POST /api/v1/auth/activation/{code}/otp      phone, e-mail, password -> OTP on WhatsApp
 *   POST /api/v1/auth/activation/{code}/verify   OTP -> account active, logged in
 */
class ActivationController extends Controller
{
    use ResponseAPI;

    public function __construct(private WhatsappService $whatsapp)
    {
    }

    public function show(string $code)
    {
        $activation = $this->findUsable($code);
        if (!$activation instanceof CustomerActivation) return $activation;

        $user = $activation->user()->with(['profile', 'customer', 'branches:branches.id,branches.name', 'machines.masterMachine:id,code,name'])->first();
        return $this->success(trans('messages.success'), [
            'activation' => [
                'code' => $activation->code,
                'expires_at' => $activation->expires_at->toIso8601String(),
                'name' => $user->profile?->full_name ?: $user->name,
                'company_name' => $user->customer?->company_name,
                'address' => trim(implode(', ', array_filter([
                    $user->profile?->address_detail, $user->profile?->address_district, $user->profile?->address_city,
                ])), ', '),
                'branch' => $user->branches->first()?->name,
                'machines' => $user->machines->map(fn ($m) => [
                    'name' => $m->masterMachine?->name,
                    'code' => $m->masterMachine?->code,
                    'serial_number' => $m->serial_number,
                ])->values(),
            ],
        ]);
    }

    public function requestOtp(Request $request, string $code)
    {
        $activation = $this->findUsable($code);
        if (!$activation instanceof CustomerActivation) return $activation;

        try {
            $data = $request->validate([
                'mobile_number' => ['required', 'string', 'regex:/^(\+62|62|0)8[1-9][0-9]{5,12}$/'],
                'email' => 'nullable|email|max:255',
                'password' => 'required|string|min:8',
            ]);
        } catch (ValidationException $e) {
            return $this->error(trans('messages.validation_error'), $e->errors(), 400);
        }

        $mobile = self::normalizePhone($data['mobile_number']);
        if (self::phoneTaken($mobile, $activation->user_id)) {
            return $this->error('Nomor WhatsApp ini sudah dipakai akun lain.', ['mobile_number' => ['taken']], 400);
        }
        $email = !empty($data['email']) ? strtolower(trim($data['email'])) : null;
        if ($email && User::query()->where('email', $email)->where('id', '!=', $activation->user_id)->exists()) {
            return $this->error('Email ini sudah dipakai akun lain.', ['email' => ['taken']], 400);
        }

        // Kept until the OTP is entered (30 minutes, like the OTP itself).
        Cache::put($this->pendingKey($activation), [
            'mobile_number' => $mobile,
            'email' => $email,
            'password' => Hash::make($data['password']),
        ], now()->addMinutes(30));

        $otp = Otp::digits(4)->expiry(30)->generate($this->otpKey($activation));
        try {
            $this->whatsapp->send($mobile, view('whatsapp.activation-otp', [
                'name' => $activation->user->name,
                'otp' => $otp,
                'company' => config('app.name'),
            ])->render());
        } catch (\Throwable $e) {
            return $this->error('Kode OTP gagal dikirim ke WhatsApp. Periksa nomornya lalu coba lagi.', [], 503);
        }

        return $this->success('Kode OTP sudah dikirim ke WhatsApp.', ['mobile_number' => $mobile]);
    }

    public function verify(Request $request, string $code)
    {
        $activation = $this->findUsable($code);
        if (!$activation instanceof CustomerActivation) return $activation;

        $otp = (string) $request->input('otp', '');
        $pending = Cache::get($this->pendingKey($activation));
        if (!$pending) {
            return $this->error('Sesi aktivasi habis. Isi ulang nomor WhatsApp untuk meminta kode baru.', [], 400);
        }
        if ($otp === '' || !Otp::digits(4)->expiry(30)->check($otp, $this->otpKey($activation))) {
            return $this->error(trans('messages.invalid_otp'), [], 400);
        }
        // Someone may have taken the number in the meantime.
        if (self::phoneTaken($pending['mobile_number'], $activation->user_id)) {
            return $this->error('Nomor WhatsApp ini sudah dipakai akun lain.', [], 400);
        }

        $user = DB::transaction(function () use ($activation, $pending, $request) {
            $user = User::query()->lockForUpdate()->findOrFail($activation->user_id);
            $user->forceFill([
                'mobile_number' => $pending['mobile_number'],
                'email' => $pending['email'] ?? $user->email,
                'password' => $pending['password'],
                'is_activated' => true,
                'is_otp_verified' => true,
                'is_default_password' => false,
                'device_token' => $request->input('device_token') ?: $user->device_token,
            ])->save();
            $activation->forceFill(['used_at' => now()])->save();
            return $user;
        });
        Cache::forget($this->pendingKey($activation));

        auth()->setTTL((int) config('jwt.mobile_ttl')); // app session, no auto logout
        $token = auth()->login($user);
        $role = $user->roles->first();
        if ($role) {
            $role->access_menus = json_decode($role->access_menus ?? '');
            $user->role = $role;
            unset($user->roles);
        }
        return $this->success('Akun berhasil diaktifkan.', [
            'token' => $token,
            'token_type' => 'bearer',
            'otp_verified' => true,
            'user_type' => $user->type,
            'user' => $user,
        ]);
    }

    /** The activation, or an error response to return as is. */
    private function findUsable(string $code)
    {
        $code = preg_replace('/^GMACT:/i', '', trim($code)); // QR value or typed code
        $activation = CustomerActivation::query()->with('user')->where('code', strtoupper($code))->first();
        if (!$activation) {
            return $this->error('Kode aktivasi tidak ditemukan.', [], 404);
        }
        if ($activation->used_at) {
            return $this->error('Kode aktivasi sudah dipakai. Silakan login dengan nomor/email dan password Anda.', [], 410);
        }
        if ($activation->expires_at->isPast()) {
            return $this->error('Kode aktivasi sudah kedaluwarsa. Minta kode baru ke admin.', [], 410);
        }
        return $activation;
    }

    private function pendingKey(CustomerActivation $activation): string
    {
        return 'activation_pending_' . $activation->id;
    }

    private function otpKey(CustomerActivation $activation): string
    {
        return 'activation' . $activation->id . config('jwt.secret');
    }

    /** 62812…, +62812… and 0812… become 0812…. */
    public static function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[\s()\-]/', '', $phone);
        if (str_starts_with($phone, '+62')) return '0' . substr($phone, 3);
        if (str_starts_with($phone, '62')) return '0' . substr($phone, 2);
        return $phone;
    }

    public static function phoneTaken(string $normalized, string $exceptUserId): bool
    {
        $rest = substr($normalized, 1);
        return User::query()->where('id', '!=', $exceptUserId)
            ->whereIn('mobile_number', [$normalized, '62' . $rest, '+62' . $rest])->exists();
    }
}
