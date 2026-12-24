<?php

namespace App\Providers;

use App\Models\User;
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
        Gate::define('access-dashboard', function (User $user): bool {
            return $user->hasRole('owner')
                || $user->hasRole('admin')
                || $user->hasRole('cashier');
        });

        Gate::define('manage-users', function (User $user): bool {
            return $user->hasRole('owner');
        });

        Gate::define('manage-business-settings', function (User $user): bool {
            return $user->hasRole('owner');
        });

        Gate::define('manage-catalog', function (User $user): bool {
            return $user->hasRole('owner')
                || $user->hasRole('admin');
        });

        Gate::define('manage-customers', function (User $user): bool {
            return $user->hasRole('owner')
                || $user->hasRole('admin');
        });

        Gate::define('manage-payment-methods', function (User $user): bool {
            return (
                $user->hasRole('owner')
                || $user->hasRole('admin')
            ) && $user->store()
                ->where('is_active', true)
                ->exists();
        });

        Gate::define('manage-procurement', function (User $user): bool {
            return (
                $user->hasRole('owner')
                || $user->hasRole('admin')
            ) && $user->store()
                ->where('is_active', true)
                ->exists();
        });

        Gate::define('manage-inventory', function (User $user): bool {
            return (
                $user->hasRole('owner')
                || $user->hasRole('admin')
            ) && $user->store()
                ->where('is_active', true)
                ->exists();
        });

        Gate::define('view-inventory', function (User $user): bool {
            return (
                $user->hasRole('owner')
                || $user->hasRole('admin')
                || $user->hasRole('cashier')
            ) && $user->store()
                ->where('is_active', true)
                ->exists();
        });

        Gate::define('access-pos', function (User $user): bool {
            return (
                $user->hasRole('owner')
                || $user->hasRole('admin')
                || $user->hasRole('cashier')
            ) && $user->store()
                ->where('is_active', true)
                ->exists();
        });

        Gate::define('process-sales-return', function (User $user): bool {
            return (
                $user->hasRole('owner')
                || $user->hasRole('admin')
            ) && $user->store()
                ->where('is_active', true)
                ->exists();
        });

        Gate::define('view-cashier-shifts', function (User $user): bool {
            return $user->hasRole('owner')
                && $user->store()
                    ->where('is_active', true)
                    ->exists();
        });

        Gate::define('view-reports', function (User $user): bool {
            return (
                $user->hasRole('owner')
                || $user->hasRole('admin')
            ) && $user->store()
                ->where('is_active', true)
                ->exists();
        });

        Gate::define('manage-expenses', function (User $user): bool {
            return (
                $user->hasRole('owner')
                || $user->hasRole('admin')
            ) && $user->store()
                ->where('is_active', true)
                ->exists();
        });
    }
}
