<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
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
        // Ids in URLs must have the right shape: anything else is a 404, never a database error.
        Route::patterns([
            'document' => '[0-9]+', 'template' => '[0-9]+', 'version' => '[0-9]+', 'step' => '[0-9]+',
            'contact' => '[0-9]+', 'attachment' => '[0-9]+', 'page' => '[0-9]+',
            'dossier' => '[0-9A-Za-z]{26}',
        ]);

        Gate::define('manage-templates', fn (User $user) => $user->hasAnyRole(['admin', 'rh']));

        // Every import or re-analysis is a paid LLM call: cap it per user (config: services.openrouter.per_hour).
        RateLimiter::for('llm', fn (Request $request) => Limit::perHour((int) config('services.openrouter.per_hour', 30))
            ->by($request->user()?->id ?: $request->ip())
            ->response(fn () => back()->withErrors([
                'document' => "Trop d'imports en peu de temps : réessayez dans une heure.",
                'import' => "Trop d'imports en peu de temps : réessayez dans une heure.",
            ])));
    }
}
