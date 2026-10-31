<?php

use App\Enums\CompanyStatus;
use App\Mail\ListingArticlesMail;
use App\Mail\ListingClaimInvitationMail;
use App\Models\Company;
use App\Models\CompanyClaimInvite;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

function claimableListing(): Company
{
    return Company::factory()->create([
        'status' => CompanyStatus::Draft,
        'source' => Company::UNVERIFIED_LISTING_SOURCE,
        'external_id' => 'research-test-'.uniqid(),
        'needs_review' => false,
        'description' => 'Researched timber exporter.',
    ]);
}

it('only claims on POST, signs the owner in and keeps the listing public as unverified', function () {
    $company = claimableListing();
    $invite = CompanyClaimInvite::issue($company, 'Owner@Example.cm');
    $url = $invite->claimUrl();

    $this->get($url)->assertOk()->assertSee('Claim '.$company->name);
    expect($company->fresh()->isUnclaimedListing())->toBeTrue();

    $this->post($url)->assertRedirect('/dashboard');

    $user = User::where('email', 'owner@example.cm')->firstOrFail();
    $this->assertAuthenticatedAs($user);
    $company->refresh();
    expect($company->status)->toBe(CompanyStatus::Pending)
        ->and($company->users->pluck('id')->all())->toBe([$user->id])
        ->and($company->isUnclaimedListing())->toBeFalse()
        ->and($company->canReceiveMessages())->toBeTrue()
        ->and(Company::listedPublicly()->whereKey($company->id)->exists())->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($invite->fresh()->claimed_at)->not->toBeNull();
});

it('rejects tampered links and second claims', function () {
    $company = claimableListing();
    $first = CompanyClaimInvite::issue($company, 'a@example.cm');
    $second = CompanyClaimInvite::issue($company, 'b@example.cm');

    $this->post(route('listing-claim.claim', ['invite' => $first->id]))->assertForbidden();

    $this->post($first->claimUrl())->assertRedirect('/dashboard');
    auth()->logout();

    $this->post($second->claimUrl())->assertStatus(410);
    $this->get($second->claimUrl())->assertOk()->assertSee('can no longer be used');
});

it('unsubscribes an address from every invite and blocks claiming', function () {
    $company = claimableListing();
    $invite = CompanyClaimInvite::issue($company, 'x@example.cm');

    $this->get($invite->unsubscribeUrl())->assertOk();
    expect($invite->fresh()->unsubscribed_at)->toBeNull();

    $this->post($invite->unsubscribeUrl())->assertOk()->assertSee('unsubscribed');
    expect(CompanyClaimInvite::isSuppressed('X@example.cm'))->toBeTrue();
    $this->post($invite->claimUrl())->assertStatus(410);
});

it('queues invitations once per address and then the articles follow-up', function () {
    Mail::fake();
    $company = claimableListing();
    $hidden = claimableListing();
    $hidden->update(['needs_review' => true]);

    $file = tempnam(sys_get_temp_dir(), 'allow');
    file_put_contents($file, json_encode([
        ['external_id' => $company->external_id, 'email' => 'info@example.cm'],
        ['external_id' => $hidden->external_id, 'email' => 'hidden@example.cm'],
    ]));

    $this->artisan('listings:send-claim-invites', ['allowlist' => $file])->assertSuccessful();
    $this->artisan('listings:send-claim-invites', ['allowlist' => $file])->assertSuccessful();

    Mail::assertQueuedCount(1);
    Mail::assertQueued(ListingClaimInvitationMail::class, fn ($m) => $m->hasTo('info@example.cm'));

    $this->artisan('listings:send-claim-invites', ['--articles' => true])->assertSuccessful();
    Mail::assertQueued(ListingArticlesMail::class, 1);
});

it('drops a queued articles email if the address unsubscribed meanwhile', function () {
    Mail::fake();
    $invite = CompanyClaimInvite::issue(claimableListing(), 'gone@example.cm');
    $invite->update(['unsubscribed_at' => now()]);

    (new ListingArticlesMail($invite))->send(app('mail.manager'));

    Mail::assertNothingSent();
});

it('renders both emails with claim and unsubscribe links', function () {
    $invite = CompanyClaimInvite::issue(claimableListing(), 'info@example.cm');

    $html = (new ListingClaimInvitationMail($invite))->render();
    expect($html)->toContain('Unverified listing')->toContain('/claim/'.$invite->id)->toContain('unsubscribe');

    expect((new ListingArticlesMail($invite))->render())->toContain('Guides for Cameroonian timber sellers');
});
