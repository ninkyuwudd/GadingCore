<?php

namespace App\Http\Middleware;

use App\Constants\Role;
use App\Traits\ResponseAPI;
use Closure;
use Illuminate\Http\Request;

/**
 * Customers must finish OTP verification before using the app. Without this,
 * the token returned by login/register already worked, so a customer could
 * close the app on the OTP screen, reopen it and use every feature.
 *
 * Returns 401 so existing app versions log the user out and send them to the
 * login screen, which routes unverified customers to the OTP flow.
 * Staff accounts (admin, head technician, technician) are not affected.
 */
class EnsureOtpVerified
{
    use ResponseAPI;

    public function handle(Request $request, Closure $next)
    {
        $user = auth()->user();
        if ($user && $user->type === Role::TYPE_CUSTOMER && !$user->is_otp_verified) {
            return $this->error(
                'Akun belum diverifikasi. Silakan masuk kembali dan masukkan kode OTP.',
                'otp_not_verified',
                401
            );
        }

        return $next($request);
    }
}
