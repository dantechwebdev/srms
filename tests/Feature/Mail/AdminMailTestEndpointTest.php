<?php

namespace Tests\Feature\Mail;

use App\Mail\TestMail;
use App\Models\User;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * POST /admin/mail-test — admin SMTP probe. Never sends real email:
 * Mail::fake() or a throwing facade mock in every test.
 */
class AdminMailTestEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_send_test_mail(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->from(route('admin.settings.index'))
            ->post(route('admin.mail-test'), ['email' => 'nwaujudaniel@gmail.com']);

        $response->assertRedirect(route('admin.settings.index'));
        $response->assertSessionHas('success');
        Mail::assertSent(TestMail::class, function (TestMail $mail) {
            return $mail->hasTo('nwaujudaniel@gmail.com');
        });
    }

    public function test_non_admin_is_forbidden(): void
    {
        Mail::fake();
        $teacher = User::factory()->teacher()->create();

        $this->actingAs($teacher)
            ->post(route('admin.mail-test'), ['email' => 'someone@example.com'])
            ->assertForbidden();

        Mail::assertNothingSent();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        Mail::fake();

        $this->post(route('admin.mail-test'), ['email' => 'someone@example.com'])
            ->assertRedirect(route('auth.login'));

        Mail::assertNothingSent();
    }

    public function test_invalid_email_fails_validation(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.settings.index'))
            ->post(route('admin.mail-test'), ['email' => 'not-an-email'])
            ->assertSessionHasErrors('email');

        Mail::assertNothingSent();
    }

    public function test_transport_failure_sanitizes_credentials_in_flash(): void
    {
        $username = 'school+alerts@example.com';
        $password = 'app password/with+special=chars';
        config([
            'mail.mailers.smtp.username' => $username,
            'mail.mailers.smtp.password' => $password,
        ]);

        Mail::shouldReceive('to')
            ->once()
            ->andThrow(new Exception(
                'SMTP AUTH failed for '.urlencode($username)
                .' with password '.$password
                .' ('.rawurlencode($password).')'
            ));

        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->from(route('admin.settings.index'))
            ->post(route('admin.mail-test'), ['email' => 'someone@example.com']);

        $response->assertRedirect(route('admin.settings.index'));
        $response->assertSessionHas('error');

        $error = session('error');
        $this->assertStringContainsString('[redacted]', $error);
        $this->assertStringNotContainsString($username, $error);
        $this->assertStringNotContainsString(urlencode($username), $error);
        $this->assertStringNotContainsString($password, $error);
        $this->assertStringNotContainsString(urlencode($password), $error);
        $this->assertStringNotContainsString(rawurlencode($password), $error);
    }
}
