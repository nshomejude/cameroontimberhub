<?php

namespace App\Filament\Widgets;

use App\Enums\ComplianceCaseStatus;
use App\Models\ComplianceCase;
use App\Models\RiskAssessment;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Compliance Officer Workspace (curated dashboard): a snapshot of the
 * compliance case queue and supplier risk posture, for staff holding
 * compliance.manage (blueprint §88 segregation of duties).
 */
class ComplianceCaseStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('compliance.manage');
    }

    protected function getStats(): array
    {
        $needingReview = ComplianceCase::query()
            ->whereIn('status', [
                ComplianceCaseStatus::NotAssessed->value,
                ComplianceCaseStatus::Incomplete->value,
                ComplianceCaseStatus::UnderReview->value,
            ])
            ->whereNull('closed_at')
            ->count();

        $severe = ComplianceCase::query()
            ->whereIn('status', [
                ComplianceCaseStatus::HighRisk->value,
                ComplianceCaseStatus::RemediationRequired->value,
                ComplianceCaseStatus::Suspended->value,
            ])
            ->whereNull('closed_at')
            ->count();

        $approvedThisMonth = ComplianceCase::query()
            ->where('status', ComplianceCaseStatus::ApprovedForCthWorkflow->value)
            ->whereMonth('closed_at', now()->month)
            ->whereYear('closed_at', now()->year)
            ->count();

        $highRiskCompanies = RiskAssessment::query()
            ->whereIn('id', function ($query): void {
                $query->selectRaw('MAX(id)')
                    ->from('risk_assessments')
                    ->groupBy('company_id');
            })
            ->whereIn('risk_band', ['high', 'critical'])
            ->count();

        return [
            Stat::make('Cases needing review', $needingReview)
                ->description('Not assessed, incomplete, or under review')
                ->color($needingReview > 0 ? 'warning' : 'success'),
            Stat::make('High-severity cases open', $severe)
                ->description('High risk, remediation required, or suspended')
                ->color($severe > 0 ? 'danger' : 'success'),
            Stat::make('Approved this month', $approvedThisMonth)
                ->color('success'),
            Stat::make('Companies at high/critical risk', $highRiskCompanies)
                ->description('By latest risk assessment')
                ->color($highRiskCompanies > 0 ? 'danger' : 'success'),
        ];
    }
}
