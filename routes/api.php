<?php

use App\Http\Controllers\Api\V1\Agent\AgentProductController;
use App\Http\Controllers\Api\V1\Agent\AgentReferenceController;
use App\Http\Controllers\Api\V1\Agent\AgentSupplierController;
use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CertificateController;
use App\Http\Controllers\Api\V1\ChatCommerceController;
use App\Http\Controllers\Api\V1\ChatOrderController;
use App\Http\Controllers\Api\V1\CompanyDocumentController;
use App\Http\Controllers\Api\V1\CompanyOnboardingController;
use App\Http\Controllers\Api\V1\CompanyProfileController;
use App\Http\Controllers\Api\V1\CompanySubscriptionController;
use App\Http\Controllers\Api\V1\SupplierCapacityController;
use App\Http\Controllers\Api\V1\SupplierLeadController;
use App\Http\Controllers\Api\V1\SupplierLotTransformationController;
use App\Http\Controllers\Api\V1\CompanyReviewController;
use App\Http\Controllers\Api\V1\CompanyVerificationController;
use App\Http\Controllers\Api\V1\ContactController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DemoLoginController;
use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\DisputeController;
use App\Http\Controllers\Api\V1\FavoriteController;
use App\Http\Controllers\Api\V1\FeedController;
use App\Http\Controllers\Api\V1\FleetDriverController;
use App\Http\Controllers\Api\V1\FleetVehicleController;
use App\Http\Controllers\Api\V1\FollowController;
use App\Http\Controllers\Api\V1\LocalMarketController;
use App\Http\Controllers\Api\V1\NearbyController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\NotificationPreferenceController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OrderDocumentController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Api\V1\ReceiptController;
use App\Http\Controllers\Api\V1\ReferralController;
use App\Http\Controllers\Api\V1\ReorderController;
use App\Http\Controllers\Api\V1\RfqController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\SearchSuggestController;
use App\Http\Controllers\Api\V1\SpeciesController;
use App\Http\Controllers\Api\V1\StaffSupportTicketController;
use App\Http\Controllers\Api\V1\SupplierCertificationController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\SupplierOrderController;
use App\Http\Controllers\Api\V1\SupplierOrderFulfilmentController;
use App\Http\Controllers\Api\V1\SupplierProductController;
use App\Http\Controllers\Api\V1\SupplierProductImageController;
use App\Http\Controllers\Api\V1\SupplierQuoteController;
use App\Http\Controllers\Api\V1\SupplierRfqBoardController;
use App\Http\Controllers\Api\V1\SupplierRfqController;
use App\Http\Controllers\Api\V1\SupplierShipmentController;
use App\Http\Controllers\Api\V1\SupportTicketController;
use App\Http\Controllers\Api\V1\TraceabilityController;
use App\Http\Controllers\Api\V1\TradeAssuranceController;
use App\Http\Controllers\Api\V1\TransformationNetworkController;
use App\Http\Controllers\Api\V1\TransformationRequestController;
use App\Http\Controllers\Api\V1\TwoFactorController;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\RecordApiKeyUsage;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Buyer JSON API â€” v1
|--------------------------------------------------------------------------
|
| The transport layer for the React Native buyer app. Every write goes
| through the same domain service the web uses (IntakeService for RFQs,
| QuoteService for quote decisions), so there is no second write path that
| could bypass anti-spam, the verification gate, the state machines or the
| authorisation rules.
|
| v1 covers browse, RFQs, quotes, orders (incl. reorder), Trade Assurance,
| disputes, reviews, documents + receipts, and the supplier/logistics
| fulfilment surfaces below.
|
*/

// Per-API-key rate limiting (API-First plan Task 0.4), additive on top of
// the existing per-endpoint `throttle:api-*` limiters above/below â€” this
// one is keyed by the Sanctum token id (or IP when unauthenticated), not
// by endpoint, so it bounds a single key's total v1 traffic. See
// App\Providers\AppServiceProvider::registerRateLimiters().
//
// RecordApiKeyUsage (API-as-a-product usage metering) rides alongside it,
// additively â€” it never blocks or fails the request (see its own
// doc block), it just increments today's usage row for the token.
// --------------------------------------------------------------------------
// Deprecation signalling (GAPS.md gap 5 â€” mechanism now available)
// --------------------------------------------------------------------------
// `/api/v1` is additive-only; NOTHING is deprecated today. When the first v1
// endpoint (or all of v1) must be sunset, declare the `deprecated` middleware
// on that route/group. It emits RFC 8594 headers: `Deprecation: <HTTP-date>`,
// `Sunset: <HTTP-date>`, `Link: <successor>; rel="successor-version"` and an
// optional `Warning: 299 - "..."`. Params:
//   deprecated:<deprecation-date>,<sunset-date>,<successor-url>,<note>
// all optional, parsed defensively. See docs/api/CONVENTIONS.md.
//
// EXAMPLE â€” a single endpoint superseded by a v2 equivalent (commented out):
//
//   Route::get('products/{slug}', [ProductController::class, 'show'])
//       ->middleware('deprecated:2027-01-01,2027-07-01,https://www.cameroontimberhub.com/api/v2/products/{slug},Use /api/v2/products/{slug}')
//       ->name('products.show');
//
// EXAMPLE â€” the whole v1 group after v2 ships (commented out):
//
//   Route::prefix('v1')->name('api.v1.')
//       ->middleware(['throttle:api-key', \App\Http\Middleware\RecordApiKeyUsage::class,
//           'deprecated:2027-01-01,2027-07-01,https://www.cameroontimberhub.com/api/v2'])
//       ->group(function (): void { /* ... */ });

