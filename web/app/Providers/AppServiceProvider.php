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
        // Template administration (import, review, publish): HR and admins (CDC 2).
        Gate::define('manage-templates', fn (User $user) => $user->hasAnyRole(['admin', 'rh']));
    }
}
