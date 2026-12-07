<?php

namespace App\Http\Controllers\Dossiers;

use App\Forms\FormSchema;
use App\Http\Controllers\Controller;
use App\Models\Dossier;
use App\Models\FormTemplate;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Published templates a user can start a dossier from. */
class FormCatalogController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $canActForOthers = $request->user()->can('actForOthers', Dossier::class);

        $templates = FormTemplate::query()
            ->whereHas('publishedVersion')
            ->with('publishedVersion')
            ->orderBy('name')
            ->get()
            ->map(fn (FormTemplate $template) => [
                'id' => $template->id,
                'name' => $template->name,
                'description' => $template->description,
                'version' => $template->publishedVersion->number,
                'field_count' => count(FormSchema::fields($template->publishedVersion->schema)),
                'step_count' => count($template->publishedVersion->workflow['steps'] ?? []),
            ]);

        return Inertia::render('forms/index', [
            'templates' => $templates,
            'can_act_for_others' => $canActForOthers,
            // Employees HR can fill a form for, or send a form to.
            'employees' => $canActForOthers
                ? User::role('requester')->orderBy('name')->get(['id', 'name', 'email'])
                : [],
        ]);
    }
}
