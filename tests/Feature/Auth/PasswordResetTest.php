<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200)->assertSeeText('Back to login')
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('password-recovery-page', false);
        if (getenv('CAPTURE_COMPLIANCE_PAGES')) {
            file_put_contents(storage_path('app/compliance-forgot-password.html'), $response->getContent());
        }
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_recovery_feedback_preserves_email_and_the_login_link(): void
    {
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'invalid-email'])
            ->assertRedirect('/forgot-password')->assertSessionHasErrors('email');
        $response = $this->get('/forgot-password')->assertOk()->assertSeeText('Back to login')
            ->assertSee('value="invalid-email"', false)->assertSee('aria-invalid="true"', false);
        if (getenv('CAPTURE_COMPLIANCE_PAGES')) {
            file_put_contents(storage_path('app/compliance-forgot-password-error.html'), $response->getContent());
        }
    }

    public function test_recovery_success_message_fits_the_same_form(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect('/forgot-password')->assertSessionHas('status');
        $response = $this->get('/forgot-password')->assertOk()->assertSeeText(__('passwords.sent'))->assertSeeText('Back to login');
        if (getenv('CAPTURE_COMPLIANCE_PAGES')) {
            file_put_contents(storage_path('app/compliance-forgot-password-success.html'), $response->getContent());
        }
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }
}
