<?php

namespace App\Http\Controllers\Dossiers;

use App\Audit\AuditLog;
use App\Enums\ReviewDecision;
use App\Enums\StepStatus;
use App\Forms\FormSchema;
use App\Forms\RulesBuilder;
use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Contact;
use App\Models\Dossier;
use App\Models\DossierAttachment;
use App\Models\FormReview;
use App\Models\FormTemplate;
use App\Models\Step;
use App\Models\User;
use App\Notifications\FormAwaitingValidation;
use App\Pdf\DossierPdf;
use App\Signing\Circuit;
use App\Signing\RoleDirectory;
use App\States\Dossier\Completed;
use App\States\Dossier\Draft;
use App\States\Dossier\PendingValidation;
use App\Support\SafeNotify;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class DossierController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $dossiers = Dossier::query()
            ->with('templateVersion.template', 'requester', 'employee', 'steps')
            ->unless($user->hasAnyRole(['admin', 'rh']), fn ($query) => $query
                ->where(fn ($q) => $q->where('requester_id', $user->id)
                    ->orWhere('employee_id', $user->id)
                    ->orWhere('validator_id', $user->id)))
            ->latest('updated_at')
            ->get()
            ->map(function (Dossier $dossier) use ($user) {
                $active = $dossier->steps->firstWhere('status', StepStatus::Invited);

                return [
                    'id' => $dossier->id,
                    'reference' => $dossier->reference,
                    'template' => $dossier->templateVersion->template->name,
                    'requester' => $dossier->requester->name,
                    'employee' => $dossier->employee?->name,
                    'state' => ['name' => $dossier->state->getValue(), 'label' => $dossier->state->label()],
                    // Where the process stands, in one line: who is expected to act now.
                    'waiting_for' => match (true) {
                        $active !== null => "{$active->signer_name} ({$active->role_label})",
                        $dossier->state instanceof Draft => $dossier->requester->name,
                        default => null,
                    },
                    'signed' => $dossier->steps->where('status', StepStatus::Signed)->count(),
                    'total_steps' => $dossier->steps->count(),
                    'editable' => $user->can('update', $dossier),
                    'reviewable' => $user->can('review', $dossier),
                    'updated_at' => $dossier->updated_at->toIso8601String(),
                ];
            });

        return Inertia::render('dossiers/index', [
            'dossiers' => $dossiers,
            'is_hr' => $user->hasAnyRole(['admin', 'rh']),
        ]);
    }

    /** Fully signed dossiers, ready to export as PDF. */
    public function history(Request $request): Response
    {
        $user = $request->user();

        $dossiers = Dossier::query()
            ->whereState('state', Completed::class)
            ->with('templateVersion.template', 'requester', 'employee', 'steps')
            ->unless($user->hasAnyRole(['admin', 'rh']), fn ($query) => $query
                ->where(fn ($q) => $q->where('requester_id', $user->id)
                    ->orWhere('employee_id', $user->id)
                    ->orWhere('validator_id', $user->id)))
            ->latest('completed_at')
            ->get()
            ->map(fn (Dossier $dossier) => [
                'id' => $dossier->id,
                'reference' => $dossier->reference,
                'template' => $dossier->templateVersion->template->name,
                'requester' => $dossier->requester->name,
                'employee' => $dossier->employee?->name,
                'completed_at' => $dossier->completed_at?->toIso8601String(),
                'signers' => $dossier->steps->pluck('signer_name')->filter()->values(),
            ]);

        return Inertia::render('dossiers/history', ['dossiers' => $dossiers]);
    }

    /** Final PDF, once every signature has been collected (CDC 6.4). */
    public function pdf(Request $request, Dossier $dossier, DossierPdf $pdf): HttpResponse|RedirectResponse
    {
        Gate::authorize('view', $dossier);

        if (! $dossier->state instanceof Completed) {
            return back()->withErrors(['pdf' => 'Le PDF est disponible une fois toutes les signatures recueillies.']);
        }

        try {
            $binary = $pdf->render($dossier);
        } catch (RuntimeException $e) {
            report($e);

            return back()->withErrors(['pdf' => 'Le PDF n\'a pas pu être généré. Réessayez dans un instant.']);
        }

        AuditLog::record('dossier.pdf_exported', $dossier, $request->user());

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$dossier->reference.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function store(Request $request, FormTemplate $template): RedirectResponse
    {
        $version = $template->publishedVersion;
        abort_unless($version, 404);

        $user = $request->user();
        $employeeId = $request->validate(['employee_id' => ['nullable', 'integer', 'exists:users,id']])['employee_id'] ?? null;

        // HR may fill a form on behalf of an employee; anyone else fills their own.
        if ($employeeId && $employeeId !== $user->id) {
            Gate::authorize('actForOthers', Dossier::class);
        }

        // Employees may only start templates HR opened to them ("self-service").
        abort_unless($user->can('actForOthers', Dossier::class) || $template->self_service, 403);

        $dossier = Dossier::create([
            'template_version_id' => $version->id,
            'requester_id' => $user->id,
            'employee_id' => $employeeId ?? ($user->hasAnyRole(['admin', 'rh']) ? null : $user->id),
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

        $user = $request->user();
        $canReview = $user->can('review', $dossier);

        return Inertia::render('dossiers/show', [
            ...$this->payload($dossier),
            'steps' => $dossier->steps()->get()->map(fn (Step $step) => [
                'id' => $step->id,
                'position' => $step->position,
                'kind' => $step->kind->value,
                'role_label' => $step->role_label,
                'signer_name' => $step->signer_name,
                'signer_email' => $step->signer_email,
                'status' => $step->status->value,
                'invited_at' => $step->invited_at?->toIso8601String(),
                'last_sent_at' => $step->last_sent_at?->toIso8601String(),
                'last_send_error' => $step->last_send_error,
                'decided_at' => $step->decided_at?->toIso8601String(),
                'decision_comment' => $step->decision_comment,
                'template_step_id' => $step->template_step_id,
                'decision_data' => $step->decision_data,
            ]),
            'reviews' => $dossier->reviews()->with('reviewer')->get()->map(fn (FormReview $review) => [
                'decision' => $review->decision->value,
                'comment' => $review->comment,
                'reviewer' => $review->reviewer->name,
                'decided_at' => $review->decided_at->toIso8601String(),
            ]),
            'snapshot' => $dossier->latestSnapshot ? [
                'sha256' => $dossier->latestSnapshot->sha256,
                'intact' => $dossier->latestSnapshot->isIntact(),
                'created_at' => $dossier->latestSnapshot->created_at->toIso8601String(),
            ] : null,
            'history' => $dossier->auditEvents()->get()->map(fn (AuditEvent $event) => [
                'id' => $event->id,
                'event' => $event->event,
                'actor' => $event->actor_label,
                'occurred_at' => $event->occurred_at,
                'payload' => $event->payload,
            ]),
            'contacts' => $canReview ? Contact::orderBy('name')->get(['id', 'name', 'email', 'job_title']) : [],
            'suggested_designations' => $canReview ? $this->suggestedDesignations($dossier) : (object) [],
            'can' => [
                'edit' => $user->can('update', $dossier),
                'review' => $canReview,
                'reopen' => $user->can('reopen', $dossier),
                'manage' => $user->can('manage', $dossier),
            ],
        ]);
    }

    public function edit(Dossier $dossier): Response|RedirectResponse
    {
        if (Gate::denies('update', $dossier)) {
            Gate::authorize('view', $dossier);

            return to_route('dossiers.show', $dossier);
        }

        $user = request()->user();
        $selfValidation = $this->validatorFor($dossier)?->id === $user->id;

        return Inertia::render('dossiers/edit', [
            ...$this->payload($dossier),
            'self_validation' => $selfValidation,
            'contacts' => $selfValidation ? Contact::orderBy('name')->get(['id', 'name', 'email', 'job_title']) : [],
            'suggested_designations' => $selfValidation ? $this->suggestedDesignations($dossier) : (object) [],
        ]);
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

        $validator = $this->validatorFor($dossier);

        if (! $validator) {
            throw ValidationException::withMessages(['dossier' => 'Aucun validateur n\'est désigné pour ce formulaire.']);
        }

        // HR filling a form they validate themselves: submit and approve in one action.
        // The approval is still recorded as a review (author, date), as the CDC requires.
        $validateNow = $request->boolean('validate_now') && $validator->id === $request->user()->id;
        $designations = array_filter((array) $request->input('designations', []));

        if ($validateNow) {
            Circuit::resolveSteps($dossier, $designations);
        }

        DB::transaction(function () use ($dossier, $validated, $request, $validator, $validateNow) {
            $dossier->forceFill([
                'data' => $validated,
                'submitted_at' => now(),
                'validator_id' => $validator->id,
            ])->save();

            $dossier->state->transitionTo(PendingValidation::class);

            AuditLog::record('dossier.submitted', $dossier, $request->user(), ['validator_id' => $validator->id]);

            if (! $validateNow) {
                DB::afterCommit(fn () => SafeNotify::send($validator, new FormAwaitingValidation($dossier)));
            }
        });

        if ($validateNow) {
            Circuit::review($dossier->fresh(), $request->user(), ReviewDecision::Approved, null, $designations, requesterSignsNow: true);

            return to_route('dossiers.show', $dossier)->with('success', 'Formulaire soumis, validé et signé de votre part : le signataire suivant a été invité.');
        }

        return to_route('dossiers.show', $dossier)->with('success', 'Formulaire soumis : il attend maintenant sa validation.');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Dossier $dossier): array
    {
        $dossier->load('templateVersion.template', 'requester', 'employee', 'attachments');

        return [
            'dossier' => [
                'id' => $dossier->id,
                'reference' => $dossier->reference,
                'template' => $dossier->templateVersion->template->name,
                'version' => $dossier->templateVersion->number,
                'requester' => $dossier->requester->name,
                'employee' => $dossier->employee ? ['name' => $dossier->employee->name, 'email' => $dossier->employee->email] : null,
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
     * Steps to designate at validation, pre-selected from the role directory.
     *
     * @return array<string, int>|object
     */
    private function suggestedDesignations(Dossier $dossier): array|object
    {
        $directory = new RoleDirectory;
        $suggestions = [];

        foreach ($dossier->templateVersion->workflow['steps'] ?? [] as $step) {
            if (($step['signer_source'] ?? null) === 'designate' && ($contact = $directory->match($step['role_label']))) {
                $suggestions[$step['id']] = $contact->id;
            }
        }

        return $suggestions ?: (object) [];
    }

    /** Who validates: the template's validator (by default the HR who published it), else the first validator. */
    private function validatorFor(Dossier $dossier): ?User
    {
        return $dossier->templateVersion->validator ?? User::role('validator')->orderBy('id')->first();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function knownFields(Dossier $dossier, array $input): array
    {
        // Signer fields (filled at signing time) are never accepted from the requester.
        $ids = array_column(FormSchema::requesterFields($dossier->templateVersion->schema), 'id');

        return array_intersect_key($input, array_flip($ids));
    }
}
