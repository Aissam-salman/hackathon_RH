<?php

namespace App\Signing;

use App\Audit\AuditLog;
use App\Enums\ReviewDecision;
use App\Enums\StepKind;
use App\Enums\StepStatus;
use App\Forms\FormSchema;
use App\Forms\RulesBuilder;
use App\Jobs\SendStepInvitation;
use App\Models\Contact;
use App\Models\Dossier;
use App\Models\FormReview;
use App\Models\SignToken;
use App\Models\Snapshot;
use App\Models\Step;
use App\Models\User;
use App\Notifications\DossierCompleted;
use App\Notifications\FormValidationRejected;
use App\Notifications\SignatureRefused;
use App\States\Dossier\Cancelled;
use App\States\Dossier\Completed;
use App\States\Dossier\PendingSignature;
use App\States\Dossier\PendingValidation;
use App\States\Dossier\SignatureRefused as SignatureRefusedState;
use App\States\Dossier\Validated;
use App\States\Dossier\ValidationRejected;
use App\Support\SafeNotify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Pre-signature validation and the sequential signing circuit (CDC 5.2, 6, 7).
 *
 * Every transition runs in a transaction with row locks; emails are sent only after commit,
 * so a retried or concurrent request can never create a duplicate decision or invitation.
 */
final class Circuit
{
    /**
     * @param  array<string, int>  $designations  workflow step id => contact id, for "designate" steps
     */
    /**
     * @param  bool  $requesterSignsNow  the person approving also filled in the form and has just clicked
     *                                   "Soumettre et lancer les signatures": that explicit click is their
     *                                   signature as requester, so no e-mail is sent to them to sign their own form
     */
    public static function review(Dossier $dossier, User $reviewer, ReviewDecision $decision, ?string $comment, array $designations = [], bool $requesterSignsNow = false): void
    {
        DB::transaction(function () use ($dossier, $reviewer, $decision, $comment, $designations, $requesterSignsNow) {
            $dossier = Dossier::lockForUpdate()->findOrFail($dossier->id);

            if (! $dossier->state instanceof PendingValidation) {
                throw ValidationException::withMessages(['decision' => "Ce dossier n'est plus en attente de validation."]);
            }

            $stepsToCreate = $decision === ReviewDecision::Approved ? self::resolveSteps($dossier, $designations) : [];

            FormReview::create([
                'dossier_id' => $dossier->id,
                'reviewer_id' => $reviewer->id,
                'decision' => $decision,
                'comment' => $comment,
                'decided_at' => now(),
            ]);

            if ($decision === ReviewDecision::Rejected) {
                $dossier->state->transitionTo(ValidationRejected::class);
                AuditLog::record('dossier.validation_rejected', $dossier, $reviewer, ['comment' => $comment]);
                DB::afterCommit(fn () => SafeNotify::send($dossier->requester, new FormValidationRejected($dossier, $comment)));

                return;
            }

            $dossier->state->transitionTo(Validated::class);
            $snapshot = Snapshot::create(['dossier_id' => $dossier->id, 'content' => SnapshotBuilder::content($dossier, $reviewer)]);
            AuditLog::record('dossier.validated', $dossier, $reviewer, ['snapshot_id' => $snapshot->id, 'snapshot_sha256' => $snapshot->sha256]);

            foreach ($stepsToCreate as $position => $step) {
                $dossier->steps()->create([...$step, 'position' => $position + 1, 'snapshot_id' => $snapshot->id]);
            }

            $dossier->state->transitionTo(PendingSignature::class);
            $first = $dossier->steps()->first();

            if ($requesterSignsNow && self::isRequesterStepSignableNow($dossier, $first, $reviewer)) {
                $first->forceFill(['status' => StepStatus::Signed, 'invited_at' => now(), 'decided_at' => now()])->save();
                AuditLog::record('step.signed', $dossier, $reviewer, [
                    'position' => $first->position,
                    'role' => $first->role_label,
                    'signer_name' => $first->signer_name,
                    'snapshot_sha256' => $snapshot->sha256,
                    'via' => 'submission',
                ]);
                self::advanceAfter($dossier, $first);

                return;
            }

            self::activate($first);
        });
    }

    /**
     * The first step is the requester's own signature, the requester is the one approving now,
     * and the step asks no question of its own.
     */
    private static function isRequesterStepSignableNow(Dossier $dossier, Step $step, User $user): bool
    {
        $workflowStep = $dossier->templateVersion->workflow['steps'][0] ?? [];

        return ($workflowStep['signer_source'] ?? null) === 'requester'
            && $dossier->requester_id === $user->id
            && $step->signer_email === $user->email
            && FormSchema::stepFields($dossier->templateVersion->schema, $step->template_step_id) === [];
    }

