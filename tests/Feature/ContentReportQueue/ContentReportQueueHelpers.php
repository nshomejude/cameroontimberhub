<?php

/*
 * Shared builders for the staff report-queue tests. Reports are created
 * directly with the model (the user-facing report API is a separate unit).
 */

use App\Models\Company;
use App\Models\ContentReport;
use App\Models\Message;
use App\Models\Product;
use App\Models\User;

/** @param array<string, mixed> $overrides */
function cqReport(string $kind, int $id, array $overrides = []): ContentReport
{
    return ContentReport::create($overrides + [
        'reporter_id' => User::factory()->create()->id,
        'reportable_type' => $kind,
        'reportable_id' => $id,
        'reason' => 'spam',
        'note' => 'Looks wrong to me.',
        'status' => 'open',
    ]);
}

/** @return array{0: ContentReport, 1: Product, 2: Company} */
function cqProductReport(): array
{
    $company = Company::factory()->verified()->create();
    $product = Product::factory()->active()->create(['company_id' => $company->id]);

    return [cqReport('product', $product->id, ['reported_user_id' => User::factory()->create()->id]), $product, $company];
}

/** @return array{0: ContentReport, 1: Message} */
function cqMessageReport(string $body = 'Send money to this account now'): array
{
    $sender = User::factory()->create();
    $message = Message::factory()->create(['body' => $body, 'sender_user_id' => $sender->id]);

    return [cqReport('message', $message->id, ['reported_user_id' => $sender->id, 'reason' => 'fraud']), $message];
}
