<?php

namespace App\Filament\Widgets;

use App\Models\Voter;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $totalVoters = Voter::count();

        [$paidChart, $totalPaid] = $this->buildChartData('paid_at');
        [$votedChart, $totalVoted] = $this->buildChartData('voted_at');
        [$consentChart, $totalConsent] = $this->buildChartData('consent_received_at');

        $percentageVoted = $totalVoters > 0 ? ($totalVoted / $totalVoters) * 100 : 0;
        $percentagePaidOfVoted = $totalVoters > 0 ? ($totalPaid / $totalVoters) * 100 : 0;
        $percentageConsent = $totalVoters > 0 ? ($totalConsent / $totalVoters) * 100 : 0;

        return [
            Stat::make('Registered voters', $totalVoters),
            Stat::make('Voted', sprintf('%d (%d%%)', $totalVoted, round($percentageVoted)))
                ->chart($votedChart)
                ->color('primary'),
            Stat::make('Paid', sprintf('%d (%d%%)', $totalPaid, round($percentagePaidOfVoted)))
                ->chart($paidChart)
                ->color('success'),
            Stat::make('Consent', sprintf('%d (%d%%)', $totalConsent, round($percentageConsent)))
                ->chart($consentChart)
                ->color('primary'),
        ];
    }

    protected function buildChartData(string $column): array
    {
        $start = now()->subDays(29)->startOfDay();
        $end = now()->endOfDay();
        $firstDateValue = Voter::whereNotNull($column)->min($column);
        if ($firstDateValue) {
            $firstDate = Carbon::parse($firstDateValue)->startOfDay();
            if ($firstDate->greaterThan($start) && $firstDate->lessThan($end)) {
                $start = $firstDate;
            }
        }
        $perDay = Voter::whereNotNull($column)
            ->whereBetween($column, [$start, $end])
            ->selectRaw('DATE(' . $column . ') as date, COUNT(*) as aggregate')
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('aggregate', 'date');
        $period = CarbonPeriod::create($start, $end);
        $chart = [];
        $cumulative = 0;
        foreach ($period as $date) {
            $cumulative += $perDay[$date->toDateString()] ?? 0;
            $chart[] = $cumulative;
        }
        $total = Voter::whereNotNull($column)->count();
        return [$chart, $total];
    }
}