    /**
     * Records a signer's explicit decision. Returns the step, or null if the link can no longer be used.
     */
    /**
     * @param  array<string, mixed>  $answers  the signer's answers to the fields of their step (e.g. "Prévu au budget")
     */
    public static function decide(string $plainToken, bool $sign, ?string $comment, array $answers = []): ?Step
    {
        return DB::transaction(function () use ($plainToken, $sign, $comment, $answers) {
            $token = SignToken::where('token_hash', SignToken::hashOf($plainToken))->lockForUpdate()->first();
            if (! $token) {
                return null;
            }

            $step = Step::lockForUpdate()->find($token->step_id);
            $dossier = Dossier::lockForUpdate()->find($step->dossier_id);

            if ($step->status !== StepStatus::Invited || ! $dossier->state instanceof PendingSignature || ! $token->usable()) {
                return null;
            }

            // Signer fields are required to sign; validated before the link is consumed so a mistake can be corrected.
            $decisionData = $sign ? self::validateSignerAnswers($step, $answers) : null;

            if (! $token->consume()) {
                return null;
            }

            $step->forceFill([
                'status' => $sign ? StepStatus::Signed : StepStatus::Refused,
                'decided_at' => now(),
                'decision_comment' => $comment,
                'decision_data' => $decisionData ?: null,
            ])->save();

            AuditLog::record($sign ? 'step.signed' : 'step.refused', $dossier, [
                'type' => 'signer',
                'id' => $step->id,
                'label' => $step->signer_email,
            ], [
                'position' => $step->position,
                'role' => $step->role_label,
                'signer_name' => $step->signer_name,
                'snapshot_sha256' => $step->snapshot?->sha256,
                'token_id' => $token->id,
                'comment' => $comment,
                'answers' => $decisionData ?: null,
            ]);

            if (! $sign) {
                $dossier->steps()->where('status', StepStatus::Waiting)->update(['status' => StepStatus::Cancelled]);
                $dossier->state->transitionTo(SignatureRefusedState::class);
                DB::afterCommit(fn () => SafeNotify::send($dossier->requester, new SignatureRefused($dossier, $step)));

                return $step;
            }

            self::advanceAfter($dossier, $step);

            return $step;
        });
    }

    /** Sends a fresh link for the active step; previous links are revoked. Never advances the circuit. */
    public static function resend(Step $step, User $actor): void
    {
        if ($step->status !== StepStatus::Invited || ! $step->dossier->state instanceof PendingSignature) {
            throw ValidationException::withMessages(['step' => "Seule l'étape active peut être relancée."]);
        }

        AuditLog::record('step.resent', $step->dossier, $actor, ['position' => $step->position]);
        SendStepInvitation::dispatch($step->id);
    }

    public static function cancel(Dossier $dossier, User $actor, ?string $reason): void
    {
        DB::transaction(function () use ($dossier, $actor, $reason) {
            $dossier = Dossier::lockForUpdate()->findOrFail($dossier->id);

            if ($dossier->state->isFinal()) {
                throw ValidationException::withMessages(['dossier' => 'Ce dossier est déjà clos.']);
            }

            $stepIds = $dossier->steps()->pluck('id');
            SignToken::whereIn('step_id', $stepIds)->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $dossier->steps()->whereIn('status', [StepStatus::Waiting, StepStatus::Invited])->update(['status' => StepStatus::Cancelled]);

            $dossier->forceFill(['cancelled_at' => now()])->save();
            $dossier->state->transitionTo(Cancelled::class);
            AuditLog::record('dossier.cancelled', $dossier, $actor, ['reason' => $reason]);
        });
    }

    /**
     * @param  array<string, mixed>  $answers
     * @return array<string, mixed>
     */
    private static function validateSignerAnswers(Step $step, array $answers): array
    {
        $content = $step->snapshot?->content ?? [];
        $schema = $content['schema'] ?? [];
        $fields = FormSchema::stepFields($schema, $step->template_step_id);

        if ($fields === []) {
            return [];
        }

        $known = array_intersect_key($answers, array_flip(array_column($fields, 'id')));
        $data = [...($content['data'] ?? []), ...$known];

        return Validator::make($data, RulesBuilder::rules($schema, $data, $step->template_step_id), [], RulesBuilder::attributes($schema))->validate();
    }

    /** Invites the next step, or completes the dossier after the last signature. */
    private static function advanceAfter(Dossier $dossier, Step $step): void
    {
        $next = $dossier->steps()->where('position', '>', $step->position)->first();

        if ($next) {
            self::activate($next);

            return;
        }

        $dossier->forceFill(['completed_at' => now()])->save();
        $dossier->state->transitionTo(Completed::class);
        AuditLog::record('dossier.completed', $dossier);
        DB::afterCommit(fn () => SafeNotify::send($dossier->requester, new DossierCompleted($dossier)));
    }

    private static function activate(Step $step): void
    {
        $step->forceFill(['status' => StepStatus::Invited, 'invited_at' => now()])->save();
        AuditLog::record('step.invited', $step->dossier, null, ['position' => $step->position, 'role' => $step->role_label, 'email' => $step->signer_email]);

        DB::afterCommit(fn () => SendStepInvitation::dispatch($step->id));
    }

    /**
     * Turns the template workflow into concrete steps with a person and an email each (CDC 6.1).
     *
     * Throws a ValidationException listing every step that still lacks a person.
     *
     * @param  array<string, int>  $designations
     * @return list<array<string, mixed>>
     */
    public static function resolveSteps(Dossier $dossier, array $designations): array
    {
        $steps = [];
        $errors = [];

        foreach ($dossier->templateVersion->workflow['steps'] ?? [] as $step) {
            [$name, $email] = match ($step['signer_source']) {
                'requester' => [$dossier->requester->name, $dossier->requester->email],
                'employee' => [$dossier->employee?->name, $dossier->employee?->email],
                'designate' => (function () use ($step, $designations) {
                    $contact = isset($designations[$step['id']]) ? Contact::find($designations[$step['id']]) : null;

                    return [$contact?->name, $contact?->email];
                })(),
                default => [$step['signer']['name'] ?? null, $step['signer']['email'] ?? null],
            };

            if (! $email) {
                $errors["designations.{$step['id']}"] = $step['signer_source'] === 'employee'
                    ? "Aucun salarié concerné n'est renseigné pour l'étape « {$step['role_label']} »."
                    : "Désignez la personne pour l'étape « {$step['role_label']} ».";
            }

            $steps[] = [
                'template_step_id' => $step['id'] ?? null,
                'kind' => StepKind::from($step['kind']),
                'role_label' => $step['role_label'],
                'signer_name' => $name,
                'signer_email' => $email,
            ];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $steps;
    }
}
