<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\ApplicationSteps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sign-in pages (December 2026 refinement): the registration steps are counted from the workflow
 * itself (ApplicationSteps::STEPS), so sign-up and the signed-in application pages agree, and a
 * failed sign-in is announced once, at the top of the form.
 */
class SignInPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_sign_up_and_email_confirmation_count_the_same_steps_as_the_application(): void
    {
        $total = count(ApplicationSteps::STEPS);

        $this->get(route('register'))
            ->assertSee("Step 1 of {$total}")
            ->assertSee('Part 1 of 2: Organization profile')
            ->assertSee('Register your organization')
            ->assertDontSee('of 6');

        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->get(route('verification.notice'))
            ->assertSee("Step 2 of {$total}")
            ->assertDontSee('of 6');
    }

    public function test_a_failed_sign_in_is_announced_at_the_top(): void
    {
        $user = User::factory()->create();

        $this->from(route('login'))->post(route('login'), ['email' => $user->email, 'password' => 'wrong-password-1'])
            ->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertSee('role="alert"', false)
            ->assertSee("You weren't signed in.", false)
            ->assertSee('Check the email and password below, then try again.')
            ->assertSee('Forgot your password?');
    }
}
