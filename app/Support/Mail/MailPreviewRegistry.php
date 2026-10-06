<?php

namespace App\Support\Mail;

use App\Models\User;
use App\Notifications\Auth\PasswordChangedNotification;
use App\Notifications\Auth\QueuedVerifyEmail;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Notifications\WelcomeNotification;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Fake-data catalogue of every design-system template. Each entry renders to
 * subject + html + text. Add new notification emails here so `mail:preview`
 * and MailDesignSystemTest cover them. $name defaults to a hostile string so
 * escaping is exercised everywhere.
 */
class MailPreviewRegistry
{
    public const HOSTILE = '<script>alert(1)</script>Ada';

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::definitions(self::HOSTILE));
    }

    /** @return array{subject: string, html: string, text: string} */
    public static function render(string $name, string $userName = self::HOSTILE): array
    {
        $defs = self::definitions($userName);
        $message = $defs[$name]();
        $markdown = app(Markdown::class);

        return [
            'subject' => (string) $message->subject,
            'html' => (string) $markdown->render($message->markdown, $message->data()),
            'text' => (string) $markdown->renderText($message->markdown, $message->data()),
        ];
    }

    /** @return array<string, \Closure(): MailMessage> */
    private static function definitions(string $userName): array
    {
        $user = new User(['name' => $userName, 'email' => 'ada@example.test']);

        return [
            'welcome-buyer' => fn () => (new WelcomeNotification('buyer'))->toMail($user),
            'welcome-supplier' => fn () => (new WelcomeNotification('supplier'))->toMail($user),
            'reset-password' => fn () => (new ResetPasswordNotification('fake-token'))->toMail($user),
            'verify-email' => fn () => (new QueuedVerifyEmail)->toMail($user->forceFill(['id' => 1])),
            'password-changed' => fn () => (new PasswordChangedNotification('6 Oct 2026, 09:30 UTC'))->toMail($user),
            'sample-notice' => fn () => (new MailMessage)
                ->subject('Sample notice')
                ->markdown('emails.samples.notice', [
                    'subject' => 'New quote on RFQ-1042',
                    'rows' => ['Supplier' => $userName, 'Species' => 'Iroko', 'Volume' => '40 m3'],
                    'note' => 'Quotes stay valid for 7 days.',
                    'url' => url('/account'),
                ]),
        ];
    }
}
