<?php

namespace App\Http\Controllers\Dossiers;

use App\Audit\AuditLog;
use App\Forms\FormSchema;
use App\Forms\RulesBuilder;
use App\Http\Controllers\Controller;
use App\Models\Dossier;
use App\Models\DossierAttachment;
use App\Models\FormTemplate;
use App\States\Dossier\PendingValidation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class DossierController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $dossiers = Dossier::query()
            ->with('templateVersion.template', 'requester')
            ->unless($user->hasAnyRole(['admin', 'rh']), fn ($query) => $query
                ->where(fn ($q) => $q->where('requester_id', $user->id)->orWhere('validator_id', $user->id)))
            ->latest('updated_at')
            ->get()
            ->map(fn (Dossier $dossier) => [
                'id' => $dossier->id,
                'reference' => $dossier->reference,
                'template' => $dossier->templateVersion->template->name,
                'version' => $dossier->templateVersion->number,
                'requester' => $dossier->requester->name,
                'state' => ['name' => $dossier->state->getValue(), 'label' => $dossier->state->label()],
                'editable' => $user->can('update', $dossier),
                'updated_at' => $dossier->updated_at->toIso8601String(),
            ]);

        return Inertia::render('dossiers/index', ['dossiers' => $dossiers]);
    }

    public function store(Request $request, FormTemplate $template): RedirectResponse
    {
        $version = $template->publishedVersion;
        abort_unless($version, 404);

        $dossier = Dossier::create([
            'template_version_id' => $version->id,
            'requester_id' => $request->user()->id,
            'data' => collect(FormSchema::fields($version->schema))
                ->filter(fn (array $field) => array_key_exists('default', $field))
                ->mapWithKeys(fn (array $field) => [$field['id'] => $field['default']])
                ->all(),
        ]);

        AuditLog::record('dossier.created', $dossier, $request->user(), ['template_version_id' => $version->id]);

        return to_route('dossiers.edit', $dossier);
    }

    public function show(Request $request, Dossier $dossier): Response
    {
        Gate::authorize('view', $dossier);

        return Inertia::render('dossiers/show', [
            ...$this->payload($dossier),
            'editable' => $request->user()->can('update', $dossier),
        ]);
    }

    public function edit(Dossier $dossier): Response|RedirectResponse
    {
        if (Gate::denies('update', $dossier)) {
            Gate::authorize('view', $dossier);

            return to_route('dossiers.show', $dossier);
        }

        return Inertia::render('dossiers/edit', $this->payload($dossier));
    }

    /** Save as draft: no completeness check, unknown keys are dropped. */
    public function update(Request $request, Dossier $dossier): RedirectResponse
    {
        Gate::authorize('update', $dossier);

        $dossier->update(['data' => $this->knownFields($dossier, $request->input('data', []))]);

        return back()->with('success', 'Brouillon enregistré.');
    }

    public function submit(Request $request, Dossier $dossier): RedirectResponse
    {
        Gate::authorize('update', $dossier);

        $schema = $dossier->templateVersion->schema;
        $data = $this->knownFields($dossier, $request->input('data', []));

        // Persist what was typed even if validation fails, so nothing is lost.
        $dossier->update(['data' => $data]);

        $validated = Validator::make($data, RulesBuilder::rules($schema, $data), [], RulesBuilder::attributes($schema))
            ->validate();

        DB::transaction(function () use ($dossier, $validated, $request) {
            $dossier->forceFill([
                'data' => $validated,
                'submitted_at' => now(),
                'validator_id' => $dossier->templateVersion->validator_id,
            ])->save();

            $dossier->state->transitionTo(PendingValidation::class);

            AuditLog::record('dossier.submitted', $dossier, $request->user());
        });

        return to_route('dossiers.show', $dossier)->with('success', 'Formulaire soumis : il attend maintenant sa validation.');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Dossier $dossier): array
    {
        $dossier->load('templateVersion.template', 'requester', 'attachments');

        return [
            'dossier' => [
                'id' => $dossier->id,
                'reference' => $dossier->reference,
                'template' => $dossier->templateVersion->template->name,
                'version' => $dossier->templateVersion->number,
                'requester' => $dossier->requester->name,
                'state' => ['name' => $dossier->state->getValue(), 'label' => $dossier->state->label()],
                'submitted_at' => $dossier->submitted_at?->toIso8601String(),
                'data' => (object) ($dossier->data ?? []),
            ],
            'schema' => $dossier->templateVersion->schema,
            'workflow' => $dossier->templateVersion->workflow,
            'attachments' => $dossier->attachments->map(fn (DossierAttachment $attachment) => [
                'id' => $attachment->id,
                'field_id' => $attachment->field_id,
                'name' => $attachment->original_name,
                'size' => $attachment->size,
                'url' => route('attachments.show', $attachment),
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function knownFields(Dossier $dossier, array $input): array
    {
        $ids = array_column(FormSchema::fields($dossier->templateVersion->schema), 'id');

        return array_intersect_key($input, array_flip($ids));
    }
}
