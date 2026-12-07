<?php

namespace Tests\Feature\Domain;

use App\Models\Dossier;
use App\Models\FormTemplate;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TemplateLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private FormTemplate $rh1;

    private FormTemplate $rh9;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->hr = User::where('email', 'rh@hackrh.local')->first();
        $this->rh1 = FormTemplate::where('slug', 'rh1-demande-recrutement')->first();
        $this->rh9 = FormTemplate::where('slug', 'rh9-demande-formation')->first();
    }

    private function useRh1(): Dossier
    {
        $this->actingAs($this->hr)->post(route('dossiers.store', $this->rh1));

        return Dossier::latest('created_at')->first();
    }

    public function test_an_unused_template_can_be_deleted(): void
    {
        $this->actingAs($this->hr)->delete(route('templates.destroy', $this->rh9))->assertRedirect(route('templates.index'));

        $this->assertNull(FormTemplate::find($this->rh9->id));
    }

    public function test_a_used_template_cannot_be_deleted(): void
    {
        $dossier = $this->useRh1();

        $this->delete(route('templates.destroy', $this->rh1))->assertSessionHasErrors('template');

        $this->assertNotNull(FormTemplate::find($this->rh1->id));
        $this->get(route('dossiers.show', $dossier))->assertOk();
    }

    public function test_a_used_template_can_be_retired_then_restored(): void
    {
        $dossier = $this->useRh1();

        $this->post(route('templates.archive', $this->rh1))->assertRedirect();

        $launchable = fn () => collect($this->get(route('templates.index'))->viewData('page')['props']['templates'])->whereNotNull('published_version_id')->pluck('name')->all();
        $this->assertSame(['Rh9 - Demande de formation'], $launchable());
        $this->get(route('dossiers.show', $dossier))->assertOk();
        $this->get(route('templates.index'))->assertInertia(fn (Assert $page) => $page
            ->where('templates', fn ($templates) => collect($templates)->firstWhere('id', $this->rh1->id)['restorable'] === true));

        $this->post(route('templates.restore', $this->rh1))->assertRedirect();
        $this->assertCount(2, $launchable());
    }

    public function test_only_hr_and_admins_manage_templates(): void
    {
        $employee = User::where('email', 'paul.martin@hackrh.local')->first();

        $this->actingAs($employee)->delete(route('templates.destroy', $this->rh9))->assertForbidden();
        $this->actingAs($employee)->post(route('templates.archive', $this->rh9))->assertForbidden();
        $this->assertNotNull(FormTemplate::find($this->rh9->id));
    }

    public function test_the_template_says_who_fills_in_the_form(): void
    {
        $manager = User::where('email', 'sophie.bernard@hackrh.local')->first();
        $draft = $this->rh1->publishedVersion->duplicateAsDraft($this->hr);

        $this->actingAs($this->hr)
            ->put(route('versions.update', $draft), ['schema' => $draft->schema, 'workflow' => [...$draft->workflow, 'filler' => ['mode' => 'person']]])
            ->assertSessionHasErrors('workflow.filler.user_id');

        $this->put(route('versions.update', $draft), ['schema' => $draft->schema, 'workflow' => [...$draft->workflow, 'filler' => ['mode' => 'person', 'user_id' => $manager->id]]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['mode' => 'person', 'user_id' => $manager->id], $draft->fresh()->workflow['filler']);
        $draft->fresh()->publish($this->hr);

        $this->get(route('templates.index'))->assertInertia(fn (Assert $page) => $page->where('templates', fn ($templates) => collect($templates)
            ->firstWhere('id', $this->rh1->id)['filler'] === ['mode' => 'person', 'user' => ['id' => $manager->id, 'name' => $manager->name]]));

        // Launching sends the form to that person, who fills it in (not an "employee concerned").
        $this->post(route('forms.distribute', $this->rh1), ['user_ids' => [$manager->id], 'as' => 'filler'])->assertRedirect(route('dossiers.index'));
        $dossier = Dossier::latest('created_at')->first();
        $this->assertSame($manager->id, $dossier->requester_id);
        $this->assertNull($dossier->employee_id);
    }
}
