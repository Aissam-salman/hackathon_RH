<?php

namespace Tests\Feature\Domain;

use App\Models\AuditEvent;
use App\Models\Dossier;
use App\Models\FormTemplate;
use App\Models\User;
use App\States\Dossier\Draft;
use App\States\Dossier\PendingValidation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DossierFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private FormTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->requester = User::where('email', 'salarie1@hackrh.local')->first();
        $this->template = FormTemplate::where('slug', 'rh1-demande-recrutement')->first();
    }

    private function validData(array $overrides = []): array
    {
        return array_merge([
            'request_date' => '2026-12-07',
            'job_title' => 'Développeur',
            'department' => 'IT',
            'manager' => 'Jane Doe',
            'location' => 'Paris',
            'is_new_position' => false,
            'is_replacement' => false,
            'contract_type' => 'cdi',
            'start_date' => '2027-01-15',
            'status' => 'cadre',
            'missions' => 'Développer des formulaires.',
            'fixed_salary' => 45000,
            'requester_name' => 'Jane Doe',
        ], $overrides);
    }

    private function createDossier(): Dossier
    {
        $this->actingAs($this->requester)->post(route('dossiers.store', $this->template))->assertRedirect();

        return Dossier::latest('created_at')->first();
    }

    public function test_processes_are_launched_from_the_template_list(): void
    {
        $this->actingAs($this->requester)->get('/forms')->assertRedirect('/templates');
        $this->actingAs($this->requester)->get('/reviews')->assertRedirect('/dossiers?filtre=a-valider');

        $this->actingAs(User::where('email', 'rh1@hackrh.local')->first())
            ->get(route('templates.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('templates/index')
                ->where('templates', fn ($templates) => collect($templates)->contains(fn ($t) => $t['name'] === 'Rh1 - Demande de recrutement' && $t['published_version_id'] !== null))
                ->has('people'));
    }

    public function test_process_list_says_who_is_expected_to_act(): void
    {
        $dossier = $this->createDossier();

        $this->get(route('dossiers.index'))->assertInertia(fn (Assert $page) => $page
            ->where('is_hr', false)
            ->where('dossiers.0.id', $dossier->id)
            ->where('dossiers.0.waiting_for', $this->requester->name)
            ->where('dossiers.0.editable', true));
    }

    public function test_requester_creates_a_draft_bound_to_the_published_version(): void
    {
        $dossier = $this->createDossier();

        $this->assertInstanceOf(Draft::class, $dossier->state);
        $this->assertSame($this->template->publishedVersion->id, $dossier->template_version_id);
        $this->assertTrue(AuditEvent::where('dossier_id', $dossier->id)->where('event', 'dossier.created')->exists());

        $this->get(route('dossiers.edit', $dossier))
            ->assertInertia(fn (Assert $page) => $page
                ->component('dossiers/edit')
                ->where('schema.title', 'Rh1 - Formulaire interne de demande de recrutement')
                ->has('workflow.steps', 4));
    }

    public function test_draft_save_keeps_partial_data_and_drops_unknown_keys(): void
    {
        $dossier = $this->createDossier();

        $this->put(route('dossiers.update', $dossier), ['data' => ['job_title' => 'Dev', 'hacker' => 'x', 'budgeted' => true]])
            ->assertSessionHasNoErrors();

        $this->assertSame(['job_title' => 'Dev'], $dossier->fresh()->data);
    }

    public function test_submission_is_blocked_when_required_values_are_missing(): void
    {
        $dossier = $this->createDossier();

        $this->post(route('dossiers.submit', $dossier), ['data' => $this->validData(['job_title' => '', 'is_replacement' => true])])
            ->assertSessionHasErrors(['job_title', 'replaced_person_name', 'replaced_person_salary']);

        $dossier->refresh();
        $this->assertInstanceOf(Draft::class, $dossier->state);
        $this->assertTrue($dossier->data['is_replacement']);
    }

    public function test_valid_submission_moves_to_pending_validation_and_freezes_editing(): void
    {
        $dossier = $this->createDossier();

        $this->post(route('dossiers.submit', $dossier), ['data' => $this->validData(['replaced_person_name' => 'Ghost'])])
            ->assertRedirect(route('dossiers.show', $dossier));

        $dossier->refresh();
        $this->assertInstanceOf(PendingValidation::class, $dossier->state);
        $this->assertNotNull($dossier->submitted_at);
        $this->assertSame($this->template->publishedVersion->validator_id, $dossier->validator_id);
        $this->assertArrayNotHasKey('replaced_person_name', $dossier->data);
        $this->assertTrue(AuditEvent::where('dossier_id', $dossier->id)->where('event', 'dossier.submitted')->exists());

        $this->put(route('dossiers.update', $dossier), ['data' => ['job_title' => 'Changed']])->assertForbidden();
        $this->get(route('dossiers.edit', $dossier))->assertRedirect(route('dossiers.show', $dossier));
    }

    public function test_hr_validator_can_view_but_other_users_cannot(): void
    {
        $dossier = $this->createDossier();
        $this->post(route('dossiers.submit', $dossier), ['data' => $this->validData()]);

        $other = User::factory()->create();
        $other->assignRole('requester');

        $this->actingAs($other)->get(route('dossiers.show', $dossier))->assertForbidden();
        $this->actingAs(User::where('email', 'validateur1@hackrh.local')->first())->get(route('dossiers.show', $dossier))->assertForbidden();
        $this->actingAs(User::where('email', 'rh1@hackrh.local')->first())->get(route('dossiers.show', $dossier))->assertOk();
        $this->actingAs(User::where('email', 'admin1@hackrh.local')->first())->get(route('dossiers.show', $dossier))->assertOk();

        $this->actingAs($other)
            ->get(route('dossiers.index'))
            ->assertInertia(fn (Assert $page) => $page->has('dossiers', 0));
    }

    public function test_attachment_upload_is_limited_to_file_fields_and_stored_privately(): void
    {
        Storage::fake('local');

        $version = $this->template->publishedVersion;
        $draft = $version->duplicateAsDraft(User::where('email', 'admin1@hackrh.local')->first());
        $schema = $draft->schema;
        $schema['sections'][0]['fields'][] = [
            'id' => 'program', 'label' => 'Programme', 'type' => 'file', 'required' => 'optional',
            'file' => ['accept' => ['application/pdf'], 'max_kb' => 100],
        ];
        $draft->update(['schema' => $schema]);
        $draft->publish(User::where('email', 'admin1@hackrh.local')->first());

        $dossier = $this->createDossier();

        $this->post(route('attachments.store', $dossier), ['field_id' => 'program', 'file' => UploadedFile::fake()->create('programme.pdf', 50, 'application/pdf')])
            ->assertCreated()
            ->assertJsonPath('name', 'programme.pdf');

        $this->postJson(route('attachments.store', $dossier), ['field_id' => 'program', 'file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
            ->assertUnprocessable();

        $this->postJson(route('attachments.store', $dossier), ['field_id' => 'job_title', 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->assertUnprocessable();

        $attachment = $dossier->attachments()->first();
        Storage::disk('local')->assertExists($attachment->path);

        $this->actingAs(User::factory()->create())->get(route('attachments.show', $attachment))->assertForbidden();
    }
}
