<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_page_shows_the_branded_404(): void
    {
        $this->get('/nope-'.uniqid())
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 404));
    }

    public function test_missing_record_shows_the_branded_404_to_a_signed_in_user(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/dossiers/'.str_repeat('0', 26))
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 404)->where('signedIn', true));
    }

    public function test_json_clients_keep_json_errors(): void
    {
        $this->getJson('/nope-'.uniqid())->assertNotFound()->assertJsonStructure(['message']);
    }
}
