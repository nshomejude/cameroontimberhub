<?php

use App\Models\Company;
use App\Models\Order;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Rfq;
use App\Models\RfqCompany;
use App\Models\User;
use App\Services\QuoteService;

/*
 * Shared fixtures for the seller-parity API tests (BC5-BC12). Not a test
 * file itself: each test file does require_once on it.
 */

/** A real Sanctum bearer token (no Sanctum::actingAs) for $user. */
function sellerToken(User $user): string
{
    return $user->createToken('seller-parity-test')->plainTextToken;
}

/** Fresh request headers authenticating as $user via a real bearer token. */
function sellerAs(User $user): array
{
    // Several users may call in one test: don't let the guard cache the first.
    app('auth')->forgetGuards();

    return ['Authorization' => 'Bearer '.sellerToken($user), 'Accept' => 'application/json'];
}

/** @return array{order: Order, buyer: User, company: Company, seller: User} */
function sellerParityOrder(): array
{
    $company = Company::factory()->publiclyVisible()->create();
    $seller = User::factory()->create();
    $company->users()->attach($seller, ['role' => 'owner', 'is_primary' => true]);
    $buyer = User::factory()->create();

    $rfq = Rfq::factory()->approved()->create(['buyer_email' => $buyer->email, 'user_id' => $buyer->getKey()]);
    $rfq->items()->create(['species_text' => 'Sapele', 'form' => 'sawn', 'quantity' => 100, 'unit' => 'm3']);
    $routing = RfqCompany::create([
        'rfq_id' => $rfq->getKey(), 'company_id' => $company->getKey(), 'status' => 'sent', 'routed_at' => now(),
    ]);
    $quote = Quote::factory()->submitted()->create([
        'rfq_id' => $rfq->getKey(), 'company_id' => $company->getKey(), 'rfq_company_id' => $routing->getKey(),
    ]);
    QuoteItem::factory()->create([
        'quote_id' => $quote->getKey(), 'description' => 'Sawn timber', 'quantity' => 100,
        'unit_price' => 185.00, 'line_total' => Quote::lineTotal(100, 185.00),
    ]);
    $quote->load('items')->recalculateTotals()->save();
    app(QuoteService::class)->accept($quote, $buyer);

    return [
        'order' => Order::where('quote_id', $quote->getKey())->firstOrFail()->fresh(),
        'buyer' => $buyer,
        'company' => $company,
        'seller' => $seller,
    ];
}

/** A user who belongs to a brand-new, unrelated company. */
function sellerParityOutsider(string $role = 'owner'): array
{
    $company = Company::factory()->publiclyVisible()->create();
    $user = User::factory()->create();
    $company->users()->attach($user, ['role' => $role, 'is_primary' => true]);

    return [$user, $company];
}
