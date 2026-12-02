<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('super-administrator', fn (User $user): bool => $user->hasRole('super-administrator'));

        Gate::before(function ($user, string $ability): ?bool {
            if ($user instanceof User && $user->hasRole('super-administrator')) {
                return true;
            }

            if ($user instanceof User && str_ends_with($ability, '.view')) {
                $module = substr($ability, 0, -5);

                return $user->hasPermissionTo($ability)
                    || $user->hasPermissionTo("{$module}.edit")
                    || $user->hasPermissionTo("{$module}.delete");
            }

            if ($user instanceof User && str_contains($ability, '.')) {
                return $user->hasPermissionTo($ability);
            }

            return null;
        });

        ResetPassword::createUrlUsing(function (object $notifiable, string $token) {
            return config('app.frontend_url')."/password-reset/$token?email={$notifiable->getEmailForPasswordReset()}";
        });
    }
}
