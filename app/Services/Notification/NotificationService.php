<?php

namespace App\Services\Notification;

use App\Contracts\NotificationChannel;
use App\Exceptions\NotificationException;

/**
 * The single place application code calls to send an SMS/WhatsApp-style
 * notification — it depends only on the NotificationChannel contract, so
 * it has no idea whether messages are actually being delivered, logged by
 * NullNotificationChannel, or sent through a real provider. Swapping
 * providers never touches this class or any of its callers.
 */
class NotificationService
{
    public function __construct(private readonly NotificationChannel $channel) {}

    /**
     * @throws NotificationException
     */
    public function notify(string $to, string $message): void
    {
        $this->channel->send($to, $message);
    }

    /**
     * @param array<string> $recipients
     * @return array{sent: int, failed: array<string>}
     */
    public function notifyMany(array $recipients, string $message): array
    {
        $failed = [];

        foreach ($recipients as $to) {
            try {
                $this->channel->send($to, $message);
            } catch (NotificationException) {
                $failed[] = $to;
            }
        }

        return ['sent' => count($recipients) - count($failed), 'failed' => $failed];
    }
}
