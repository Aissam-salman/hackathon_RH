<?php

namespace App\Http\Controllers\Dossiers;

use App\Audit\AuditLog;
use App\Http\Controllers\Controller;
use App\Models\Dossier;
use App\Models\Step;
use App\Signing\Circuit;
use App\States\Dossier\Draft;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DossierActionController extends Controller
{
    public function reopen(Request $request, Dossier $dossier): RedirectResponse
    {
        Gate::authorize('reopen', $dossier);

        $dossier->state->transitionTo(Draft::class);
        AuditLog::record('dossier.reopened', $dossier, $request->user());

        return to_route('dossiers.edit', $dossier)->with('success', 'Vous pouvez corriger le formulaire puis le soumettre à nouveau.');
    }

    public function cancel(Request $request, Dossier $dossier): RedirectResponse
    {
        Gate::authorize('manage', $dossier);

        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:2000']])['reason'] ?? null;
        Circuit::cancel($dossier, $request->user(), $reason);

        return back()->with('success', 'Dossier annulé : les liens de signature actifs sont révoqués.');
    }

    public function resend(Request $request, Step $step): RedirectResponse
    {
        Gate::authorize('manage', $step->dossier);

        Circuit::resend($step, $request->user());

        return back()->with('success', "Un nouveau lien a été envoyé à {$step->signer_email}.");
    }
}
