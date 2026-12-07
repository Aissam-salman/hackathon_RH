<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_user_gets_the_guided_tour_until_it_is_completed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('onboarding', true));

        $this->actingAs($user)->from(route('dashboard'))->post(route('onboarding.complete'))
            ->assertRedirect(route('dashboard'));

        $this->assertNotNull($user->fresh()->onboarded_at);
        $this->actingAs($user->fresh())->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('onboarding', false));
    }

    public function test_guests_cannot_complete_onboarding(): void
    {
        $this->post(route('onboarding.complete'))->assertRedirect(route('login'));
    }
}
