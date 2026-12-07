<?php

namespace App\Http\Controllers\Dossiers;

use App\Forms\FormSchema;
use App\Http\Controllers\Controller;
use App\Models\FormTemplate;
use Inertia\Inertia;
use Inertia\Response;

/** Published templates a user can start a dossier from. */
class FormCatalogController extends Controller
{
    public function __invoke(): Response
    {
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

        return Inertia::render('forms/index', ['templates' => $templates]);
    }
}
