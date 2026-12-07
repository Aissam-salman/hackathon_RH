<?php

namespace App\Http\Controllers\Templates;

use App\Audit\AuditLog;
use App\Enums\TemplateVersionStatus;
use App\Forms\FormSchema;
use App\Http\Controllers\Controller;
use App\Jobs\AnalyzeSourceDocument;
use App\Models\FormTemplate;
use App\Models\SourceDocument;
use App\Models\TemplateVersion;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Template library and Word import (CDC 4.1). */
class TemplateController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manage-templates');

        SourceDocument::failStale();

        $templates = FormTemplate::with('versions')->withCount('dossiers')->latest('updated_at')->get()->map(fn (FormTemplate $template) => [
            'id' => $template->id,
            'name' => $template->name,
            'description' => $template->description,
            'dossier_count' => $template->dossiers_count,
            'listed' => $template->versions->contains('status', TemplateVersionStatus::Published),
            'restorable' => ! $template->versions->contains('status', TemplateVersionStatus::Published)
                && $template->versions->contains('status', TemplateVersionStatus::Archived),
            // One-line status for the template list, and what can be done with it.
            'published_version_id' => $template->versions->firstWhere('status', TemplateVersionStatus::Published)?->id,
            'draft_version_id' => $template->versions->firstWhere('status', TemplateVersionStatus::Draft)?->id,
            'has_employee_step' => collect($template->versions->firstWhere('status', TemplateVersionStatus::Published)?->workflow['steps'] ?? [])
                ->contains('signer_source', 'employee'),
            'filler' => self::filler($template->versions->firstWhere('status', TemplateVersionStatus::Published)?->workflow ?? []),
            'self_service' => $template->self_service,
            'shelved' => $template->shelved_at !== null,
            'versions' => $template->versions->map(fn (TemplateVersion $v) => [
                'id' => $v->id,
                'number' => $v->number,
                'status' => $v->status->value,
                'published_at' => $v->published_at?->toIso8601String(),
                'blockers' => $v->status === TemplateVersionStatus::Draft ? count($v->publicationBlockers()) : 0,
            ])->sortByDesc('number')->values(),
        ]);

        // Only analyses still running or failed: finished ones appear as templates.
        $imports = SourceDocument::whereIn('status', ['pending', 'analyzing', 'failed'])->latest()->limit(5)->get()->map(fn (SourceDocument $d) => [
            'id' => $d->id,
            'name' => $d->original_name,
            'status' => $d->status,
            'error' => $d->error,
            'progress' => $d->progress,
            'stage' => $d->stage,
            'created_at' => $d->created_at->toIso8601String(),
        ]);

        return Inertia::render('templates/index', [
            'templates' => $templates,
            'imports' => $imports,
            // People a process can be sent to (anyone with an account, except oneself).
            'people' => User::whereKeyNot(request()->user()->id)->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    /**
     * One or several Word files: each is queued for analysis (two run in parallel).
     * HR can leave and come back to review the drafts.
     */
    public function import(Request $request): RedirectResponse
    {
        Gate::authorize('manage-templates');

        $docx = ['file', 'max:10240', 'mimes:docx', 'mimetypes:application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/zip,application/octet-stream'];
        $request->validate([
            'documents' => ['required_without:document', 'array', 'max:10'],
            'documents.*' => $docx,
            'document' => ['required_without:documents', ...$docx],
            // "Changer de document" on an import page: the new file replaces that import.
            'replaces' => ['nullable', 'integer', 'exists:source_documents,id'],
        ], [
            'documents.*.mimes' => 'Seuls les fichiers Word .docx sont pris en charge : « :input » n\'en est pas un.',
            'documents.*.mimetypes' => 'Seuls les fichiers Word .docx sont pris en charge.',
            'documents.*.max' => 'Un fichier dépasse 10 Mo.',
            'documents.max' => 'Importez au plus 10 fichiers à la fois.',
            'document.mimes' => 'Seuls les fichiers Word .docx sont pris en charge pour le moment.',
            'document.mimetypes' => 'Seuls les fichiers Word .docx sont pris en charge pour le moment.',
        ]);

        $files = $request->file('documents') ?? [$request->file('document')];
        $documents = [];

        foreach ($files as $file) {
            $documents[] = $document = SourceDocument::create([
                'original_name' => $file->getClientOriginalName(),
                'disk' => 'local',
                'path' => $file->store('source-documents', 'local'),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'sha256' => hash_file('sha256', $file->getRealPath()),
                'uploaded_by' => $request->user()->id,
                'status' => 'pending',
                'stage' => 'En file d\'attente',
            ]);
            AnalyzeSourceDocument::dispatch($document->id);
        }

        if ($replaced = SourceDocument::find($request->integer('replaces'))) {
            if ($this->cancellable($replaced) === null) {
                $this->discard($replaced, $request->user());
            }
        }

        // One file: follow its analysis. Several: the template list shows every analysis in progress.
        return count($documents) === 1
            ? to_route('imports.show', $documents[0])
            : to_route('templates.index')->with('success', count($documents).' documents en cours d\'analyse. Vous pouvez quitter cette page : les brouillons vous attendront ici.');
    }

    public function showImport(SourceDocument $document): Response
    {
        Gate::authorize('manage-templates');

        SourceDocument::failStale();
        $document->refresh();

        $document->load('versions.template');

        return Inertia::render('templates/import', [
            'document' => [
                'id' => $document->id,
                'name' => $document->original_name,
                'status' => $document->status,
                'error' => $document->error,
                'model' => $document->model,
                'analyzed_at' => $document->analyzed_at?->toIso8601String(),
                'progress' => $document->progress,
                'stage' => $document->stage,
                'fields_detected' => $document->fields_detected,
                'estimated_seconds' => $document->estimated_seconds,
                'started_at' => $document->started_at?->toIso8601String(),
                'server_now' => now()->toIso8601String(),
                'size' => $document->size,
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

    /**
     * Who fills in forms launched from this template, with the person's name when fixed.
     *
     * @param  array<string, mixed>  $workflow
     * @return array{mode: string, user: array{id: int, name: string}|null}
     */
    private static function filler(array $workflow): array
    {
        $mode = $workflow['filler']['mode'] ?? 'at_launch';
        $user = $mode === 'person' ? User::find($workflow['filler']['user_id'] ?? null) : null;

        return ['mode' => $user || $mode !== 'person' ? $mode : 'at_launch', 'user' => $user ? ['id' => $user->id, 'name' => $user->name] : null];
    }

    /** Permanent deletion, only for a template that no dossier uses: signed history is never lost (CDC 4.3). */
    public function destroy(Request $request, FormTemplate $template): RedirectResponse
    {
        Gate::authorize('manage-templates');

        if ($template->dossiers()->exists()) {
            throw ValidationException::withMessages(['template' => 'Ce modèle a déjà servi à des dossiers : retirez-le du catalogue au lieu de le supprimer.']);
        }

        AuditLog::record('template.deleted', null, $request->user(), ['template_id' => $template->id, 'name' => $template->name]);
        $template->delete();

        return to_route('templates.index')->with('success', "Le modèle « {$template->name} » a été supprimé.");
    }

    /** Opens or closes the template to employees ("Formulaires" page). Takes effect immediately, no new version. */
    public function selfService(Request $request, FormTemplate $template): RedirectResponse
    {
        Gate::authorize('manage-templates');

        $open = $request->validate(['open' => ['required', 'boolean']])['open'];
        $template->update(['self_service' => $open]);
        AuditLog::record($open ? 'template.opened_to_employees' : 'template.closed_to_employees', null, $request->user(), ['template_id' => $template->id]);

        return back()->with('success', $open
            ? "« {$template->name} » est maintenant proposé aux salariés."
            : "« {$template->name} » n'est plus proposé aux salariés.");
    }

    /** No new dossiers from this template; existing dossiers and their history are untouched. */
    public function archive(Request $request, FormTemplate $template): RedirectResponse
    {
        Gate::authorize('manage-templates');

        $template->versions()->where('status', TemplateVersionStatus::Published)->update(['status' => TemplateVersionStatus::Archived]);
        AuditLog::record('template.archived', null, $request->user(), ['template_id' => $template->id]);

        return back()->with('success', "« {$template->name} » n'est plus proposé pour de nouveaux dossiers.");
    }

    /** Moves a retired template to "Archivés" (or back): only tidies the list, nothing is deleted. */
    public function shelve(Request $request, FormTemplate $template): RedirectResponse
    {
        Gate::authorize('manage-templates');

        $shelve = $request->validate(['shelved' => ['required', 'boolean']])['shelved'];
        if ($shelve && $template->versions()->where('status', TemplateVersionStatus::Published)->exists()) {
            throw ValidationException::withMessages(['template' => 'Retirez d\'abord ce modèle avant de l\'archiver.']);
        }
        $template->forceFill(['shelved_at' => $shelve ? now() : null])->save();
        AuditLog::record($shelve ? 'template.shelved' : 'template.unshelved', null, $request->user(), ['template_id' => $template->id]);

        return back()->with('success', $shelve ? "« {$template->name} » a été archivé." : "« {$template->name} » est de retour dans la liste.");
    }

    /** Puts the last published version back in the catalog. */
    public function restore(Request $request, FormTemplate $template): RedirectResponse
    {
        Gate::authorize('manage-templates');

        abort_if($template->versions()->where('status', TemplateVersionStatus::Published)->exists(), 409);
        $last = $template->versions()->where('status', TemplateVersionStatus::Archived)->whereNotNull('published_at')->reorder('number', 'desc')->firstOrFail();
        $last->update(['status' => TemplateVersionStatus::Published]);
        $template->forceFill(['shelved_at' => null])->save();
        AuditLog::record('template.restored', null, $request->user(), ['template_id' => $template->id, 'number' => $last->number]);

        return back()->with('success', "« {$template->name} » est de nouveau proposé.");
    }

    /**
     * Wrong file (not a form, wrong version…): drops the import and the drafts it produced.
     * Published or used templates are never touched.
     */
    public function cancelImport(Request $request, SourceDocument $document): RedirectResponse
    {
        Gate::authorize('manage-templates');

        if ($reason = $this->cancellable($document)) {
            throw ValidationException::withMessages(['import' => $reason]);
        }

        $this->discard($document, $request->user());

        return to_route('templates.index')->with('success', "L'import de « {$document->original_name} » a été annulé.");
    }

    /** Why this import cannot be dropped, or null when it can. */
    private function cancellable(SourceDocument $document): ?string
    {
        if ($document->status === 'analyzing') {
            return "L'analyse est en cours : vous pourrez annuler dès qu'elle sera terminée.";
        }
        $kept = $document->versions()->where(fn ($q) => $q->where('status', '!=', TemplateVersionStatus::Draft)->orWhereHas('dossiers'))->exists();

        return $kept ? 'Un formulaire issu de ce document est déjà publié : retirez-le depuis la page Modèles.' : null;
    }

    private function discard(SourceDocument $document, User $user): void
    {
        DB::transaction(function () use ($document, $user) {
            foreach ($document->versions()->with('template')->get() as $version) {
                $template = $version->template;
                $version->delete();
                // A template created by this import has nothing else: remove it too.
                if ($template->versions()->doesntExist()) {
                    $template->delete();
                }
            }
            AuditLog::record('import.cancelled', null, $user, ['source_document_id' => $document->id, 'name' => $document->original_name]);
            $document->delete();
        });

        $files = [$document->path, ...array_map(fn (int $page) => $document->pagePath($page), range(1, max(1, (int) $document->page_count)))];
        Storage::disk($document->disk)->delete($files);
    }

    public function reanalyze(SourceDocument $document): RedirectResponse
    {
        Gate::authorize('manage-templates');

        abort_if($document->status === 'analyzing', 409);
        $document->forceFill(['status' => 'pending', 'progress' => 0, 'stage' => 'En file d\'attente', 'error' => null, 'started_at' => null])->save();
        AnalyzeSourceDocument::dispatch($document->id);

        return to_route('imports.show', $document);
    }
}
