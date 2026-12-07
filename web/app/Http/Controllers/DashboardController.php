<?php

namespace App\Http\Controllers;

use App\Enums\StepStatus;
use App\Enums\TemplateVersionStatus;
use App\Models\AuditEvent;
use App\Models\Dossier;
use App\Models\SourceDocument;
use App\Models\Step;
use App\Models\TemplateVersion;
use App\Models\User;
use App\States\Dossier\Completed;
use App\States\Dossier\Draft;
use App\States\Dossier\PendingSignature;
use App\States\Dossier\PendingValidation;
use App\States\Dossier\ValidationRejected;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Home page: what needs my attention, where my dossiers stand, what happened recently. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $isHr = $user->hasAnyRole(['admin', 'rh']);

        if ($isHr) {
            SourceDocument::failStale();
        }

        $kpis = [
            'drafts' => $this->scope($user)->whereState('state', [Draft::class, ValidationRejected::class])->count(),
            'pending_validation' => $this->scope($user)->whereState('state', PendingValidation::class)->count(),
            'pending_signature' => $this->scope($user)->whereState('state', PendingSignature::class)->count(),
            'completed' => $this->scope($user)->whereState('state', Completed::class)->where('completed_at', '>=', now()->subDays(30))->count(),
        ];

        return Inertia::render('dashboard', [
            'is_hr' => $isHr,
            // The page refreshes itself while something is moving (analysis running).
            'live' => $isHr && SourceDocument::whereIn('status', ['pending', 'analyzing'])->exists(),
            'kpis' => $kpis,
            'todo' => $this->todo($user, $isHr),
            'in_signature' => $this->inSignature($user),
            'activity' => $this->activity($user),
        ]);
    }

    /** Dossiers the user may see (CDC 8: per role and per dossier). */
    private function scope(User $user): Builder
    {
        return Dossier::query()->unless($user->hasAnyRole(['admin', 'rh']), fn (Builder $q) => $q->where(fn (Builder $q) => $q
            ->where('requester_id', $user->id)
            ->orWhere('employee_id', $user->id)
            ->orWhere('validator_id', $user->id)));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function todo(User $user, bool $isHr): array
    {
        $items = [];

        foreach (Dossier::whereState('state', PendingValidation::class)->where('validator_id', $user->id)->with('templateVersion.template', 'requester')->oldest('submitted_at')->limit(5)->get() as $d) {
            $items[] = ['kind' => 'validate', 'title' => "Valider « {$d->templateVersion->template->name} »", 'detail' => "{$d->reference} · soumis par {$d->requester->name}", 'href' => route('dossiers.show', $d), 'at' => $d->submitted_at?->toIso8601String()];
        }

        foreach (Dossier::whereState('state', ValidationRejected::class)->where('requester_id', $user->id)->with('templateVersion.template')->limit(5)->get() as $d) {
            $items[] = ['kind' => 'correct', 'title' => "Corriger « {$d->templateVersion->template->name} »", 'detail' => "{$d->reference} · refusé à la validation", 'href' => route('dossiers.show', $d), 'at' => $d->updated_at->toIso8601String()];
        }

        foreach (Dossier::whereState('state', Draft::class)->where('requester_id', $user->id)->with('templateVersion.template', 'distributor')->latest('updated_at')->limit(5)->get() as $d) {
            $items[] = [
                'kind' => 'fill',
                'title' => "Compléter « {$d->templateVersion->template->name} »",
                'detail' => $d->distributor ? "{$d->reference} · envoyé par {$d->distributor->name}" : "{$d->reference} · brouillon",
                'href' => route('dossiers.edit', $d),
                'at' => $d->updated_at->toIso8601String(),
            ];
        }

        if ($isHr) {
            foreach (Step::where('status', StepStatus::Invited)->whereNotNull('last_send_error')->with('dossier')->limit(5)->get() as $step) {
                $items[] = ['kind' => 'error', 'title' => "Échec d'envoi du lien à {$step->signer_name}", 'detail' => "{$step->dossier->reference} · {$step->role_label}", 'href' => route('dossiers.show', $step->dossier_id), 'at' => $step->updated_at->toIso8601String()];
            }

            foreach (TemplateVersion::where('status', TemplateVersionStatus::Draft)->with('template')->latest()->limit(5)->get() as $v) {
                $blockers = count($v->publicationBlockers());
                $items[] = ['kind' => 'template', 'title' => "Vérifier le modèle « {$v->template->name} »", 'detail' => $blockers ? "{$blockers} point(s) à décider avant publication" : 'prêt à publier', 'href' => route('versions.edit', $v), 'at' => $v->updated_at->toIso8601String()];
            }

            foreach (SourceDocument::whereIn('status', ['pending', 'analyzing', 'failed'])->latest()->limit(3)->get() as $doc) {
                $items[] = [
                    'kind' => $doc->status === 'failed' ? 'error' : 'import',
                    'title' => $doc->status === 'failed' ? "Import échoué : {$doc->original_name}" : "Analyse en cours : {$doc->original_name}",
                    'detail' => $doc->status === 'failed' ? (string) $doc->error : (string) ($doc->stage ?? "En file d'attente"),
                    'progress' => $doc->status === 'failed' ? null : $doc->progress,
                    'href' => route('imports.show', $doc),
                    'at' => $doc->updated_at->toIso8601String(),
                ];
            }
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function inSignature(User $user): array
    {
        return $this->scope($user)
            ->whereState('state', PendingSignature::class)
            ->with(['templateVersion.template', 'steps'])
            ->latest('updated_at')
            ->limit(6)
            ->get()
            ->map(function (Dossier $d) {
                $active = $d->steps->firstWhere('status', StepStatus::Invited);

                return [
                    'id' => $d->id,
                    'reference' => $d->reference,
                    'template' => $d->templateVersion->template->name,
                    'signed' => $d->steps->where('status', StepStatus::Signed)->count(),
                    'total' => $d->steps->count(),
                    'waiting_for' => $active ? "{$active->signer_name} ({$active->role_label})" : null,
                    'since' => $active?->invited_at?->toIso8601String(),
                    'send_error' => (bool) $active?->last_send_error,
                ];
            })->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activity(User $user): array
    {
        return AuditEvent::query()
            ->whereIn('dossier_id', $this->scope($user)->select('id'))
            ->with('dossier:id,reference')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (AuditEvent $e) => [
                'id' => $e->id,
                'event' => $e->event,
                'actor' => $e->actor_label,
                'occurred_at' => $e->occurred_at,
                'payload' => $e->payload,
                'dossier' => ['id' => $e->dossier_id, 'reference' => $e->dossier?->reference],
            ])->all();
    }
}
