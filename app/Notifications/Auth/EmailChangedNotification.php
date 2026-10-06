<?php

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/** SECURITY-layout notice sent to the OLD address once an email change is confirmed. */
class EmailChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $newEmail, public ?string $changedAt = null)
    {
        $this->changedAt ??= now()->format('j M Y, H:i \U\T\C');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your Cameroon Timber Hub email address was changed'))
            ->markdown('emails.auth.email-changed', [
                'newEmail' => $this->newEmail,
                'when' => $this->changedAt,
                'resetUrl' => route('password.request'),
            ]);
    }

    public function failed(?\Throwable $e): void
    {
        Log::channel('errors')->error('EmailChangedNotification failed permanently — security notice was not sent.', [
            'notification' => self::class,
            'exception' => $e?->getMessage(),
            'exception_class' => $e ? $e::class : null,
        ]);
    }
}
