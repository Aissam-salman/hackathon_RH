<?php

namespace App\Http\Middleware;

use App\Enums\TemplateVersionStatus;
use App\Models\Dossier;
use App\Models\FormTemplate;
use App\Models\SourceDocument;
use App\Models\TemplateVersion;
use App\States\Dossier\Draft;
use App\States\Dossier\PendingValidation;
use App\States\Dossier\ValidationRejected;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'can_register' => (bool) config('app.registration'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
                'roles' => $request->user()?->getRoleNames() ?? [],
            ],
            // First visit: start the guided tour automatically.
            'onboarding' => $request->user() !== null && $request->user()->onboarded_at === null,
            'flash' => ['success' => $request->session()->get('success')],
            // Lazily evaluated: menu visibility and counters for the sidebar.
            'nav' => fn () => $request->user() ? [
                'reviews' => $request->user()->hasAnyRole(['validator', 'rh', 'admin']),
                'templates' => $request->user()->hasAnyRole(['rh', 'admin']),
                // Self-service forms exist: show "Formulaires" to employees.
                'catalog' => FormTemplate::where('self_service', true)->whereHas('publishedVersion')->exists(),
                'counts' => [
                    'reviews' => Dossier::whereState('state', PendingValidation::class)->where('validator_id', $request->user()->id)->count(),
                    'drafts' => Dossier::whereState('state', [Draft::class, ValidationRejected::class])->where('requester_id', $request->user()->id)->count(),
                    'templates' => $request->user()->hasAnyRole(['rh', 'admin'])
                        ? TemplateVersion::where('status', TemplateVersionStatus::Draft)->count() + SourceDocument::whereIn('status', ['pending', 'analyzing'])->count()
                        : 0,
                ],
            ] : null,
        ]);
    }
}
