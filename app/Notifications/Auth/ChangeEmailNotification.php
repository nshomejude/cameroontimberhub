<?php

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * SECURITY-layout confirmation link sent to the NEW address of an email
 * change. Routed on-demand (Notification::route('mail', $pending)) because
 * the address is not yet the user's email.
 */
class ChangeEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $url, public string $newEmail, public int $expiresInMinutes = 60) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Confirm your new Cameroon Timber Hub email address'))
            ->markdown('emails.auth.change-email', [
                'url' => $this->url,
                'newEmail' => $this->newEmail,
                'expires' => __(':n minutes', ['n' => $this->expiresInMinutes]),
            ]);
    }

    public function failed(?\Throwable $e): void
    {
        Log::channel('errors')->error('ChangeEmailNotification failed permanently — confirmation link was not sent.', [
            'notification' => self::class,
            'exception' => $e?->getMessage(),
            'exception_class' => $e ? $e::class : null,
        ]);
    }
}
