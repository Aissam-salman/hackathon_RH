<?php

namespace Tests\Feature\Domain;

use App\Enums\ReviewDecision;
use App\Enums\StepStatus;
use App\Models\Contact;
use App\Models\Dossier;
use App\Models\FormTemplate;
use App\Models\User;
use App\Notifications\FormAwaitingValidation;
use App\Notifications\FormToFill;
use App\Notifications\SignatureRequested;
use App\States\Dossier\Draft;
use App\States\Dossier\PendingSignature;
use App\States\Dossier\PendingValidation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HrFlowsTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private User $paul;

    private User $sophie;

    private FormTemplate $rh1;

    private FormTemplate $rh9;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        Storage::fake('local');

        $this->hr = User::where('email', 'rh1@hackrh.local')->first();
        $this->paul = User::where('email', 'salarie2@hackrh.local')->first();
        $this->sophie = User::where('email', 'salarie3@hackrh.local')->first();
        $this->rh1 = FormTemplate::where('slug', 'rh1-demande-recrutement')->first();
        $this->rh9 = FormTemplate::where('slug', 'rh9-demande-formation')->first();
    }

    private function rh1Data(): array
    {
        return [
            'request_date' => '2026-12-07', 'job_title' => 'Développeur', 'department' => 'IT', 'manager' => 'Jane Doe',
            'location' => 'Paris', 'is_new_position' => false, 'is_replacement' => false, 'contract_type' => 'cdi',
            'start_date' => '2027-01-15', 'status' => 'cadre', 'missions' => 'Développer.', 'fixed_salary' => 45000,
            'requester_name' => 'RH',
        ];
    }

    private function contactId(string $email): int
    {
        return Contact::where('email', $email)->value('id');
    }

    public function test_hr_sees_employees_and_can_fill_a_form_for_one_of_them(): void
    {
        $this->actingAs($this->hr)
            ->get(route('templates.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('people', fn ($people) => collect($people)->pluck('email')->contains('salarie2@hackrh.local'))
                ->where('templates', fn ($templates) => collect($templates)->firstWhere('name', 'Rh9 - Demande de formation')['has_employee_step'] === true));

        $this->post(route('dossiers.store', $this->rh1), ['employee_id' => $this->paul->id])->assertRedirect();
        $dossier = Dossier::latest('created_at')->first();

        $this->assertSame($this->hr->id, $dossier->requester_id);
        $this->assertSame($this->paul->id, $dossier->employee_id);
        $this->actingAs($this->paul)->get(route('dossiers.show', $dossier))->assertOk();
        $this->actingAs($this->sophie)->get(route('dossiers.show', $dossier))->assertForbidden();
    }

    public function test_an_employee_fills_for_themselves_only(): void
    {
        $this->actingAs($this->paul)->post(route('dossiers.store', $this->rh9))->assertRedirect();
        $this->assertSame($this->paul->id, Dossier::latest('created_at')->first()->employee_id);

        $this->post(route('dossiers.store', $this->rh9), ['employee_id' => $this->sophie->id])->assertForbidden();
    }

    public function test_hr_distributes_a_form_and_each_employee_gets_their_own_draft(): void
    {
        $this->actingAs($this->hr)
            ->post(route('forms.distribute', $this->rh9), ['user_ids' => [$this->paul->id, $this->sophie->id]])
            ->assertRedirect(route('dossiers.index'));

        $dossiers = Dossier::all();
        $this->assertCount(2, $dossiers);
        foreach ($dossiers as $dossier) {
            $this->assertInstanceOf(Draft::class, $dossier->state);
            $this->assertSame($dossier->employee_id, $dossier->requester_id);
            $this->assertSame($this->hr->id, $dossier->distributed_by);
        }
        Notification::assertSentTo([$this->paul, $this->sophie], FormToFill::class);

        $paulDossier = $dossiers->firstWhere('employee_id', $this->paul->id);
        $sophieDossier = $dossiers->firstWhere('employee_id', $this->sophie->id);

        $this->actingAs($this->paul)->get(route('dossiers.edit', $paulDossier))->assertOk();
        $this->actingAs($this->paul)->get(route('dossiers.show', $sophieDossier))->assertForbidden();
        $this->actingAs($this->paul)
            ->get(route('dossiers.index'))
            ->assertInertia(fn (Assert $page) => $page->has('dossiers', 1));
    }

    public function test_only_hr_can_distribute(): void
    {
        $this->actingAs($this->paul)
            ->post(route('forms.distribute', $this->rh9), ['user_ids' => [$this->sophie->id]])
            ->assertForbidden();

        $this->actingAs($this->hr)
            ->post(route('forms.distribute', $this->rh9), ['user_ids' => []])
            ->assertSessionHasErrors('user_ids');
    }

    public function test_hr_submits_and_validates_in_one_step_with_a_recorded_review(): void
    {
        $this->actingAs($this->hr)->post(route('dossiers.store', $this->rh1));
        $dossier = Dossier::latest('created_at')->first();

        $this->get(route('dossiers.edit', $dossier))
            ->assertInertia(fn (Assert $page) => $page->where('self_validation', true)->has('contacts'));

        $this->post(route('dossiers.submit', $dossier), [
            'data' => $this->rh1Data(),
            'validate_now' => true,
            'designations' => ['director' => $this->contactId('directeur1@hackrh.local')],
        ])->assertSessionHasNoErrors();

        $dossier->refresh();
        $this->assertInstanceOf(PendingSignature::class, $dossier->state);
        $review = $dossier->reviews()->first();
        $this->assertSame(ReviewDecision::Approved, $review->decision);
        $this->assertSame($this->hr->id, $review->reviewer_id);
        Notification::assertNotSentTo($this->hr, FormAwaitingValidation::class);

        // HR filled in the form: her click is her requester signature, the first e-mail goes to the director.
        $steps = $dossier->fresh()->steps;
        $this->assertSame(StepStatus::Signed, $steps[0]->status);
        $this->assertSame(StepStatus::Invited, $steps[1]->status);
        $invited = Notification::sent(new AnonymousNotifiable, SignatureRequested::class);
        $this->assertCount(1, $invited);
        $this->assertSame('directeur1@hackrh.local', $invited->first()->step->signer_email);
        $this->assertSame('submission', $dossier->auditEvents()->where('event', 'step.signed')->first()->payload['via']);
    }

    public function test_self_validation_without_designation_does_not_submit(): void
    {
        $this->actingAs($this->hr)->post(route('dossiers.store', $this->rh1));
        $dossier = Dossier::latest('created_at')->first();

        $this->post(route('dossiers.submit', $dossier), ['data' => $this->rh1Data(), 'validate_now' => true])
            ->assertSessionHasErrors('designations.director');

        $this->assertInstanceOf(Draft::class, $dossier->fresh()->state);
        Notification::assertNothingSent();
    }

    public function test_validate_now_is_ignored_for_someone_who_is_not_the_validator(): void
    {
        $this->actingAs($this->paul)->post(route('dossiers.store', $this->rh1));
        $dossier = Dossier::latest('created_at')->first();

        $this->post(route('dossiers.submit', $dossier), ['data' => $this->rh1Data(), 'validate_now' => true])
            ->assertSessionHasNoErrors();

        $this->assertInstanceOf(PendingValidation::class, $dossier->fresh()->state);
        $this->assertSame(0, $dossier->reviews()->count());
        Notification::assertSentTo($this->hr, FormAwaitingValidation::class);
    }

    public function test_employee_signs_first_on_a_distributed_training_request(): void
    {
        $this->actingAs($this->hr)->post(route('forms.distribute', $this->rh9), ['user_ids' => [$this->paul->id]]);
        $dossier = Dossier::first();

        $this->actingAs($this->paul);
        $attachmentId = $this->post(route('attachments.store', $dossier), [
            'field_id' => 'program',
            'file' => UploadedFile::fake()->create('programme.pdf', 20, 'application/pdf'),
        ])->assertCreated()->json('id');

        $this->post(route('dossiers.submit', $dossier), ['data' => [
            'full_name' => 'Paul Martin', 'department' => 'IT', 'job_title' => 'Développeur', 'request_date' => '2026-12-07',
            'funding' => 'cpf', 'training_title' => 'Laravel avancé', 'program' => [$attachmentId], 'provider' => 'Acme Formation',
            'cost' => 1200, 'hours' => 21, 'during_work_time' => true, 'training_date' => '2027-02-01', 'motivations' => 'Monter en compétence.',
        ]])->assertSessionHasNoErrors();

        $this->actingAs($this->hr)->post(route('reviews.store', $dossier), [
            'decision' => 'approved',
            'designations' => [
                'manager' => $this->contactId('manager1@hackrh.local'),
                'director' => $this->contactId('directeur1@hackrh.local'),
            ],
        ])->assertSessionHasNoErrors();

        $steps = $dossier->fresh()->steps;
        $this->assertSame(['Salarié', 'Responsable hiérarchique', 'Directeur', 'DRH', 'DAF'], $steps->pluck('role_label')->all());
        $this->assertSame('salarie2@hackrh.local', $steps->first()->signer_email);
        $this->assertSame('daf2@hackrh.local', $steps->last()->signer_email);

        $invited = Notification::sent(new AnonymousNotifiable, SignatureRequested::class);
        $this->assertCount(1, $invited);
        $this->assertSame('salarie2@hackrh.local', $invited->first()->step->signer_email);

        $snapshot = $dossier->fresh()->latestSnapshot;
        $this->assertSame('programme.pdf', $snapshot->content['attachments'][0]['name']);
    }

    public function test_employees_fill_self_service_forms_and_send_them_to_hr(): void
    {
        // RH1 is closed to employees from the template list (no new version needed); RH9 stays open.
        $this->actingAs($this->hr)->post(route('templates.self-service', $this->rh1), ['open' => false])->assertRedirect();

        $this->actingAs($this->paul)
            ->get(route('forms.catalog'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/index')
                ->has('templates', 1)
                ->where('templates.0.name', 'Rh9 - Demande de formation'));

        $this->post(route('dossiers.store', $this->rh1))->assertForbidden();

        $this->post(route('dossiers.store', $this->rh9))->assertRedirect();
        $dossier = Dossier::latest('created_at')->first();
        $this->assertSame($this->paul->id, $dossier->requester_id);
        $this->assertSame($this->paul->id, $dossier->employee_id);

        $attachmentId = $this->post(route('attachments.store', $dossier), [
            'field_id' => 'program', 'file' => UploadedFile::fake()->create('programme.pdf', 20, 'application/pdf'),
        ])->json('id');
        $this->post(route('dossiers.submit', $dossier), ['data' => [
            'full_name' => 'Paul Martin', 'department' => 'IT', 'job_title' => 'Développeur', 'request_date' => '2026-12-07',
            'funding' => 'cpf', 'training_title' => 'Laravel', 'program' => [$attachmentId], 'provider' => 'Acme',
            'cost' => 900, 'hours' => 14, 'during_work_time' => true, 'training_date' => '2027-02-01', 'motivations' => 'Progresser.',
        ]])->assertSessionHasNoErrors();

        // HR (validator of the template) is asked to validate; no signature request yet.
        $this->assertInstanceOf(PendingValidation::class, $dossier->fresh()->state);
        $this->assertSame($this->hr->id, $dossier->fresh()->validator_id);
        Notification::assertSentTo($this->hr, FormAwaitingValidation::class);
        Notification::assertNothingSentTo(new AnonymousNotifiable, SignatureRequested::class);
    }
}
