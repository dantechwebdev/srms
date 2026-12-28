<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\TestMail;
use App\Services\SharedSettingsService;
use App\Support\MailErrorSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Admin-only SMTP connectivity/delivery probe.
 *
 * Lets an administrator of the module that owns shared installation
 * settings verify outgoing mail (Gmail SMTP) from the live app,
 * where no shell access is available for `php artisan mail:test`.
 * Credentials are never exposed: transport errors are sanitized before
 * they reach the flash message or the log.
 */
class MailTestController extends Controller
{
    public function __construct(private readonly SharedSettingsService $shared) {}

    public function store(Request $request): RedirectResponse
    {
        // Mail configuration is installation-level (one SMTP account
        // for the whole school), so probing it is restricted to the
        // owning module's administrators, like other shared settings.
        $this->shared->authorizeManage($request->user());

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $email = $validated['email'];

        try {
            Mail::to($email)->send(new TestMail);
        } catch (Throwable $e) {
            $message = MailErrorSanitizer::sanitize($e->getMessage());

            Log::warning('admin mail-test failed', [
                'mailer' => (string) config('mail.default'),
                'host' => (string) config('mail.mailers.smtp.host'),
                'port' => (string) config('mail.mailers.smtp.port'),
                'error' => $message,
            ]);

            return back()
                ->withInput()
                ->with('error', 'Mail test failed: '.$message);
        }

        $this->shared->audit('mail_test.sent', $request->user(), ['to' => $email]);

        return back()->with(
            'success',
            'Test email sent to '.$email.'. Check the inbox (and spam folder).'
        );
    }
}
