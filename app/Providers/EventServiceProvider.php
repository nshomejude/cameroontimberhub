<?php

namespace App\Providers;

use App\Domain\Commerce\Events\PaymentCompleted;
use App\Domain\Compliance\Events\ComplianceCaseOpened;
use App\Domain\Logistics\Events\ShipmentCheckpointRecorded;
use App\Domain\Trade\Events\OrderAwarded;
use App\Listeners\ActivateSubscriptionOnPaymentCompleted;
use App\Listeners\IssueInvoiceOnPaymentCompleted;
use App\Listeners\IssueReceiptOnPaymentCompleted;
use App\Events\BadgeIssued;
use App\Events\BadgeRevoked;
use App\Events\CompanyVerified;
use App\Events\DocumentApproved;
use App\Events\DocumentRejected;
use App\Events\PlanAssigned;
use App\Events\RfqApproved;
use App\Events\RfqRoutedToCompany;
use App\Listeners\DetectLoginAnomaly;
use App\Listeners\NotifyExporterOfRfq;
use App\Listeners\NotifyExporterOfVerification;
use App\Listeners\OpenComplianceCaseOnOrderAwarded;
use App\Listeners\RecordTransactedPriceObservations;
use App\Listeners\RecordLotEventOnShipmentCheckpoint;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /** @var array<class-string, list<class-string>> */
    protected $listen = [
        CompanyVerified::class => [
            NotifyExporterOfVerification::class,
        ],

        // Blueprint §25 login-anomaly detection (detection/alerting only).
        Login::class => [
            DetectLoginAnomaly::class,
            \App\Listeners\ResetDemoStateOnLogin::class,
        ],

        RfqRoutedToCompany::class => [
            NotifyExporterOfRfq::class,
        ],

        // The empty SendBuyerRfqAcknowledgement stub was removed: buyer
        // status emails are sent directly by RfqTriageService::route() /
        // reject() (the paths the admin panel actually uses).
        RfqApproved::class => [],

        // These events are dispatched for future listeners (analytics, webhooks, etc.).
        DocumentApproved::class  => [],
        DocumentRejected::class  => [],
        BadgeIssued::class       => [],
        BadgeRevoked::class      => [],
        PlanAssigned::class      => [],

        // Outbox-relayed domain events (architecture plan, Task 0.2). These
        // are dispatched by App\Jobs\RelayOutboxEventsJob, not synchronously
        // in-request — the listeners below are queued (ShouldQueue).
        OrderAwarded::class => [
            OpenComplianceCaseOnOrderAwarded::class,
            RecordTransactedPriceObservations::class,
        ],
        ShipmentCheckpointRecorded::class => [
            RecordLotEventOnShipmentCheckpoint::class,
        ],
        // Billing engine M1: a completed plan payment (any gateway) activates
        // the company's subscription. Idempotent by payment_id.
        PaymentCompleted::class => [
            ActivateSubscriptionOnPaymentCompleted::class,
            // Billing engine M11: issue the verifiable Receipt for the charge.
            // Idempotent by payment_id; joins the receipt hash-chain.
            IssueReceiptOnPaymentCompleted::class,
            // Billing engine M4: issue the immutable, hash-chained Invoice.
            // Idempotent by payment_id; joins the invoice hash-chain.
            IssueInvoiceOnPaymentCompleted::class,
            // Referral programme: one-time commission on the referred
            // company's FIRST subscription payment. Idempotent by payment_id.
            \App\Listeners\AwardReferralCommissionOnPaymentCompleted::class,
        ],
        // No listener yet — dispatched for future consumers (webhooks,
        // notifications), same pattern as DocumentApproved/BadgeIssued above.
        ComplianceCaseOpened::class => [],
    ];

    /**
     * The framework's own (auto-discovering) EventServiceProvider already
     * wires Registered → SendEmailVerificationNotification; doing it here too
     * would send every new user two verification emails.
     */
    protected function configureEmailVerification(): void {}
}
