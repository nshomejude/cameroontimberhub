<?php

namespace App\Mail;

use App\Models\CompanyClaimInvite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

class ListingClaimInvitationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public CompanyClaimInvite $invite) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->invite->company->name.' is listed on Cameroon Timber Hub — claim your free profile');
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->invite->unsubscribeUrl().'>',
        ]);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.listing-claim-invitation', with: [
            'company' => $this->invite->company,
            'claimUrl' => $this->invite->claimUrl(),
            'profileUrl' => route('companies.show', $this->invite->company->slug),
            'unsubscribeUrl' => $this->invite->unsubscribeUrl(),
            'expires' => $this->invite->expires_at->format('j F Y'),
        ]);
    }
}
