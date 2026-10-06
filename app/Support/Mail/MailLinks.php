<?php

namespace App\Support\Mail;

/**
 * Brand constants and footer links shared by every email layout. Hard-coded
 * (not config('app.name')) so a mis-set APP_NAME can never leak "Laravel" into
 * customer mail.
 */
class MailLinks
{
    public const BRAND = 'Cameroon Timber Hub';

    public const TAGLINE = 'Verified timber, traded with confidence';

    public const SUPPORT = 'hello@cameroontimberhub.com';

    public static function home(): string
    {
        return url('/');
    }

    /**
     * There is no dedicated web notification-settings page yet; the account
     * area is where notification preferences live for web users.
     */
    public static function notificationSettings(): string
    {
        return route('account.index');
    }

    public static function privacy(): string
    {
        return route('privacy');
    }

    public static function terms(): string
    {
        return route('terms');
    }
}
