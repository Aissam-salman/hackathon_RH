<?php

namespace App\Http\Controllers\Dossiers;

use App\Audit\AuditLog;
use App\Http\Controllers\Controller;
use App\Models\Dossier;
use App\Models\FormTemplate;
use App\Models\User;
use App\Notifications\FormToFill;
use App\Support\SafeNotify;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** HR sends a published template to employees: each one gets their own draft to fill in. */
class DistributionController extends Controller
{
    public function store(Request $request, FormTemplate $template): RedirectResponse
    {
        Gate::authorize('actForOthers', Dossier::class);

        $version = $template->publishedVersion;
        abort_unless($version, 404);

        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            // "employee": each recipient fills in their own form; "filler": a person fills it in (e.g. a manager).
            'as' => ['nullable', 'in:employee,filler'],
        ], ['user_ids.required' => 'Choisissez au moins une personne.']);
        $ids = $validated['user_ids'];
        $asEmployee = ($validated['as'] ?? 'employee') === 'employee';

        $hr = $request->user();
        $recipients = User::whereIn('id', $ids)->get();

        DB::transaction(function () use ($recipients, $version, $hr, $asEmployee) {
            foreach ($recipients as $employee) {
                $dossier = Dossier::create([
                    'template_version_id' => $version->id,
                    'requester_id' => $employee->id,
                    'employee_id' => $asEmployee ? $employee->id : null,
                    'distributed_by' => $hr->id,
                ]);

                AuditLog::record('dossier.distributed', $dossier, $hr, ['employee' => $employee->email]);
                DB::afterCommit(fn () => SafeNotify::send($employee, new FormToFill($dossier, $hr)));
            }
        });

        return to_route('dossiers.index')->with('success', $recipients->count() === 1
            ? "Formulaire envoyé à {$recipients->first()->name} : il ou elle a reçu un e-mail pour le remplir."
            : "Formulaire envoyé à {$recipients->count()} personnes : chacune a reçu un e-mail pour le remplir.");
    }
}
