<?php

namespace App\Http\Middleware;

use App\Traits\ResponseAPI;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Redirect;

class EnsureEmailsVerifiedCustom
{
    use ResponseAPI;
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (($request->user() instanceof MustVerifyEmail)) {

            if (!$request->user()->hasVerifiedEmail()) {
                return $next($request);
            }
            return $request->expectsJson()
                ? $this->error(trans('messages.email_already_verified'), 400)
                : redirect()->route('messages', [ 'type' => 'error', 'status' => 'email_already_verified' ]);

        }

        return $next($request);

    }
}
