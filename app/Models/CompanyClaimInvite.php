<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

class CompanyClaimInvite extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'sent_at' => 'datetime',
            'articles_sent_at' => 'datetime',
            'claimed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public static function issue(Company $company, string $email, int $days = 30): self
    {
        $invite = static::firstOrNew(['company_id' => $company->id, 'email' => strtolower(trim($email))]);
        if (! $invite->exists) {
            $invite->expires_at = now()->addDays($days);
            $invite->save();
        }

        return $invite;
    }

    public static function isSuppressed(string $email): bool
    {
        return static::where('email', strtolower(trim($email)))->whereNotNull('unsubscribed_at')->exists();
    }

    public function isUsable(): bool
    {
        return $this->claimed_at === null && $this->unsubscribed_at === null && $this->expires_at->isFuture()
            && $this->company !== null && $this->company->isUnclaimedListing();
    }

    public function claimUrl(): string
    {
        return URL::temporarySignedRoute('listing-claim.show', $this->expires_at, ['invite' => $this->id]);
    }

    public function unsubscribeUrl(): string
    {
        return URL::signedRoute('listing-claim.unsubscribe', ['invite' => $this->id]);
    }
}
