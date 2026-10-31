<?php

namespace App\Mail;

use App\Models\Article;
use App\Models\CompanyClaimInvite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

class ListingArticlesMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public const ARTICLE_SLUGS = [
        'eudr-compliance-cameroon-timber',
        'eu-deforestation-regulation-eudr-explained',
        'incoterms-for-timber-buyers',
        'loading-a-container-of-sawn-timber',
    ];

    public function __construct(public CompanyClaimInvite $invite) {}

    /** Queued a day ahead, so honour unsubscribes made in the meantime. */
    public function send($mailer)
    {
        if (CompanyClaimInvite::isSuppressed($this->invite->email)) {
            return null;
        }

        return parent::send($mailer);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Guides for Cameroonian timber sellers: EUDR, Incoterms and container loading');
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->invite->unsubscribeUrl().'>']);
    }

    public function content(): Content
    {
        $articles = Article::published()->whereIn('slug', self::ARTICLE_SLUGS)->get()
            ->sortBy(fn (Article $a) => array_search($a->slug, self::ARTICLE_SLUGS, true))
            ->map(fn (Article $a) => [
                'title' => $a->title,
                'excerpt' => $a->excerpt,
                'url' => $a->url(),
            ])->values();

        return new Content(markdown: 'emails.listing-articles', with: [
            'company' => $this->invite->company,
            'articles' => $articles,
            'claimUrl' => $this->invite->isUsable() ? $this->invite->claimUrl() : null,
            'unsubscribeUrl' => $this->invite->unsubscribeUrl(),
        ]);
    }
}
