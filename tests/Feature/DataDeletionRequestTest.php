<?php

use App\Mail\ContactMessageMail;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/AboutContactPagesTest.php';

function dataDeletionPayload(array $overrides = []): array
{
    return validContactPayload(array_merge([
        'category' => 'data_deletion',
        'subject' => 'Please delete my uploaded photos',
        'message' => 'Please delete the photos and messages linked to my account jane@example.com.',
    ], $overrides));
}

it('preselects the data deletion topic and shows helper text in en and fr', function (string $locale, string $needle, string $label) {
    makeContactPage();

    $this->withHeaders(['Accept-Language' => $locale])
        ->get('/contact?topic=data_deletion')
        ->assertOk()
        ->assertSee($needle, false)
        ->assertSee('value="data_deletion" selected', false)
        ->assertSee($label, false);
})->with([
    ['en', 'without closing your account', 'Request deletion of my data'],
    ['fr', 'sans fermer votre compte', 'Demander la suppression de mes données'],
]);

it('does not show the helper on the plain contact page', function () {
    makeContactPage();

    $this->get('/contact')->assertOk()->assertDontSee('without closing your account', false);
});

it('lets a guest post a data deletion request and mails staff with a clear subject', function () {
    Mail::fake();
    makeContactPage();

    $this->post(route('contact.store'), dataDeletionPayload())
        ->assertRedirect()
        ->assertSessionHas('contact_sent', true)
        ->assertSessionHasNoErrors();

    expect(ContactMessage::where('email', 'jane@example.com')->first()->subject)
        ->toStartWith('[Data deletion request]');

    Mail::assertSent(ContactMessageMail::class, fn (ContactMessageMail $m) => str_contains($m->envelope()->subject, '[Data deletion request]'));
});

it('lets a signed-in user post a data deletion request', function () {
    Mail::fake();
    makeContactPage();

    $this->actingAs(User::factory()->create())
        ->post(route('contact.store'), dataDeletionPayload())
        ->assertSessionHasNoErrors();

    expect(ContactMessage::count())->toBe(1);
    Mail::assertSent(ContactMessageMail::class);
});

it('still rejects unknown categories', function () {
    Mail::fake();
    makeContactPage();

    $this->post(route('contact.store'), dataDeletionPayload(['category' => 'bogus']))
        ->assertSessionHasErrors('category');
    expect(ContactMessage::count())->toBe(0);
});

it('links to the request form from the public delete-account page', function () {
    $this->get('/delete-account')
        ->assertOk()
        ->assertSee('Request deletion of some of your data', false)
        ->assertSee('/contact?topic=data_deletion', false);
});

it('keeps the mobile contact endpoint backward compatible and adds the deletion link', function () {
    $this->getJson('/api/v1/contact')
        ->assertOk()
        ->assertJsonStructure(['data' => ['organisation', 'phones', 'emails', 'website']])
        ->assertJsonPath('data.data_deletion_url', url('/contact?topic=data_deletion'));
});
