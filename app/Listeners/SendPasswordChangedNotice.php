<?php

namespace App\Listeners;

use App\Notifications\Auth\PasswordChangedNotification;
use Illuminate\Auth\Events\PasswordReset;

/**
 * Security notice after a completed reset (web and API both fire the event).
 * Never allowed to break the reset itself.
 */
class SendPasswordChangedNotice
{
    public function handle(PasswordReset $event): void
    {
        try {
            $event->user->notify(new PasswordChangedNotification);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
