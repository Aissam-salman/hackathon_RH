<?php

namespace App\Http\Controllers\Dossiers;

use App\Forms\FormSchema;
use App\Http\Controllers\Controller;
use App\Models\FormTemplate;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Forms an employee can fill in on their own and send to HR ("self-service" templates).
 * HR then validates and the template's signing circuit runs as usual.
 */
class FormCatalogController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $templates = FormTemplate::query()
            ->where('self_service', true)
            ->whereHas('publishedVersion')
            ->with('publishedVersion')
            ->orderBy('name')
            ->get()
            ->map(fn (FormTemplate $template) => [
                'id' => $template->id,
                'name' => $template->name,
                'description' => $template->description,
                'field_count' => count(FormSchema::requesterFields($template->publishedVersion->schema)),
            ])
            ->values();

        return Inertia::render('forms/index', ['templates' => $templates]);
    }
}
