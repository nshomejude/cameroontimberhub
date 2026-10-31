<?php

namespace App\Console\Commands;

use App\Mail\ListingArticlesMail;
use App\Mail\ListingClaimInvitationMail;
use App\Models\Company;
use App\Models\CompanyClaimInvite;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendListingClaimInvites extends Command
{
    protected $signature = 'listings:send-claim-invites
        {allowlist? : JSON file of [{external_id, email}] reviewed as safe to contact}
        {--articles : Send the articles follow-up to invitees who already got the invitation}
        {--start-delay=0 : Minutes before the first email}
        {--spacing=30 : Seconds between emails}
        {--dry-run}';

    protected $description = 'Email researched listings a claim link (or the articles follow-up), throttled and idempotent';

    public function handle(): int
    {
        $delay = now()->addMinutes((int) $this->option('start-delay'));
        $spacing = (int) $this->option('spacing');
        $queued = 0;

        if ($this->option('articles')) {
            $invites = CompanyClaimInvite::with('company')->whereNotNull('sent_at')
                ->whereNull('articles_sent_at')->whereNull('unsubscribed_at')->get();

            foreach ($invites as $invite) {
                if (CompanyClaimInvite::isSuppressed($invite->email)) {
                    continue;
                }
                $this->line("articles -> {$invite->email} ({$invite->company->name})");
                if (! $this->option('dry-run')) {
                    Mail::to($invite->email)->later($delay->copy()->addSeconds($spacing * $queued), new ListingArticlesMail($invite));
                    $invite->forceFill(['articles_sent_at' => now()])->save();
                }
                $queued++;
            }
            $this->info("Queued {$queued} article emails.");

            return self::SUCCESS;
        }

        $rows = json_decode(file_get_contents((string) $this->argument('allowlist')), true, 512, JSON_THROW_ON_ERROR);

        foreach ($rows as $row) {
            $company = Company::where('source', Company::UNVERIFIED_LISTING_SOURCE)->where('external_id', $row['external_id'])->first();
            $email = strtolower(trim($row['email']));

            if (! $company || ! $company->isUnverifiedListing() || ! $company->isUnclaimedListing()) {
                $this->warn("skip {$row['external_id']} {$email}: not an unclaimed public listing");

                continue;
            }
            if (CompanyClaimInvite::isSuppressed($email)) {
                $this->warn("skip {$email}: unsubscribed");

                continue;
            }
            if (CompanyClaimInvite::where('company_id', $company->id)->where('email', $email)->whereNotNull('sent_at')->exists()) {
                continue;
            }

            $this->line("invite -> {$email} ({$company->name})");
            if (! $this->option('dry-run')) {
                $invite = CompanyClaimInvite::issue($company, $email);
                Mail::to($email)->later($delay->copy()->addSeconds($spacing * $queued), new ListingClaimInvitationMail($invite));
                $invite->forceFill(['sent_at' => now()])->save();
            }
            $queued++;
        }

        $this->info(($this->option('dry-run') ? 'Would queue ' : 'Queued ').$queued.' invitations.');

        return self::SUCCESS;
    }
}
