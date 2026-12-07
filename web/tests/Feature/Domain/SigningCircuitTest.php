<?php

namespace Tests\Feature\Domain;

use App\Audit\AuditLog;
use App\Enums\StepStatus;
use App\Models\Contact;
use App\Models\Dossier;
use App\Models\FormTemplate;
use App\Models\SignToken;
use App\Models\User;
use App\Notifications\DossierCompleted;
use App\Notifications\FormAwaitingValidation;
use App\Notifications\FormValidationRejected;
use App\Notifications\SignatureRefused;
use App\Notifications\SignatureRequested;
use App\States\Dossier\Cancelled;
use App\States\Dossier\Completed;
use App\States\Dossier\PendingSignature;
use App\States\Dossier\PendingValidation;
use App\States\Dossier\SignatureRefused as SignatureRefusedState;
use App\States\Dossier\ValidationRejected;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SigningCircuitTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $validator;

    private User $rh;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        Notification::fake();

        $this->requester = User::where('email', 'salarie1@hackrh.local')->first();
        // HR validates the forms built from the templates they publish.
        $this->validator = User::where('email', 'rh1@hackrh.local')->first();
        $this->rh = User::where('email', 'rh1@hackrh.local')->first();
    }

    private function submittedDossier(): Dossier
    {
        $this->actingAs($this->requester)->post(route('dossiers.store', FormTemplate::where('slug', 'rh1-demande-recrutement')->first()));
        $dossier = Dossier::latest('created_at')->first();

        $this->post(route('dossiers.submit', $dossier), ['data' => [
            'request_date' => '2026-12-07', 'job_title' => 'Développeur', 'department' => 'IT', 'manager' => 'Jane Doe',
            'location' => 'Paris', 'is_new_position' => false, 'is_replacement' => false, 'contract_type' => 'cdi',
            'start_date' => '2027-01-15', 'status' => 'cadre', 'missions' => 'Développer.', 'fixed_salary' => 45000,
            'requester_name' => 'Jane Doe',
        ]])->assertSessionHasNoErrors();

        return $dossier->fresh();
    }

    private function approvedDossier(): Dossier
    {
        $dossier = $this->submittedDossier();
        $director = Contact::where('email', 'directeur1@hackrh.local')->first();

        $this->actingAs($this->validator)
            ->post(route('reviews.store', $dossier), ['decision' => 'approved', 'designations' => ['director' => $director->id]])
            ->assertSessionHasNoErrors();

        return $dossier->fresh();
    }

    /** Signing links sent so far to an email address, oldest first. */
    private function linksSentTo(string $email): array
    {
        return Notification::sent(new AnonymousNotifiable, SignatureRequested::class)
            ->filter(fn (SignatureRequested $n) => $n->step->signer_email === $email)
            ->map(fn (SignatureRequested $n) => $n->signUrl())
            ->values()
            ->all();
    }

    private function linkFor(string $email): string
    {
        $links = $this->linksSentTo($email);
        $this->assertNotEmpty($links, "No signing link sent to {$email}.");

        return end($links);
    }

    public function test_submission_notifies_the_validator_and_sends_no_signature_request(): void
    {
        $dossier = $this->submittedDossier();

        $this->assertInstanceOf(PendingValidation::class, $dossier->state);
        Notification::assertSentTo($this->validator, FormAwaitingValidation::class);
        Notification::assertNothingSentTo(new AnonymousNotifiable, SignatureRequested::class);
        $this->assertSame(0, $dossier->steps()->count());
    }

    public function test_only_the_assigned_validator_can_review(): void
    {
        $dossier = $this->submittedDossier();

        $this->actingAs($this->requester)->post(route('reviews.store', $dossier), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs(User::where('email', 'validateur1@hackrh.local')->first())->post(route('reviews.store', $dossier), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs(User::where('email', 'admin1@hackrh.local')->first())->post(route('reviews.store', $dossier), ['decision' => 'approved'])->assertForbidden();
    }

    public function test_rejected_validation_informs_the_requester_and_never_starts_signatures(): void
    {
        $dossier = $this->submittedDossier();

        $this->actingAs($this->validator)
            ->post(route('reviews.store', $dossier), ['decision' => 'rejected', 'comment' => 'Salaire hors grille'])
            ->assertSessionHasNoErrors();

        $dossier->refresh();
        $this->assertInstanceOf(ValidationRejected::class, $dossier->state);
        $this->assertSame(0, $dossier->steps()->count());
        Notification::assertSentTo($this->requester, FormValidationRejected::class);
        Notification::assertNothingSentTo(new AnonymousNotifiable, SignatureRequested::class);

        $this->actingAs($this->requester)->post(route('dossiers.reopen', $dossier))->assertRedirect(route('dossiers.edit', $dossier));
    }

    public function test_rejection_requires_a_reason(): void
    {
        $dossier = $this->submittedDossier();

        $this->actingAs($this->validator)
            ->post(route('reviews.store', $dossier), ['decision' => 'rejected'])
            ->assertSessionHasErrors('comment');
    }

    public function test_approval_requires_designating_unknown_signers(): void
    {
        $dossier = $this->submittedDossier();

        $this->actingAs($this->validator)
            ->post(route('reviews.store', $dossier), ['decision' => 'approved'])
            ->assertSessionHasErrors('designations.director');

        $this->assertInstanceOf(PendingValidation::class, $dossier->fresh()->state);
        $this->assertSame(0, $dossier->reviews()->count());
    }

    public function test_approval_freezes_content_and_invites_only_the_first_signer(): void
    {
        $dossier = $this->approvedDossier();

        $this->assertInstanceOf(PendingSignature::class, $dossier->state);
        $this->assertTrue($dossier->latestSnapshot->isIntact());

        $steps = $dossier->steps;
        $this->assertSame(['Demandeur', 'Directeur', 'DRH', 'DAF'], $steps->pluck('role_label')->all());
        $this->assertSame(['salarie1@hackrh.local', 'directeur1@hackrh.local', 'drh1@hackrh.local', 'daf1@hackrh.local'], $steps->pluck('signer_email')->all());
        $this->assertSame([StepStatus::Invited, StepStatus::Waiting, StepStatus::Waiting, StepStatus::Waiting], $steps->pluck('status')->all());

        Notification::assertSentOnDemandTimes(SignatureRequested::class, 1);
        $this->assertCount(1, $this->linksSentTo('salarie1@hackrh.local'));
        $this->assertNotNull($steps->first()->last_sent_at);
    }

    public function test_opening_the_link_never_records_a_decision(): void
    {
        $dossier = $this->approvedDossier();
        $link = $this->linkFor('salarie1@hackrh.local');

        $this->get($link)
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn ($page) => $page->component('sign/show')->where('step.role_label', 'Demandeur'));
        $this->assertStringContainsString('no-store', $this->get($link)->headers->get('Cache-Control'));

        $this->assertSame(StepStatus::Invited, $dossier->steps()->first()->status);
        $this->assertCount(0, $this->linksSentTo('directeur1@hackrh.local'));
    }

    public function test_full_sequential_circuit_completes_the_dossier(): void
    {
        $dossier = $this->approvedDossier();

        foreach (['salarie1@hackrh.local', 'directeur1@hackrh.local', 'drh1@hackrh.local', 'daf1@hackrh.local'] as $i => $email) {
            $this->assertInstanceOf(PendingSignature::class, $dossier->fresh()->state);
            // The DAF answers "Prévu au budget" with their signature (signer field of the RH1 template).
            $answers = $email === 'daf1@hackrh.local' ? ['answers' => ['budgeted' => true]] : [];
            $this->post($this->linkFor($email), ['decision' => 'sign', ...$answers])->assertRedirect(route('sign.done'));

            $next = ['directeur1@hackrh.local', 'drh1@hackrh.local', 'daf1@hackrh.local'][$i] ?? null;
            if ($next) {
                $this->assertCount(1, $this->linksSentTo($next), "Next signer {$next} must be invited exactly once.");
            }
        }

        $dossier->refresh();
        $this->assertInstanceOf(Completed::class, $dossier->state);
        $this->assertNotNull($dossier->completed_at);
        $this->assertTrue($dossier->steps->every(fn ($s) => $s->status === StepStatus::Signed));
        Notification::assertSentTo($this->requester, DossierCompleted::class);
        $this->assertNull(AuditLog::firstBrokenEntry());
    }

    public function test_a_used_link_cannot_sign_again_nor_reinvite(): void
    {
        $this->approvedDossier();
        $link = $this->linkFor('salarie1@hackrh.local');

        $this->post($link, ['decision' => 'sign'])->assertRedirect(route('sign.done'));
        $this->post($link, ['decision' => 'sign'])->assertStatus(410);
        $this->get($link)->assertStatus(410);

        $this->assertCount(1, $this->linksSentTo('directeur1@hackrh.local'));
    }

    public function test_refusal_stops_the_circuit_and_informs_the_requester(): void
    {
        $dossier = $this->approvedDossier();
        $this->post($this->linkFor('salarie1@hackrh.local'), ['decision' => 'sign']);

        $this->post($this->linkFor('directeur1@hackrh.local'), ['decision' => 'refuse', 'comment' => 'Pas de budget']);

        $dossier->refresh();
        $this->assertInstanceOf(SignatureRefusedState::class, $dossier->state);
        $this->assertSame(
            [StepStatus::Signed, StepStatus::Refused, StepStatus::Cancelled, StepStatus::Cancelled],
            $dossier->steps->pluck('status')->all(),
        );
        $this->assertSame('Pas de budget', $dossier->steps[1]->decision_comment);
        $this->assertCount(0, $this->linksSentTo('drh1@hackrh.local'));
        Notification::assertSentTo($this->requester, SignatureRefused::class);
    }

    public function test_expired_links_are_refused(): void
    {
        $this->approvedDossier();
        $link = $this->linkFor('salarie1@hackrh.local');
        SignToken::query()->update(['expires_at' => now()->subMinute()]);

        $this->get($link)->assertStatus(410);
        $this->post($link, ['decision' => 'sign'])->assertStatus(410);
    }

    public function test_resend_revokes_the_old_link_without_advancing(): void
    {
        $dossier = $this->approvedDossier();
        $old = $this->linkFor('salarie1@hackrh.local');

        $this->actingAs($this->rh)->post(route('steps.resend', $dossier->steps()->first()))->assertSessionHasNoErrors();
        $new = $this->linkFor('salarie1@hackrh.local');

        $this->assertNotSame($old, $new);
        $this->get($old)->assertStatus(410);
        $this->get($new)->assertOk();
        $this->assertSame(StepStatus::Invited, $dossier->steps()->first()->status);
        $this->assertCount(0, $this->linksSentTo('directeur1@hackrh.local'));

        $this->actingAs($this->requester)->post(route('steps.resend', $dossier->steps()->first()))->assertForbidden();
    }

    public function test_cancellation_revokes_active_links(): void
    {
        $dossier = $this->approvedDossier();
        $link = $this->linkFor('salarie1@hackrh.local');

        $this->actingAs($this->rh)->post(route('dossiers.cancel', $dossier), ['reason' => 'Poste gelé'])->assertSessionHasNoErrors();

        $this->assertInstanceOf(Cancelled::class, $dossier->fresh()->state);
        $this->get($link)->assertStatus(410);
        $this->post($link, ['decision' => 'sign'])->assertStatus(410);
    }

    public function test_a_failed_email_leaves_the_step_active_with_a_visible_error(): void
    {
        // Real mail channel pointed at a closed port: every send fails.
        Notification::swap(new ChannelManager($this->app));
        config([
            'mail.default' => 'unreachable',
            'mail.mailers.unreachable' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1],
        ]);

        $dossier = $this->approvedDossier();
        $step = $dossier->steps()->first();

        $this->assertInstanceOf(PendingSignature::class, $dossier->state);
        $this->assertSame(StepStatus::Invited, $step->status);
        $this->assertNotNull($step->last_send_error);
        $this->assertNull($step->last_sent_at);
        $this->assertSame(0, SignToken::whereNull('revoked_at')->count());
        $this->assertSame(StepStatus::Waiting, $dossier->steps[1]->status);
    }

    public function test_the_daf_must_answer_budget_question_to_sign(): void
    {
        $dossier = $this->approvedDossier();
        foreach (['salarie1@hackrh.local', 'directeur1@hackrh.local', 'drh1@hackrh.local'] as $email) {
            $this->post($this->linkFor($email), ['decision' => 'sign']);
        }
        $link = $this->linkFor('daf1@hackrh.local');

        $this->get($link)->assertInertia(fn ($page) => $page->has('fields', 1)->where('fields.0.id', 'budgeted'));

        // Missing answer: refused, and the link stays usable to try again.
        $this->post($link, ['decision' => 'sign'])->assertSessionHasErrors('budgeted');
        $this->assertSame(StepStatus::Invited, $dossier->steps()->where('role_label', 'DAF')->first()->status);

        $this->post($link, ['decision' => 'sign', 'answers' => ['budgeted' => false]])->assertRedirect(route('sign.done'));

        $daf = $dossier->steps()->where('role_label', 'DAF')->first();
        $this->assertSame(StepStatus::Signed, $daf->status);
        $this->assertSame(['budgeted' => false], $daf->decision_data);
        $this->assertSame(['budgeted' => false], $dossier->auditEvents()->where('event', 'step.signed')->get()->last()->payload['answers']);
        $this->assertInstanceOf(Completed::class, $dossier->fresh()->state);
    }

    public function test_other_signers_have_no_question_and_the_requester_cannot_answer_for_the_daf(): void
    {
        $dossier = $this->approvedDossier();

        $this->get($this->linkFor('salarie1@hackrh.local'))->assertInertia(fn ($page) => $page->has('fields', 0));
        $this->assertArrayNotHasKey('budgeted', $dossier->latestSnapshot->content['data']);
    }

    public function test_people_to_designate_are_preselected_from_the_role_directory(): void
    {
        $dossier = $this->submittedDossier();

        $this->actingAs($this->validator)->get(route('dossiers.show', $dossier))->assertInertia(fn ($page) => $page
            ->where('suggested_designations.director', Contact::where('email', 'directeur1@hackrh.local')->value('id')));
    }
}
