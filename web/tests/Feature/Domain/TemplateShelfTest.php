<?php

namespace Tests\Feature\Domain;

use App\Enums\TemplateVersionStatus;
use App\Models\FormTemplate;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TemplateShelfTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_retired_template_can_be_archived_and_brought_back(): void
    {
        $this->seed(DatabaseSeeder::class);
        $hr = User::where('email', 'rh1@hackrh.local')->first();
        $template = FormTemplate::whereHas('versions', fn ($q) => $q->where('status', TemplateVersionStatus::Published))->orderBy('id')->firstOrFail();

        // Still offered: retire it first.
        $this->actingAs($hr)->post(route('templates.shelve', $template), ['shelved' => true])->assertSessionHasErrors('template');

        $this->post(route('templates.archive', $template));
        $this->post(route('templates.shelve', $template), ['shelved' => true])->assertSessionHasNoErrors();
        $this->get(route('templates.index'))->assertInertia(fn (Assert $page) => $page
            ->where('templates', fn ($rows) => collect($rows)->firstWhere('id', $template->id)['shelved'] === true));

        // Putting it back in service also takes it out of the archives.
        $this->post(route('templates.restore', $template));
        $this->assertNull($template->fresh()->shelved_at);
    }

    public function test_only_hr_can_archive_templates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $employee = User::where('email', 'salarie1@hackrh.local')->first();

        $this->actingAs($employee)->post(route('templates.shelve', FormTemplate::first()), ['shelved' => true])->assertForbidden();
    }
}
