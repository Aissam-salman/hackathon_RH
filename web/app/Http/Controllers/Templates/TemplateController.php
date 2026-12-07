<?php

namespace App\Http\Controllers\Templates;

use App\Enums\TemplateVersionStatus;
use App\Forms\FormSchema;
use App\Http\Controllers\Controller;
use App\Jobs\AnalyzeSourceDocument;
use App\Models\FormTemplate;
use App\Models\SourceDocument;
use App\Models\TemplateVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Template library and Word import (CDC 4.1). */
class TemplateController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manage-templates');

        $templates = FormTemplate::with('versions')->latest('updated_at')->get()->map(fn (FormTemplate $template) => [
            'id' => $template->id,
            'name' => $template->name,
            'description' => $template->description,
            'versions' => $template->versions->map(fn (TemplateVersion $v) => [
                'id' => $v->id,
                'number' => $v->number,
                'status' => $v->status->value,
                'published_at' => $v->published_at?->toIso8601String(),
                'blockers' => $v->status === TemplateVersionStatus::Draft ? count($v->publicationBlockers()) : 0,
            ])->sortByDesc('number')->values(),
        ]);

        $imports = SourceDocument::latest()->limit(10)->get()->map(fn (SourceDocument $d) => [
            'id' => $d->id,
            'name' => $d->original_name,
            'status' => $d->status,
            'error' => $d->error,
            'created_at' => $d->created_at->toIso8601String(),
        ]);

        return Inertia::render('templates/index', ['templates' => $templates, 'imports' => $imports]);
    }

    public function import(Request $request): RedirectResponse
    {
        Gate::authorize('manage-templates');

        $request->validate([
            'document' => ['required', 'file', 'max:10240', 'mimes:docx', 'mimetypes:application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/zip,application/octet-stream'],
        ], [
            'document.mimes' => 'Seuls les fichiers Word .docx sont pris en charge pour le moment.',
            'document.mimetypes' => 'Seuls les fichiers Word .docx sont pris en charge pour le moment.',
        ]);

        $file = $request->file('document');
        $document = SourceDocument::create([
            'original_name' => $file->getClientOriginalName(),
            'disk' => 'local',
            'path' => $file->store('source-documents', 'local'),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'uploaded_by' => $request->user()->id,
            'status' => 'pending',
        ]);

        AnalyzeSourceDocument::dispatch($document->id);

        return to_route('imports.show', $document);
    }

    public function showImport(SourceDocument $document): Response
    {
        Gate::authorize('manage-templates');

        $document->load('versions.template');

        return Inertia::render('templates/import', [
            'document' => [
                'id' => $document->id,
                'name' => $document->original_name,
                'status' => $document->status,
                'error' => $document->error,
                'model' => $document->model,
                'analyzed_at' => $document->analyzed_at?->toIso8601String(),
            ],
            'proposals' => $document->versions->map(fn (TemplateVersion $v) => [
                'version_id' => $v->id,
                'name' => $v->template->name,
                'field_count' => count(FormSchema::fields($v->schema)),
                'step_count' => count($v->workflow['steps'] ?? []),
                'blockers' => count($v->publicationBlockers()),
                'notes' => $v->analysis['notes'] ?? [],
                'status' => $v->status->value,
            ]),
        ]);
    }

    public function reanalyze(SourceDocument $document): RedirectResponse
    {
        Gate::authorize('manage-templates');

        abort_if($document->status === 'analyzing', 409);
        AnalyzeSourceDocument::dispatch($document->id);

        return to_route('imports.show', $document);
    }
}
