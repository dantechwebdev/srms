<?php

namespace App\Contracts;

/**
 * The boundary a notification delivery mechanism (SMS, WhatsApp, push)
 * must implement. Nothing in this application depends on a specific
 * provider — services that need to notify someone depend on this
 * interface, resolved from the container, so a school can plug in
 * Termii, Africa's Talking, Twilio, or any other provider later by
 * binding a new implementation in AppServiceProvider, with zero change
 * to any code that sends a notification.
 *
 * Email is NOT behind this interface — Laravel's own Mail facade already
 * is a clean, swappable abstraction (SMTP, Mailgun, SES, etc. via
 * config/mail.php), so there is no reason to wrap it a second time here.
 * This interface exists specifically for the channels Nigerian schools
 * actually rely on day-to-day that Laravel has no first-class answer for.
 */
interface NotificationChannel
{
    /**
     * Send a message to a single recipient. $to is channel-specific (a
     * phone number in E.164 format for SMS/WhatsApp); implementations
     * validate and normalize it themselves.
     *
     * @throws \App\Exceptions\NotificationException on delivery failure
     */
    public function send(string $to, string $message): void;

    /**
     * A short, stable identifier for this channel (e.g. "sms", "whatsapp"),
     * used in logs and delivery records — never the provider's own name,
     * so swapping providers never changes what's recorded as the channel.
     */
    public function identifier(): string;
}
