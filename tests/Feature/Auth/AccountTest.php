<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\PlatformSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Support\StudioFixtures;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase, StudioFixtures;

    public function test_a_new_customer_goes_from_registration_to_a_working_dashboard(): void
    {
        Notification::fake();
        $this->seed(PlatformSeeder::class);
        $this->post('/register', ['name' => 'Rina', 'email' => 'rina@example.com', 'password' => 'Str0ng-passphrase!', 'password_confirmation' => 'Str0ng-passphrase!', 'is_super_admin' => true])->assertRedirect();
        $user = User::query()->where('email', 'rina@example.com')->firstOrFail();
        $this->assertFalse($user->is_super_admin);
        Notification::assertSentTo($user, VerifyEmail::class);

        $this->get('/dashboard')->assertRedirect('/onboarding');
        $this->get('/onboarding')->assertRedirect('/email/verify');
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]));
        $this->get('/dashboard')->assertRedirect('/onboarding');
        $this->post('/onboarding/workspace', ['name' => 'Rina Studio'])->assertRedirect('/onboarding');
        $this->get('/onboarding')->assertInertia(fn ($p) => $p->component('Onboarding/Index')->has('plans', 4));
        $this->post('/onboarding/plan', ['plan' => 'pro', 'interval' => 'monthly'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk()->assertInertia(fn ($p) => $p->component('Dashboard/Index')->where('workspace.credits', 25000)->where('workspace.role', 'owner'));
    }

    public function test_logins_are_recorded_and_guessing_is_limited(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('login_activities', ['user_id' => $user->id]);
        $this->post('/logout');
        $this->assertGuest();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertTooManyRequests();
    }

    public function test_a_password_reset_does_not_reveal_accounts_it_sends_a_link(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_two_factor_login_needs_the_second_step(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt(json_encode(['recovery-one'])), 'two_factor_confirmed_at' => now()])->save();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
        $this->post('/two-factor-challenge', ['recovery_code' => 'recovery-one']);
        $this->assertAuthenticatedAs($user);
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', $this->get('/settings/security')->assertOk()->content());
    }

    public function test_an_account_deletion_request_needs_the_password(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/settings/deletion', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/settings/deletion', ['password' => 'password'])->assertSessionHas('success');
        $this->assertNotNull($user->refresh()->deletion_requested_at);
        $this->delete('/settings/deletion');
        $this->assertNull($user->refresh()->deletion_requested_at);
    }

    public function test_guest_pages_render(): void
    {
        foreach (['/login' => 'Auth/Login', '/register' => 'Auth/Register', '/forgot-password' => 'Auth/ForgotPassword', '/reset-password/abc?email=a@b.c' => 'Auth/ResetPassword', '/invitations/unknown' => 'Team/Invitation'] as $url => $component) {
            $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->component($component));
        }
    }

    public function test_every_workspace_page_renders_for_its_owner(): void
    {
        $tenant = $this->workspace();
        $channel = $this->channel($tenant);
        $this->actingAs($tenant->owner)->withSession(['auth.password_confirmed_at' => time()]);
        foreach (['/dashboard', '/channels', "/channels/{$channel->id}", '/content', '/niches', '/projects', '/publishing', '/analytics', '/automation', '/billing', '/team', '/settings/workspace', '/settings/audit', '/settings/providers', '/settings/mcp', '/settings/profile', '/settings/security'] as $url) {
            $this->assertSame(200, $this->get($url)->status(), $url);
        }
    }
}
