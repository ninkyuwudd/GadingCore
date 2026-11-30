<?php

namespace App\Providers;

// use Illuminate\Support\Facades\Gate;

use App\Constants\Role;
use App\Auth\UuidUserProvider;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Auth;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        //
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        Auth::provider('uuid-eloquent', function ($app, array $config) {
            return new UuidUserProvider($app['hash'], $config['model']);
        });

        Gate::before(function ($user, $ability) {
            return $user->type === Role::TYPE_SUPER_ADMIN ? true : null;
        });
    }
}
