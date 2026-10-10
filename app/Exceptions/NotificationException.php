<?php

namespace App\Exceptions;

use Exception;

class NotificationException extends Exception
{
    public static function deliveryFailed(string $channel, string $reason): self
    {
        return new self("Failed to send via {$channel}: {$reason}");
    }

    public static function noChannelConfigured(string $channel): self
    {
        return new self("No implementation is configured for the \"{$channel}\" notification channel.");
    }
}
