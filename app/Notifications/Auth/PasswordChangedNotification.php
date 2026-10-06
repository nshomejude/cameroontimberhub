<?php

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/** SECURITY-layout notice sent after a password reset completes. */
class PasswordChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ?string $changedAt = null)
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
            ->subject(__('Your Cameroon Timber Hub password was changed'))
            ->markdown('emails.auth.password-changed', [
                'email' => $notifiable->email,
                'when' => $this->changedAt,
                'resetUrl' => route('password.request'),
            ]);
    }

    public function failed(?\Throwable $e): void
    {
        Log::channel('errors')->error('PasswordChangedNotification failed permanently — security notice was not sent.', [
            'notification' => self::class,
            'exception' => $e?->getMessage(),
            'exception_class' => $e ? $e::class : null,
        ]);
    }
}
