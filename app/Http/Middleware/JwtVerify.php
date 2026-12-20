<?php
namespace App\Http\Middleware;

use App\Traits\ResponseAPI;
use Closure;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\Exceptions\TokenInvalidException;
use Tymon\JWTAuth\Facades\JWTAuth;

class JwtVerify
{
    use ResponseAPI;

    /**
     * Reject requests without a valid token with HTTP 401, so the web and the
     * mobile app recognise an expired or invalid session and return to login.
     * (Previously these answered HTTP 200 with a status text.)
     */
    public function handle(Request $request, Closure $next)
    {
        try {
            $user = JWTAuth::parseToken()->authenticate();
        } catch (TokenExpiredException $e) {
            return $this->error('Sesi telah berakhir. Silakan masuk kembali.', 'token_expired', 401);
        } catch (TokenInvalidException $e) {
            return $this->error('Sesi tidak valid. Silakan masuk kembali.', 'token_invalid', 401);
        } catch (\Exception $e) {
            return $this->error('Silakan masuk terlebih dahulu.', 'token_not_found', 401);
        }

        if (!$user) {
            return $this->error('Akun tidak ditemukan. Silakan masuk kembali.', 'user_not_found', 401);
        }

        // A deactivated (or deleted) account is signed out everywhere at once,
        // even with a long-lived app token.
        if (!$user->is_active) {
            return $this->error('Akun Anda dinonaktifkan. Hubungi admin.', 'user_inactive', 401);
        }

        return $next($request);
    }
}
