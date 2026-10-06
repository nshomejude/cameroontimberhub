<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Public, indexable "how to delete your account" page (no sign-in), linked
 * from the Google Play data-safety form. The signed-in confirmation page is
 * `account.delete`; this one only explains the process.
 */
class DeleteAccountInfoController extends Controller
{
    public function __invoke(): View
    {
        $email = (string) (config('contact.emails')[0] ?? config('contact.inbox') ?? 'info@cameroontimberhub.com');

        return view('public.delete-account', [
            'email' => $email,
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('home')],
                ['label' => __('site.delete_account.breadcrumb'), 'url' => route('account.delete.info')],
            ],
        ]);
    }
}
