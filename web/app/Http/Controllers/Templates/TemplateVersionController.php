<?php

namespace App\Http\Controllers\Templates;

use App\Audit\AuditLog;
use App\Enums\TemplateVersionStatus;
use App\Forms\FormSchema;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\TemplateVersion;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Review, correct and publish a template version (CDC 4.3, 4.4). */
class TemplateVersionController extends Controller
{
    public function edit(TemplateVersion $version): Response|RedirectResponse
    {
        Gate::authorize('manage-templates');

        $version->load('template', 'sourceDocument');

        return Inertia::render('templates/edit', [
            'template' => ['id' => $version->template->id, 'name' => $version->template->name],
            'version' => [
                'id' => $version->id,
                'number' => $version->number,
                'status' => $version->status->value,
                'schema' => $version->schema,
                'workflow' => $version->workflow,
                'validator_id' => $version->validator_id,
                'notes' => $version->analysis['notes'] ?? [],
                'model' => $version->analysis['model'] ?? null,
                'published_at' => $version->published_at?->toIso8601String(),
            ],
            'blockers' => $version->publicationBlockers(),
            'source' => $version->sourceDocument ? [
                'name' => $version->sourceDocument->original_name,
                'text' => $version->sourceDocument->extracted_html,
                'pages' => collect(range(1, max(1, $version->sourceDocument->page_count)))
                    ->take($version->sourceDocument->page_count)
                    ->map(fn (int $n) => route('versions.page', [$version, $n]))
                    ->values(),
            ] : null,
            'contacts' => Contact::orderBy('name')->get(['id', 'name', 'email', 'job_title']),
            'validators' => User::role(['admin', 'rh', 'validator'])->orderBy('name')->get(['id', 'name', 'email']),
            // Anyone with an account can be the person who fills in the form.
            'people' => User::orderBy('name')->get(['id', 'name', 'email']),
            'has_draft' => $version->template->versions()->where('status', TemplateVersionStatus::Draft)->value('id'),
        ]);
    }

    /** Screenshot of a page of the Word document behind this version. */
    public function page(TemplateVersion $version, int $page): StreamedResponse
    {
        Gate::authorize('manage-templates');

        $document = $version->sourceDocument;
        abort_unless($document && $page >= 1 && $page <= $document->page_count, 404);

        return Storage::disk($document->disk)->response($document->pagePath($page), headers: ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=3600']);
    }

    public function update(Request $request, TemplateVersion $version): RedirectResponse
    {
        Gate::authorize('manage-templates');

        if ($version->status !== TemplateVersionStatus::Draft) {
            throw ValidationException::withMessages(['version' => 'Une version publiée ne peut pas être modifiée : créez une nouvelle version.']);
        }

        $validated = $request->validate([
            'schema' => ['required', 'array'],
            'schema.title' => ['required', 'string', 'max:255'],
            'schema.sections' => ['array'],
            'workflow' => ['required', 'array'],
            'workflow.steps' => ['array'],
            // Who fills in the form: chosen at launch, the employee concerned, or always the same person.
            'workflow.filler.mode' => ['nullable', Rule::in(['at_launch', 'employee', 'person'])],
            'workflow.filler.user_id' => ['nullable', 'integer', Rule::exists('users', 'id'), 'required_if:workflow.filler.mode,person'],
            'validator_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ], [
            'workflow.filler.user_id.required_if' => 'Choisissez la personne qui remplit ce formulaire.',
        ]);

        $schema = ['version' => 1, ...$validated['schema'], 'sections' => array_values($validated['schema']['sections'] ?? [])];
        $filler = $validated['workflow']['filler'] ?? ['mode' => 'at_launch'];
        $workflow = [
            'filler' => ['mode' => $filler['mode'] ?? 'at_launch', 'user_id' => ($filler['mode'] ?? null) === 'person' ? (int) $filler['user_id'] : null],
            'steps' => array_values($validated['workflow']['steps'] ?? []),
        ];

        $version->update(['schema' => $schema, 'workflow' => $workflow, 'validator_id' => $validated['validator_id'] ?? null]);
        $version->template->update(['name' => $schema['title']]);

        $structural = FormSchema::structuralErrors($schema);

        return back()->with('success', $structural ? 'Brouillon enregistré, mais la structure contient des erreurs.' : 'Brouillon enregistré.');
    }

    public function publish(Request $request, TemplateVersion $version): RedirectResponse
    {
        Gate::authorize('manage-templates');

        try {
            $version->publish($request->user());
        } catch (LogicException) {
            throw ValidationException::withMessages(['publish' => 'Publication impossible : des éléments restent à confirmer.']);
        }

        AuditLog::record('template.published', null, $request->user(), ['template_version_id' => $version->id, 'number' => $version->number]);

        // Reviewing a batch: go straight to the next draft waiting for review.
        $next = TemplateVersion::where('status', TemplateVersionStatus::Draft)->whereKeyNot($version->id)->oldest('id')->with('template')->first();
        if ($next) {
            return to_route('versions.edit', $next)->with('success', "« {$version->template->name} » est publié. Modèle suivant à vérifier : « {$next->template->name} ».");
        }

        return to_route('templates.index')->with('success', "« {$version->template->name} » version {$version->number} est publiée.");
    }

    /** Opens a new draft from a published version; existing dossiers keep their version. */
    public function duplicate(Request $request, TemplateVersion $version): RedirectResponse
    {
        Gate::authorize('manage-templates');

        $existing = $version->template->versions()->where('status', TemplateVersionStatus::Draft)->first();
        $draft = $existing ?? $version->duplicateAsDraft($request->user());

        return to_route('versions.edit', $draft);
    }
}
