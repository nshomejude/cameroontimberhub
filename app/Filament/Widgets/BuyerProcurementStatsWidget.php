<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Enums\RfqStatus;
use App\Models\Order;
use App\Models\Quote;
use App\Models\Rfq;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Buyer Procurement Workspace (curated dashboard): a platform-wide snapshot
 * of the RFQ -> Quote -> Order pipeline, for staff who triage buyer demand
 * (rfqs.triage permission) rather than any single company's own view.
 */
class BuyerProcurementStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('rfqs.triage');
    }

    protected function getStats(): array
    {
        $awaitingTriage = Rfq::verified()
            ->whereIn('status', [RfqStatus::New->value, RfqStatus::InReview->value])
            ->count();

        $openQuotes = Quote::open()->count();

        $awardedThisMonth = Order::query()
            ->whereMonth('awarded_at', now()->month)
            ->whereYear('awarded_at', now()->year)
            ->count();

        $inFlight = Order::query()
            ->whereIn('status', [
                OrderStatus::Confirmed->value,
                OrderStatus::InProduction->value,
                OrderStatus::Shipped->value,
            ])
            ->count();

        return [
            Stat::make('RFQs awaiting triage', $awaitingTriage)
                ->description('Verified requests needing admin action')
                ->color($awaitingTriage > 0 ? 'warning' : 'success'),
            Stat::make('Open quotes', $openQuotes)
                ->description('Awaiting a buyer decision'),
            Stat::make('Orders awarded this month', $awardedThisMonth)
                ->color('success'),
            Stat::make('Orders in flight', $inFlight)
                ->description('Confirmed, in production, or shipped')
                ->color('info'),
        ];
    }
}
