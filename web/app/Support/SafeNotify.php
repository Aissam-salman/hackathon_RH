<?php

namespace App\Support;

use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Sends a notification without letting a mail outage break a request whose data is already committed.
 * Signing invitations do not use this: their failures are recorded on the step (SendStepInvitation).
 */
final class SafeNotify
{
    public static function send(object $notifiable, Notification $notification): void
    {
        try {
            $notifiable->notify($notification);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
