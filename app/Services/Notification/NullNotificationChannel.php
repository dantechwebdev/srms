<?php

namespace App\Services\Notification;

use App\Contracts\NotificationChannel;
use Illuminate\Support\Facades\Log;

/**
 * The default binding for NotificationChannel: logs what would have been
 * sent instead of actually sending anything. This is deliberate — a fresh
 * installation with no SMS/WhatsApp provider configured should never
 * silently fail or (worse) fatal-error the moment some other feature
 * tries to send a notification; it should keep working, with a clear,
 * inspectable record that delivery was skipped.
 *
 * A real deployment replaces this binding in AppServiceProvider with a
 * concrete channel (e.g. a Termii or Africa's Talking implementation)
 * once the school has chosen and configured a provider.
 */
class NullNotificationChannel implements NotificationChannel
{
    public function send(string $to, string $message): void
    {
        Log::channel('stack')->info('[notification:null] would send', [
            'to'      => $to,
            'message' => $message,
        ]);
    }

    public function identifier(): string
    {
        return 'null';
    }
}
