<?php

namespace App\Http\Controllers\Dossiers;

use App\Enums\ReviewDecision;
use App\Http\Controllers\Controller;
use App\Models\Dossier;
use App\Signing\Circuit;
use App\States\Dossier\PendingValidation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReviewController extends Controller
{
    /** Validator inbox. */
    public function index(Request $request): Response
    {
        $dossiers = Dossier::query()
            ->whereState('state', PendingValidation::class)
            ->where('validator_id', $request->user()->id)
            ->with('templateVersion.template', 'requester')
            ->oldest('submitted_at')
            ->get()
            ->map(fn (Dossier $dossier) => [
                'id' => $dossier->id,
                'reference' => $dossier->reference,
                'template' => $dossier->templateVersion->template->name,
                'requester' => $dossier->requester->name,
                'submitted_at' => $dossier->submitted_at?->toIso8601String(),
            ]);

        return Inertia::render('reviews/index', ['dossiers' => $dossiers]);
    }

    public function store(Request $request, Dossier $dossier): RedirectResponse
    {
        Gate::authorize('review', $dossier);

        $validated = $request->validate([
            'decision' => ['required', Rule::enum(ReviewDecision::class)],
            'comment' => ['nullable', 'string', 'max:2000', Rule::requiredIf($request->input('decision') === ReviewDecision::Rejected->value)],
            'designations' => ['array'],
            'designations.*' => ['nullable', 'integer', 'exists:contacts,id'],
        ], [
            'comment.required' => 'Indiquez le motif du refus pour le demandeur.',
        ]);

        $decision = ReviewDecision::from($validated['decision']);
        Circuit::review($dossier, $request->user(), $decision, $validated['comment'] ?? null, array_filter($validated['designations'] ?? []));

        return to_route('dossiers.show', $dossier)->with('success', $decision === ReviewDecision::Approved
            ? 'Formulaire validé : le contenu est figé et le premier signataire a été invité.'
            : 'Formulaire refusé : le demandeur a été informé.');
    }
}
