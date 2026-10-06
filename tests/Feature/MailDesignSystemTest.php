<?php

use App\Actions\Auth\RegisterAccount;
use App\Models\User;
use App\Notifications\Auth\PasswordChangedNotification;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Notifications\WelcomeNotification;
use App\Support\Mail\MailPreviewRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

dataset('templates', fn () => MailPreviewRegistry::names());

it('renders brand header, footer and escapes injected markup', function (string $name) {
    $out = MailPreviewRegistry::render($name);

    expect($out['subject'])->not->toBe('');

    foreach (['html', 'text'] as $kind) {
        $body = $out[$kind];
        expect($body)->toContain('Cameroon Timber Hub')
            ->toContain('Verified timber, traded with confidence')
            ->toContain('hello@cameroontimberhub.com')
            ->toContain('/privacy')
            ->toContain('/terms')
            ->not->toContain('Laravel');
    }

    // HTML must carry the hostile name escaped. (Plain text legitimately
    // decodes entities and is never interpreted as markup.)
    expect($out['html'])->not->toContain('<script>');
    expect($out['html'])->toContain('<h1')->toContain('#1b3425')->toContain('Georgia');
    expect($out['html'])->toContain('<h1')->toContain('#1b3425')->toContain('Georgia');
})->with('templates');

it('includes notification settings except on security mail', function (string $name) {
    $out = MailPreviewRegistry::render($name);
    $security = in_array($name, ['reset-password', 'password-changed', 'verify-email'], true);

    foreach (['html', 'text'] as $kind) {
        $security
            ? expect($out[$kind])->not->toContain(route('account.index'))
            : expect($out[$kind])->toContain(route('account.index'));
    }
})->with('templates');

it('inlines the theme CSS onto markdown-generated elements', function () {
    $html = MailPreviewRegistry::render('welcome-buyer')['html'];

    // Theme rule `p { margin-bottom: 16px }` must land inline on markdown paragraphs.
    expect($html)->toMatch('/<p[^>]*style="[^"]*margin-bottom: ?16px/');
});

it('uses the right layout markers', function () {
    $welcome = MailPreviewRegistry::render('welcome-buyer');
    expect($welcome['html'])->toContain('Dear ')->toContain('With best regards,');
    expect($welcome['text'])->toContain('The Cameroon Timber Hub team');

    $reset = MailPreviewRegistry::render('reset-password');
    expect($reset['html'])->toContain('expires in 60 minutes')->toContain("If this wasn't you");
    expect($reset['html'])->not->toContain('Dear ');

    $supplier = MailPreviewRegistry::render('welcome-supplier');
    expect($supplier['html'])->toContain('Complete your company profile');
});

it('sends a welcome notification on registration without breaking it', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();

    $user = app(RegisterAccount::class)([
        'account_type' => 'buyer',
        'name' => 'Test User',
        'email' => 'welcome@example.test',
        'password' => 'Str0ng-Passw0rd!',
    ]);

    Notification::assertSentTo($user, WelcomeNotification::class);
});

it('still registers when notifying fails', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::shouldReceive('send')->andThrow(new RuntimeException('smtp down'));

    $user = app(RegisterAccount::class)([
        'account_type' => 'buyer',
        'name' => 'Test User',
        'email' => 'resilient@example.test',
        'password' => 'Str0ng-Passw0rd!',
    ]);

    expect(User::where('email', 'resilient@example.test')->exists())->toBeTrue();
});

it('sends the branded reset email and a password-changed notice', function () {
    Notification::fake();
    $user = User::factory()->create();

    Password::sendResetLink(['email' => $user->email]);
    Notification::assertSentTo($user, ResetPasswordNotification::class);

    event(new PasswordReset($user));
    Notification::assertSentTo($user, PasswordChangedNotification::class);
});