// AssignRequestId (GAPS.md Â§6) is prepended so the correlation id is set
// before throttle:api-key runs and is available to the standardized error
// envelope for every v1 response (including a 429 from the limiter below).
// It is also on the `web` group (see bootstrap/app.php) for admin-action
// correlation.
Route::prefix('v1')->name('api.v1.')->middleware([AssignRequestId::class, 'throttle:api-key', RecordApiKeyUsage::class])->group(function (): void {

    /* ------------------------------------------------------------- auth */

    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('register', [AuthController::class, 'register'])
            ->middleware('throttle:api-register')->name('register');

        Route::post('login', [AuthController::class, 'login'])
            ->middleware('throttle:api-login')->name('login');

        // One-click demo logins (mobile mirror of the web `/demo-login`
        // flow) â€” see DemoLoginController's docblock. Public on purpose
        // (that's the point), gated by the same DemoLoginsEnabled Pennant
        // flag and a dedicated throttle, same as the web route.
        Route::get('demo-personas', [DemoLoginController::class, 'personas'])
            ->name('demo-personas');

        Route::post('demo-login/{persona}', [DemoLoginController::class, 'login'])
            ->middleware('throttle:demo-login')->name('demo-login');

        // Blueprint Â§39 mobile 2FA: second half of a login AuthController
        // paused for a confirmed 2FA account. Public (no bearer token yet â€”
        // that's the point), but rate-limited hard against brute force.
        Route::post('two-factor/challenge', [TwoFactorController::class, 'challenge'])
            ->middleware('throttle:api-2fa-challenge')->name('two-factor.challenge');

        // Forgot/reset password â€” JSON counterpart of the web session+redirect
        // flow (PasswordResetLinkController / NewPasswordController), public
        // by necessity (the caller has no token yet). `api-forgot-password`
        // mirrors `api-register`'s per-IP shape so this can't become an
        // email-bombing vector.
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])
            ->middleware('throttle:api-forgot-password')->name('forgot-password');

        Route::post('reset-password', [AuthController::class, 'resetPassword'])
            ->middleware('throttle:api-forgot-password')->name('reset-password');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('logout', [AuthController::class, 'logout'])->name('logout');
            Route::get('me', [AuthController::class, 'me'])->name('me');
            Route::patch('me', [AuthController::class, 'updateMe'])->name('me.update');
            // Personal-data export (own data only) â€” see ExportAccountData.
            Route::get('me/export', \App\Http\Controllers\Api\V1\AccountExportController::class)
                ->middleware('throttle:5,1')->name('me.export');
            Route::post('me/email', [AuthController::class, 'requestEmailChange'])
                ->middleware(['throttle:5,1', 'demo.protect:Demo accounts cannot change their email.'])->name('me.email.request');
            Route::post('me/avatar', [AuthController::class, 'updateAvatar'])
                ->middleware('throttle:api-upload')->name('me.avatar.update');
            Route::delete('me/avatar', [AuthController::class, 'destroyAvatar'])
                ->middleware('throttle:api-upload')->name('me.avatar.destroy');
            // In-app account deletion (App Store / Play requirement) â€” see
            // AccountDeletionController / Actions\Account\DeleteAccount.
            Route::delete('me', [\App\Http\Controllers\Api\V1\AccountDeletionController::class, 'destroy'])
                ->middleware(['throttle:5,1', 'demo.protect:Demo accounts cannot be deleted.'])->name('me.destroy');
            Route::post('password', [AuthController::class, 'updatePassword'])->middleware('demo.protect:Demo accounts cannot change their password.')->name('password.update');
            Route::post('email/verification-notification', [AuthController::class, 'sendVerificationEmail'])
                ->middleware('throttle:6,1')->name('verification.send');

            // Self-service 2FA management, mobile counterpart of the web
            // Auth\TwoFactorController (see that class's docblock).
            Route::get('two-factor', [TwoFactorController::class, 'show'])->name('two-factor.show');
            Route::post('two-factor/enable', [TwoFactorController::class, 'enable'])->middleware('demo.protect:Demo accounts cannot change two-factor settings.')->name('two-factor.enable');
            Route::post('two-factor/confirm', [TwoFactorController::class, 'confirm'])
                ->middleware(['throttle:two-factor-confirm', 'demo.protect:Demo accounts cannot change two-factor settings.'])->name('two-factor.confirm');
            Route::post('two-factor/disable', [TwoFactorController::class, 'disable'])->middleware('demo.protect:Demo accounts cannot change two-factor settings.')->name('two-factor.disable');
        });
    });

    /* -------------------------------------------------- catalogue (public) */

    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::get('products/{slug}', [ProductController::class, 'show'])->name('products.show');

    Route::get('species', [SpeciesController::class, 'index'])->name('species.index');
    Route::get('species/{slug}', [SpeciesController::class, 'show'])->name('species.show');

    Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
    Route::get('suppliers/{slug}', [SupplierController::class, 'show'])->name('suppliers.show');
    Route::get('companies/{slug}/certifications', [SupplierCertificationController::class, 'index'])->name('companies.certifications');

    // Type-ahead: own 120/min limiter instead of the 60/min anonymous api-key one.
    Route::get('search/suggest', SearchSuggestController::class)
        ->withoutMiddleware('throttle:api-key')
        ->middleware(['throttle:search-suggest', 'cache.headers:public;max_age=60;etag'])
        ->name('search.suggest');
    Route::get('search', SearchController::class)->name('search');

    // Nearest sellers for buyers (public) â€” see NearbyController.
    Route::get('nearby', NearbyController::class)->name('nearby');

    // Local market (Buy Cameroon Wood) â€” public read-only wrapper around
    // DomesticMarketplaceService. A listing IS a Product row; there is no
    // separate local-listing or local-order model, see LocalMarketController.
    Route::prefix('local')->name('local.')->group(function (): void {
        Route::get('listings', [LocalMarketController::class, 'index'])->name('listings.index');
        Route::get('listings/{id}', [LocalMarketController::class, 'show'])->whereNumber('id')->name('listings.show');
        Route::get('yards/{slug}', [LocalMarketController::class, 'yard'])->name('yards.show');
    });

    // Transformation Network â€” public read-only directory + capability
    // match, wrapping Public\TransformationNetworkController's queries.
    // There is no request/accept/decline/quote/job pipeline here.
    Route::prefix('transformation')->name('transformation.')->group(function (): void {
        Route::get('providers', [TransformationNetworkController::class, 'index'])->name('providers.index');
        Route::get('providers/{slug}', [TransformationNetworkController::class, 'show'])->name('providers.show');
        Route::get('match', [TransformationNetworkController::class, 'match'])->name('match');
    });

    // Mobile home-screen feed (Announcements). Public, no auth, always
    // `{"data": [...]}` â€” see AnnouncementController.
    Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');

    // Traceability / certificates (this task) â€” public, no auth, read-only
    // JSON counterpart of the web Timber Passport and certificate-verify
    // pages. See TraceabilityController/CertificateController docblocks.
    Route::get('lots/{lot_number}/passport', [TraceabilityController::class, 'passport'])->name('lots.passport');

    Route::prefix('certificates')->name('certificates.')->group(function (): void {
        Route::get('/', [CertificateController::class, 'index'])->name('index');
        Route::get('{certificate_number}', [CertificateController::class, 'show'])->name('show');
    });

    // Public contact details (config/contact.php essentials) for the app's
    // "Contact us" screen. No auth.
    Route::get('contact', ContactController::class)->name('contact');

    /* ------------------------------------------ staff admin (mobile app) */
    // Own file to keep this block isolated: routes/api_staff_admin.php.
    require __DIR__.'/api_staff_admin.php';

    /* --------------------------------------------- any authenticated user */

    Route::middleware(['auth:sanctum'])->group(function (): void {
        // >>> safety: content reports (own file)
        require __DIR__.'/api_safety_reports.php';
        // <<< safety: content reports
        // >>> safety: user blocking (own file: routes/api_safety_blocks.php)
        require __DIR__.'/api_safety_blocks.php';
        // <<< safety: user blocking

        // Support tickets ("live chat with support") â€” any authenticated user,
        // own tickets only (others' 404). Staff inbox is gated in-controller
        // by the `support.manage` permission (403 otherwise).
        Route::prefix('support/tickets')->name('support.tickets.')->group(function (): void {
            Route::get('/', [SupportTicketController::class, 'index'])->name('index');
            Route::post('/', [SupportTicketController::class, 'store'])
                ->middleware('throttle:api-decision')->name('store');
            Route::get('{reference}', [SupportTicketController::class, 'show'])->name('show');
            Route::post('{reference}/reply', [SupportTicketController::class, 'reply'])
                ->middleware('throttle:api-decision')->name('reply');
        });

        Route::prefix('staff/support/tickets')->name('staff.support.tickets.')->middleware('api.staff.2fa')->group(function (): void {
            Route::get('/', [StaffSupportTicketController::class, 'index'])->name('index');
            Route::get('{reference}', [StaffSupportTicketController::class, 'show'])->name('show');
            Route::post('{reference}/reply', [StaffSupportTicketController::class, 'reply'])
                ->middleware('throttle:api-decision')->name('reply');
        });

        // Home-screen feed, open to all three populations (RBAC foundation
        // â€” buyer/supplier/staff). DashboardController resolves the caller's
        // role the same way UserResource::resolveRole() does and switches
        // shape: a buyer gets the full BuyerDashboard-backed payload; a
        // supplier or staff member gets an honest empty-but-valid payload
        // (200, not 403) until their own dashboards are built â€” see the
        // controller's docblock.
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        // Plain buyer<->supplier messaging (read/post-a-plain-message + inbox +
        // mark-read only â€” see ConversationController's docblock for what is
        // deliberately NOT exposed here yet). Open to ANY authenticated
        // participant, not just buyers: Conversation::scopeForParticipant()
        // resolves membership from the participant row itself (a supplier's
        // company membership counts, minted lazily on first access via
        // MessagingService::participantFor()), so a role gate here would be
        // wrong, not just incomplete â€” a conversation has a buyer side and a
        // supplier side, and both must be able to hold up their end from the
        // app. Authorization is still enforced per-conversation (404, not
        // 403, for a non-participant's id) via MessagingService::find().
        Route::get('conversations', [ConversationController::class, 'index'])->name('conversations.index');

        // Start (or reuse) a thread with a supplier company â€” API counterpart
        // of the web `messages.start` route, same `message-start` budget.
        // Buyer-only: MessagingService::start() always seats the caller as
        // the BUYER side. See ConversationController::store().
        Route::post('conversations', [ConversationController::class, 'store'])
            ->middleware(['api.buyer', 'throttle:message-start'])->name('conversations.store');

        Route::get('conversations/{id}', [ConversationController::class, 'show'])->name('conversations.show');

        Route::get('conversations/{id}/messages', [ConversationController::class, 'messages'])->name('conversations.messages');

        // Same write-throttle budget as the other decision endpoints (quotes
        // accept/decline, dispute reply) â€” see the buyer group below for the
        // shared `api-decision` limiter.
        Route::post('conversations/{id}/messages', [ConversationController::class, 'postMessage'])
            ->middleware('throttle:api-decision')->name('conversations.messages.store');

        Route::post('conversations/{id}/read', [ConversationController::class, 'markRead'])->name('conversations.read');

        // Chat paperclip: the caller's own orders/quotes/RFQs/receipts that
        // involve this thread's counterparty. Read-only.
        Route::get('conversations/{id}/attachables', [\App\Http\Controllers\Api\V1\ConversationAttachablesController::class, 'index'])
            ->name('conversations.attachables');

        /*
         * ---------------------------------------------- in-thread commerce
         *
         * The mobile-app counterpart of the web `chat.*` route group
         * (routes/web.php, "In-thread commerce"). Same any-participant
         * conversation group as above â€” the buyer/supplier split is a
         * property of the thread, decided entirely by ChatCommerceService /
         * OrderLifecycleService / ReorderService, never by middleware here.
         * Every write reuses the SAME throttle bucket the web route for the
         * same action uses.
         */
        Route::post('conversations/{id}/rfq', [ChatCommerceController::class, 'storeRfq'])
            ->middleware('throttle:chat-rfq')->name('conversations.rfq');

        Route::post('conversations/{id}/quotes/{quote}/accept', [ChatCommerceController::class, 'acceptQuote'])
            ->middleware('throttle:chat-decision')->name('conversations.quotes.accept');
        Route::post('conversations/{id}/quotes/{quote}/decline', [ChatCommerceController::class, 'declineQuote'])
            ->middleware('throttle:chat-decision')->name('conversations.quotes.decline');
        Route::post('conversations/{id}/quotes/{quote}/withdraw', [ChatCommerceController::class, 'withdrawQuote'])
            ->middleware('throttle:chat-decision')->name('conversations.quotes.withdraw');
        Route::post('conversations/{id}/quotes/{quote}/counter', [ChatCommerceController::class, 'counter'])
            ->middleware('throttle:chat-decision')->name('conversations.quotes.counter');

        Route::post('conversations/{id}/counter-offers/{offer}/respond', [ChatCommerceController::class, 'respondToCounter'])
            ->middleware('throttle:chat-decision')->name('conversations.counter-offers.respond');

        // Read-only, so no write throttle: the same structured snapshot the
        // web proforma sheet renders as HTML.
        Route::get('conversations/{id}/orders/{order}/proforma', [ChatOrderController::class, 'proformaSheet'])
            ->name('conversations.orders.proforma.show');

        Route::prefix('conversations/{id}/orders/{order}')->name('conversations.orders.')->middleware('throttle:chat-decision')->group(function (): void {
            Route::post('proforma', [ChatOrderController::class, 'proforma'])->name('proforma');
            Route::post('payment-request', [ChatOrderController::class, 'requestPayment'])->name('payment-request');
            Route::post('payment-record', [ChatOrderController::class, 'recordPayment'])->name('payment-record');
            Route::post('confirm', [ChatOrderController::class, 'confirm'])->name('confirm');
            Route::post('production', [ChatOrderController::class, 'startProduction'])->name('production');
            Route::post('ship', [ChatOrderController::class, 'ship'])->name('ship');
            Route::post('tracking', [ChatOrderController::class, 'updateTracking'])->name('tracking');
            Route::post('deliver', [ChatOrderController::class, 'deliver'])->name('deliver');
            Route::post('complete', [ChatOrderController::class, 'complete'])->name('complete');
            Route::post('review', [ChatOrderController::class, 'review'])
                ->middleware('throttle:order-review')->name('review');
        });

        // Uploads get their own tighter bucket â€” same reasoning as the web
        // route: they cost disk, not just rows.
        Route::post('conversations/{id}/orders/{order}/documents', [ChatOrderController::class, 'attachDocuments'])
            ->middleware('throttle:order-upload')->name('conversations.orders.documents');

        // Streams through the SAME participation rule as the web download
        // controller (buyer OR a member of the supplying company), reached
        // via the conversation instead of a signed web link â€” see
        // ChatOrderController::downloadDocument()'s docblock.
        Route::get('conversations/{id}/orders/{order}/documents/{document}/download', [ChatOrderController::class, 'downloadDocument'])
            ->name('conversations.orders.documents.download');

        // Supplier prices a reorder request, keyed by the reorder RFQ rather
        // than an order â€” mirrors `chat.reorder.quote` on the web.
        Route::post('conversations/{id}/reorders/{rfq}/quote', [ChatOrderController::class, 'reorderQuote'])
            ->middleware('throttle:chat-decision')->name('conversations.reorders.quote');

        // Any authenticated user's own notification center (quote received,
        // order status changed, message received, dispute reply). Own
        // `notifications` prefix, deliberately placed right after the
        // conversation group rather than inside it.
        Route::prefix('notifications')->name('notifications.')->group(function (): void {
            Route::get('/', [NotificationController::class, 'index'])->name('index');
            Route::get('unread-count', [NotificationController::class, 'unreadCount'])->name('unread-count');
            Route::post('read-all', [NotificationController::class, 'readAll'])->name('read-all');
            Route::get('preferences', [NotificationPreferenceController::class, 'show'])->name('preferences.show');
            Route::patch('preferences', [NotificationPreferenceController::class, 'update'])->name('preferences.update');
            Route::get('{id}', [NotificationController::class, 'show'])->name('show');
            Route::post('{id}/read', [NotificationController::class, 'read'])->name('read');
        });

        // Favorites â€” a user bookmarking a Product or a Company. Own
        // `favorites` prefix, any-authenticated-user like `notifications`
        // above. GET/POST/DELETE all share this one prefix per the mobile
        // contract (POST/DELETE take the same `{type, id}` body).
        Route::prefix('favorites')->name('favorites.')->group(function (): void {
            Route::get('/', [FavoriteController::class, 'index'])->name('index');
            Route::post('/', [FavoriteController::class, 'store'])->name('store');
            Route::delete('/', [FavoriteController::class, 'destroy'])->name('destroy');
        });

        // Follow â€” a user following a Company or another User. Own
        // `follow`/`following`/`followers` names alongside `feed`, per the
        // mobile contract.
        Route::post('follow', [FollowController::class, 'store'])->name('follow.store');
        Route::delete('follow', [FollowController::class, 'destroy'])->name('follow.destroy');
        Route::get('following', [FollowController::class, 'following'])->name('following.index');
        Route::get('followers', [FollowController::class, 'followers'])->name('followers.index');

        // Supply-chain partners, read-only, derived from completed orders
        // (no invitation flow exists â€” POST is deliberately not routed).
        Route::get('supply-chain/relationships', [\App\Http\Controllers\Api\V1\SupplyChainRelationshipController::class, 'index'])
            ->name('supply-chain.relationships.index');

        // "Things I follow" â€” see FeedController's docblock for exactly
        // what real event sources back this today (published products from
        // followed companies only; Announcements excluded â€” no
        // company/publisher link exists on that model).
        Route::get('feed', [FeedController::class, 'index'])->name('feed.index');

        // Referral programme (mobile "Refer & earn") â€” the signed-in user's
        // code/stats, the people they referred, and their commissions.
        Route::prefix('referrals')->name('referrals.')->group(function (): void {
            Route::get('me', [ReferralController::class, 'me'])->name('me');
            Route::get('earnings', [ReferralController::class, 'earnings'])->name('earnings');
            Route::get('/', [ReferralController::class, 'index'])->name('index');
        });

        // Expo push-token registration for the mobile app â€” own prefix,
        // right after `notifications` for the same reason that group sits
        // where it does (any-authenticated-user, not buyer/supplier-scoped).
        Route::prefix('devices')->name('devices.')->group(function (): void {
            Route::post('/', [DeviceTokenController::class, 'store'])->name('store');
            Route::delete('{token}', [DeviceTokenController::class, 'destroy'])->name('destroy');
        });

        // Transformation Requests â€” the request/accept/decline/quote/job
        // pipeline against the (read-only) Transformation Network directory
        // above. Any authenticated company (buyer/supplier/retailer/...) can
        // send a request; only a verified processor/manufacturer can be the
        // provider on one, enforced in TransformationRequestService::create().
        // Own `transformation/requests` prefix, deliberately distinct from
        // the read-only `transformation` group's routes.
        Route::prefix('transformation/requests')->name('transformation-requests.')->group(function (): void {
            Route::get('/', [TransformationRequestController::class, 'index'])->name('index');
            Route::post('/', [TransformationRequestController::class, 'store'])->middleware('throttle:api-decision')->name('store');
            Route::get('{reference}', [TransformationRequestController::class, 'show'])->name('show');
            Route::post('{reference}/accept', [TransformationRequestController::class, 'accept'])->middleware('throttle:api-decision')->name('accept');
            Route::post('{reference}/decline', [TransformationRequestController::class, 'decline'])->middleware('throttle:api-decision')->name('decline');
            Route::post('{reference}/quote', [TransformationRequestController::class, 'quote'])->middleware('throttle:api-decision')->name('quote');
            Route::post('{reference}/start', [TransformationRequestController::class, 'startJob'])->middleware('throttle:api-decision')->name('start');
            Route::post('{reference}/complete', [TransformationRequestController::class, 'completeJob'])->middleware('throttle:api-decision')->name('complete');
            Route::post('{reference}/accept-quote', [TransformationRequestController::class, 'acceptQuote'])->middleware('throttle:api-decision')->name('accept-quote');
            Route::post('{reference}/decline-quote', [TransformationRequestController::class, 'declineQuote'])->middleware('throttle:api-decision')->name('decline-quote');
            Route::post('{reference}/cancel', [TransformationRequestController::class, 'cancel'])->middleware('throttle:api-decision')->name('cancel');
        });
    });

    /* ------------------------------------------------- buyer (authenticated) */

    Route::middleware(['auth:sanctum', 'api.buyer'])->group(function (): void {
        Route::get('rfqs', [RfqController::class, 'index'])->name('rfqs.index');

        Route::post('rfqs', [RfqController::class, 'store'])
            ->middleware('throttle:api-rfq')->name('rfqs.store');

        Route::get('rfqs/{reference}', [RfqController::class, 'show'])->name('rfqs.show');

        // The buyer's only self-service lever on an RFQ stuck behind the email
        // verification gate. Rate-limited on its own budget: it costs an
        // outbound mail, and a resend loop must not be able to use someone's
        // inbox as a hose.
        Route::post('rfqs/{reference}/resend-verification', [RfqController::class, 'resendVerification'])
            ->middleware('throttle:api-rfq-verify')->name('rfqs.resend-verification');

        Route::get('rfqs/{reference}/quotes', [RfqController::class, 'quotes'])->name('rfqs.quotes');

        // Buyer withdraws their own still-open RFQ; routed suppliers are told.
        Route::post('rfqs/{reference}/cancel', [RfqController::class, 'cancel'])
            ->middleware('throttle:api-decision')->name('rfqs.cancel');

        Route::get('quotes/{reference}', [QuoteController::class, 'show'])->name('quotes.show');

        Route::post('quotes/{reference}/accept', [QuoteController::class, 'accept'])
            ->middleware('throttle:api-decision')->name('quotes.accept');

        Route::post('quotes/{reference}/decline', [QuoteController::class, 'decline'])
            ->middleware('throttle:api-decision')->name('quotes.decline');

        // Orders + Trade Assurance (API-First plan Phase 1 Â§4): parity with
        // /account/orders and /account/orders/{order}/trade-assurance. Both
        // read through the same domain code the web uses (ListBuyerOrdersQuery
        // via QueryBus, TradeAssuranceMilestone::confirmByBuyer()) â€” no second
        // write/read path.
        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{reference}', [OrderController::class, 'show'])->name('orders.show');

        // Shipment/checkpoint tracking (Logistics follow-up to Phase 1 Â§4):
        // GetOrderShipmentTrackingQuery via QueryBus, scoped through the same
        // BuyerApiScope::order() boundary as show()/trade-assurance above.
        Route::get('orders/{reference}/shipments', [OrderController::class, 'shipmentTracking'])
            ->name('orders.shipments');
        Route::get('orders/{reference}/shipments/{shipment}/checkpoints/{checkpoint}/photo', [OrderController::class, 'checkpointPhoto'])
            ->whereNumber(['shipment', 'checkpoint'])->name('orders.shipments.checkpoints.photo');

        Route::get('orders/{orderReference}/trade-assurance', [TradeAssuranceController::class, 'show'])
            ->name('orders.trade-assurance.show');

        Route::post('orders/{orderReference}/trade-assurance/milestones/{milestoneId}/confirm', [TradeAssuranceController::class, 'confirmMilestone'])
            ->middleware('throttle:api-decision')->name('orders.trade-assurance.confirm');

        // Dispute Resolution (blueprint Â§64): API counterpart of the web
        // `orders/{order}/disputes` group. See Api\V1\DisputeController's
        // docblock for what is/isn't covered in this first pass (evidence
        // file upload and appeal are deferred).
        Route::get('orders/{orderReference}/disputes', [DisputeController::class, 'index'])
            ->name('orders.disputes.index');

        Route::get('orders/{orderReference}/disputes/{dispute}', [DisputeController::class, 'show'])
            ->name('orders.disputes.show');

        Route::post('orders/{orderReference}/disputes', [DisputeController::class, 'store'])
            ->middleware('throttle:api-decision')->name('orders.disputes.store');

        Route::post('orders/{orderReference}/disputes/{dispute}/reply', [DisputeController::class, 'reply'])
            ->middleware('throttle:api-decision')->name('orders.disputes.reply');

        Route::post('orders/{orderReference}/disputes/{dispute}/evidence', [DisputeController::class, 'evidence'])
            ->middleware('throttle:order-upload')->name('orders.disputes.evidence');

        Route::post('orders/{orderReference}/disputes/{dispute}/appeal', [DisputeController::class, 'appeal'])
            ->middleware('throttle:api-decision')->name('orders.disputes.appeal');

        // The buyer's disputes across every order, newest first.
        Route::get('disputes', [DisputeController::class, 'buyerIndex'])->name('disputes.index');

        // Order documents (proof of delivery, invoice, packing list, ...):
        // stays inside this same buyer-only `orders/{orderReference}/...`
        // family, scoped through the exact BuyerApiScope::order() boundary
        // every other route in this group uses. See
        // OrderDocumentController's docblock for why this deliberately does
        // NOT widen order access to suppliers in this task.
        Route::get('orders/{orderReference}/documents', [OrderDocumentController::class, 'index'])
            ->name('orders.documents.index');

        Route::get('orders/{orderReference}/documents/{document}/download', [OrderDocumentController::class, 'download'])
            ->name('orders.documents.download');

        // Reorder (buyer-initiated only): re-enters the audited RFQ -> triage
        // -> quote -> accept path via ReorderService, never clones the order
        // directly. Same buyer-owns-the-order boundary as every route above,
        // via BuyerApiScope::order(). See ReorderController's docblock for the
        // eligibility-is-always-200 and idempotency decisions.
        Route::get('orders/{orderReference}/reorder', [ReorderController::class, 'eligibility'])
            ->name('orders.reorder.eligibility');

        Route::post('orders/{orderReference}/reorder', [ReorderController::class, 'store'])
            ->middleware('throttle:api-decision')->name('orders.reorder.store');

        // Order review (buyer-initiated only): the buyer's own review of the
        // supplier on a completed order, via CompanyReviewService â€” the same
        // one-per-order rule and `isReviewable()` eligibility the web form
        // already enforces. Same buyer-owns-the-order boundary as every route
        // above, via BuyerApiScope::order(). See CompanyReviewController's
        // docblock for the eligibility-is-always-200 decision.
        Route::get('orders/{orderReference}/review', [CompanyReviewController::class, 'eligibility'])
            ->name('orders.review.eligibility');

        Route::post('orders/{orderReference}/review', [CompanyReviewController::class, 'store'])
            ->middleware('throttle:api-decision')->name('orders.review.store');

        // Receipts (this task): the buyer's own live (non-voided) receipts,
        // read-only, API counterpart of `/account/receipts`. Same
        // buyer-owns-the-underlying-order boundary as everything else in
        // this group, via BuyerApiScope::receipts()/receipt(). See
        // ReceiptController's docblock for why there is no download/PDF
        // route alongside these two.
        Route::get('receipts', [ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('receipts/{receiptNumber}', [ReceiptController::class, 'show'])->name('receipts.show');
    });

    /* ----------------------------------------------- supplier (authenticated) */

    Route::middleware(['auth:sanctum', 'api.supplier'])->group(function (): void {
        // A supplier's own company's compliance documents (blueprint's
        // compliance-document flow, API-exposed for the mobile app). See
        // CompanyDocumentController's docblock.
        Route::get('company/documents', [CompanyDocumentController::class, 'index'])
            ->name('company.documents.index');

        Route::post('company/documents', [CompanyDocumentController::class, 'store'])
            ->middleware('throttle:api-upload')->name('company.documents.store');

        Route::get('company/documents/{document}/download', [CompanyDocumentController::class, 'download'])
            ->name('company.documents.download');

        // Seller/carrier parity block for the Expo app (BC5-BC9): own file.
        require __DIR__.'/api_seller_parity.php';

        // The caller's own company's verification status (this task) â€” API
        // counterpart of the exporter panel's VerificationStatusWidget.
        Route::get('company/verification', CompanyVerificationController::class)
            ->name('company.verification');

        Route::post('company/verification/submit', [CompanyVerificationController::class, 'submit'])
            ->middleware('throttle:api-rfq')->name('company.verification.submit');

        // The caller's own company profile (this task) â€” API counterpart of
        // the exporter panel's "Edit company" form. Siblings of
        // `company/verification` above, same middleware.
        Route::get('company', [CompanyProfileController::class, 'show'])
            ->name('company.show');
        Route::patch('company', [CompanyProfileController::class, 'update'])
            ->middleware('throttle:api-decision')->name('company.update');
        Route::post('company/images/{field}', [CompanyProfileController::class, 'uploadImage'])
            ->whereIn('field', ['logo', 'cover'])
            ->middleware('throttle:api-upload')->name('company.images.upload');

        // The caller's own company onboarding checklist (this task) â€” API
        // counterpart of the exporter panel's OnboardingChecklist page.
        Route::get('company/onboarding', [CompanyOnboardingController::class, 'index'])
            ->name('company.onboarding');

        // Read-only plan/subscription status (exporter SubscriptionStatus page).
        Route::get('company/subscription', CompanySubscriptionController::class)
            ->name('company.subscription');

        // RFQ inbox (this task): RFQs routed to the caller's company. Lives
        // under a `supplier/` sub-prefix â€” NOT bare `rfqs`/`orders` â€” so it
        // never collides with the buyer group's identically-named routes at
        // `v1/rfqs`/`v1/orders` above (both groups share the `v1` prefix;
        // Laravel resolves routes by URI+method first and would silently
        // always match the buyer route otherwise, regardless of middleware).
        // See SupplierRfqController's docblock for what stands in for a
        // dedicated Filament "RFQ inbox" resource on the web today.
        Route::prefix('supplier')->name('supplier.')->group(function (): void {
            Route::get('rfqs', [SupplierRfqController::class, 'index'])->name('rfqs.index');
            Route::get('rfqs/{reference}', [SupplierRfqController::class, 'show'])->name('rfqs.show');

            // Open buyer requests board: approved RFQs matching the caller's
            // company that are not routed to it yet (buyer contact hidden).
            // express-interest self-routes so the supplier can quote.
            Route::get('rfq-board', [SupplierRfqBoardController::class, 'index'])->name('rfq-board.index');
            Route::post('rfq-board/{reference}/express-interest', [SupplierRfqBoardController::class, 'expressInterest'])
                ->middleware('throttle:api-decision')->name('rfq-board.express-interest');

            // Quote submission (this task): wraps QuoteService::open()/submit(),
            // the exact same write path the exporter "Create Quote" form uses.
            Route::post('rfqs/{reference}/quote', [SupplierQuoteController::class, 'store'])
                ->middleware('throttle:api-decision')->name('rfqs.quote.store');

            // The supplier's own submitted quotes across all RFQs (this
            // task) â€” distinct from the buyer-scoped
            // GET /rfqs/{reference}/quotes above.
            Route::get('quotes', [SupplierQuoteController::class, 'index'])->name('quotes.index');
            Route::get('quotes/{reference}', [SupplierQuoteController::class, 'show'])->name('quotes.show');
            Route::post('quotes/{reference}/withdraw', [SupplierQuoteController::class, 'withdraw'])
                ->middleware('throttle:api-decision')->name('quotes.withdraw');

            // The supplier's own sales orders (this task): orders where the
            // caller's company is the SUPPLIER side. See SupplierOrderController.
            Route::get('orders', [SupplierOrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{reference}', [SupplierOrderController::class, 'show'])->name('orders.show');

            // Documents + shipments for the supplier's own order â€” same
            // resources as the buyer's `orders/{orderReference}/documents`
            // and `orders/{reference}/shipments`, scoped to the supplying
            // company (another company's reference 404s).
            Route::get('orders/{reference}/documents', [SupplierOrderController::class, 'documents'])->name('orders.documents.index');
            Route::get('orders/{reference}/documents/{document}/download', [SupplierOrderController::class, 'downloadDocument'])
                ->name('orders.documents.download');
            Route::get('orders/{reference}/shipments', [SupplierOrderController::class, 'shipments'])->name('orders.shipments');

            // Fulfilment by order reference (no conversation id needed): an
            // accepted quote does NOT guarantee a chat thread, so these
            // delegate to OrderLifecycleService when the order has one and to
            // the exporter Orders-table path (OrderService / CommandBus) when
            // it does not. See SupplierOrderFulfilmentController.
            Route::middleware('throttle:api-decision')->group(function (): void {
                Route::post('orders/{reference}/confirm', [SupplierOrderFulfilmentController::class, 'confirm'])->name('orders.confirm');
                Route::post('orders/{reference}/production', [SupplierOrderFulfilmentController::class, 'startProduction'])->name('orders.production');
                Route::post('orders/{reference}/ship', [SupplierOrderFulfilmentController::class, 'ship'])->name('orders.ship');
                Route::post('orders/{reference}/tracking', [SupplierOrderFulfilmentController::class, 'updateTracking'])->name('orders.tracking');
                Route::post('orders/{reference}/deliver', [SupplierOrderFulfilmentController::class, 'deliver'])->name('orders.deliver');
                // Off-platform payment + cancel, same threaded/threadless split.
                Route::post('orders/{reference}/payments', [SupplierOrderFulfilmentController::class, 'recordPayment'])->name('orders.payments.store');
                Route::post('orders/{reference}/cancel', [SupplierOrderFulfilmentController::class, 'cancel'])->name('orders.cancel');
            });
            Route::post('orders/{reference}/documents', [SupplierOrderFulfilmentController::class, 'attachDocuments'])
                ->middleware('throttle:api-upload')->name('orders.documents.store');

            // Lead pipeline (SupplierLeadController): list/view/update only, like the exporter LeadResource.
            Route::get('leads', [SupplierLeadController::class, 'index'])->name('leads.index');
            Route::get('leads/{lead}', [SupplierLeadController::class, 'show'])->whereNumber('lead')->name('leads.show');
            Route::patch('leads/{lead}', [SupplierLeadController::class, 'update'])
                ->whereNumber('lead')->middleware('throttle:api-decision')->name('leads.update');

            // Declared capacities (SupplierCapacityController), exporter CapacityResource counterpart.
            Route::get('capacities', [SupplierCapacityController::class, 'index'])->name('capacities.index');
            Route::post('capacities', [SupplierCapacityController::class, 'store'])
                ->middleware('throttle:api-product-write')->name('capacities.store');
            Route::get('capacities/{capacity}', [SupplierCapacityController::class, 'show'])->whereNumber('capacity')->name('capacities.show');
            Route::patch('capacities/{capacity}', [SupplierCapacityController::class, 'update'])
                ->whereNumber('capacity')->middleware('throttle:api-decision')->name('capacities.update');
            Route::delete('capacities/{capacity}', [SupplierCapacityController::class, 'destroy'])
                ->whereNumber('capacity')->middleware('throttle:api-decision')->name('capacities.destroy');

            // Read-only processor mass-balance ledger (SupplierLotTransformationController).
            Route::get('lot-transformations', [SupplierLotTransformationController::class, 'index'])->name('lot-transformations.index');
            Route::get('lot-transformations/{transformation}', [SupplierLotTransformationController::class, 'show'])
                ->whereNumber('transformation')->name('lot-transformations.show');

            // Product management (this task): full CRUD + submit-for-publish
            // over the caller's own company's catalogue listings, API
            // counterpart of `Filament\Exporter\Resources\Products\ProductResource`
            // â€” see SupplierProductController's docblock. `options` must be
            // registered before `{product}` so it is never swallowed by the
            // wildcard show route.
            Route::get('products/options', [SupplierProductController::class, 'options'])->name('products.options');
            Route::get('products', [SupplierProductController::class, 'index'])->name('products.index');
            Route::post('products', [SupplierProductController::class, 'store'])
                ->middleware('throttle:api-product-write')->name('products.store');
            Route::get('products/{product}', [SupplierProductController::class, 'show'])->name('products.show');
            Route::patch('products/{product}', [SupplierProductController::class, 'update'])
                ->middleware('throttle:api-decision')->name('products.update');
            Route::post('products/{product}/submit', [SupplierProductController::class, 'submit'])
                ->middleware('throttle:api-decision')->name('products.submit');
            Route::delete('products/{product}', [SupplierProductController::class, 'destroy'])
                ->middleware('throttle:api-decision')->name('products.destroy');

            // Product photo upload (this task): mirrors the ONE real image
            // field the web form has (`primary_image_path`), plus
            // delete/reorder over the existing primary image and
            // product_images rows â€” see SupplierProductImageController.
            Route::post('products/{product}/images', [SupplierProductImageController::class, 'store'])
                ->middleware('throttle:api-upload')->name('products.images.store');
            // `order` before `{image}` so the static segment wins.
            Route::patch('products/{product}/images/order', [SupplierProductImageController::class, 'reorder'])
                ->middleware('throttle:api-decision')->name('products.images.order');
            Route::patch('products/{product}/images/reorder', [SupplierProductImageController::class, 'reorder'])
                ->middleware('throttle:api-decision')->name('products.images.reorder');
            Route::post('products/{product}/images/{image}/primary', [SupplierProductImageController::class, 'primary'])
                ->middleware('throttle:api-decision')->name('products.images.primary');
            Route::delete('products/{product}/images/{image}', [SupplierProductImageController::class, 'destroy'])
                ->middleware('throttle:api-decision')->name('products.images.destroy');

            // Fleet (this task): vehicles + drivers, API counterpart of the
            // exporter panel's Vehicles/Drivers resources. Sits under
            // `api.supplier` like the rest of this group (company membership
            // is the auth boundary), but every action additionally goes
            // through FleetApiScope::ensureEligible() â€” a company that isn't
            // OrganisationType::Logistics (and no logistics_partner member)
            // gets a 403 here, mirroring the web resource's
            // canViewAny/canCreate/canEdit/canDelete gate exactly. See
            // FleetApiScope's docblock.
            Route::prefix('fleet')->name('fleet.')->group(function (): void {
                Route::get('vehicles', [FleetVehicleController::class, 'index'])->name('vehicles.index');
                Route::post('vehicles', [FleetVehicleController::class, 'store'])
                    ->middleware('throttle:api-product-write')->name('vehicles.store');
                Route::get('vehicles/{vehicle}', [FleetVehicleController::class, 'show'])->name('vehicles.show');
                Route::patch('vehicles/{vehicle}', [FleetVehicleController::class, 'update'])
                    ->middleware('throttle:api-decision')->name('vehicles.update');

                Route::get('drivers', [FleetDriverController::class, 'index'])->name('drivers.index');
                Route::post('drivers', [FleetDriverController::class, 'store'])
                    ->middleware('throttle:api-product-write')->name('drivers.store');
                Route::get('drivers/{driver}', [FleetDriverController::class, 'show'])->name('drivers.show');
                Route::patch('drivers/{driver}', [FleetDriverController::class, 'update'])
                    ->middleware('throttle:api-decision')->name('drivers.update');

                // Delete (409 while assigned to an in-transit shipment).
                Route::delete('vehicles/{vehicle}', [FleetVehicleController::class, 'destroy'])
                    ->middleware('throttle:api-decision')->name('vehicles.destroy');
                Route::delete('drivers/{driver}', [FleetDriverController::class, 'destroy'])
                    ->middleware('throttle:api-decision')->name('drivers.destroy');
            });

            /* ---- Logistics: shipments + waybills (SupplierShipmentController) ----
             * Kept as a separate block from the supplier order-action routes
             * (`orders/{reference}/{confirm|...}`) to ease merging. Visibility:
             * member of the carrier company OR the order's supplier company.
             */
            Route::post('orders/{reference}/shipments', [SupplierShipmentController::class, 'storeForOrder'])
                ->middleware('throttle:api-decision')->name('orders.shipments.store');
            Route::get('shipments', [SupplierShipmentController::class, 'index'])->name('shipments.index');
            Route::get('carriers', [SupplierShipmentController::class, 'carriers'])->name('carriers.index');
            Route::get('shipments/{shipment}', [SupplierShipmentController::class, 'show'])
                ->whereNumber('shipment')->name('shipments.show');
            Route::patch('shipments/{shipment}', [SupplierShipmentController::class, 'update'])
                ->whereNumber('shipment')->middleware('throttle:api-decision')->name('shipments.update');
            Route::post('shipments/{shipment}/checkpoints', [SupplierShipmentController::class, 'storeCheckpoint'])
                ->whereNumber('shipment')->middleware('throttle:api-decision')->name('shipments.checkpoints.store');
            Route::get('shipments/{shipment}/checkpoints/{checkpoint}/photo', [SupplierShipmentController::class, 'checkpointPhoto'])
                ->whereNumber(['shipment', 'checkpoint'])->name('shipments.checkpoints.photo');
            // Carrier booking acceptance (owner decision): only for a pending booking request.
            Route::post('shipments/{shipment}/accept', [SupplierShipmentController::class, 'accept'])
                ->whereNumber('shipment')->middleware('throttle:api-decision')->name('shipments.accept');
            Route::post('shipments/{shipment}/decline', [SupplierShipmentController::class, 'decline'])
                ->whereNumber('shipment')->middleware('throttle:api-decision')->name('shipments.decline');
            /* ---- end logistics block ---- */
        });
    });

    /* ------------------------------------------------- agent ingestion */

    // Agent Ingestion Gateway (docs/api/AGENT_INGESTION.md): machine
    // principals (e.g. Hermes) add suppliers/products for staff review.
    // Agent keys are minted with `php artisan agent:create-key`, confined
    // to this prefix by EnforceApiKeyPolicy, and everything they write is
    // hidden (draft + needs_review) until staff approve it in the admin.
    Route::prefix('agent')->name('agent.')
        ->middleware(['auth:sanctum', 'agent.token', 'throttle:api-agent'])
        ->group(function (): void {
            Route::get('reference', AgentReferenceController::class)
                ->middleware('agent.token:agent:read')->name('reference');

            Route::get('suppliers', [AgentSupplierController::class, 'lookup'])
                ->middleware('agent.token:agent:read')->name('suppliers.lookup');
            Route::get('suppliers/{supplier}', [AgentSupplierController::class, 'show'])
                ->whereNumber('supplier')->middleware('agent.token:agent:read')->name('suppliers.show');

            Route::middleware(['agent.token:agent:ingest', 'agent.idempotent'])->group(function (): void {
                Route::post('suppliers/batch', [AgentSupplierController::class, 'batch'])->name('suppliers.batch');
                Route::post('suppliers', [AgentSupplierController::class, 'store'])->name('suppliers.store');
                Route::post('suppliers/{supplier}/products', [AgentProductController::class, 'store'])
                    ->whereNumber('supplier')->name('suppliers.products.store');
                Route::post('suppliers/{supplier}/logo', [AgentSupplierController::class, 'logo'])
                    ->whereNumber('supplier')->name('suppliers.logo');
                Route::post('products/{product}/image', [AgentProductController::class, 'image'])
                    ->whereNumber('product')->name('products.image');
            });
        });

    // Carbon project API (company + public) lives in its own file.
    require __DIR__.'/api_carbon.php';
});
