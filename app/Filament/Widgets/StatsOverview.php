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

        [$paidChart, $totalPaid]   = $this->buildChartData('paid_at');
        [$votedChart, $totalVoted] = $this->buildChartData('voted_at');

        $percentageVoted = $totalVoters > 0 ? ($totalVoted / $totalVoters) * 100 : 0;
        $percentagePaidOfVoted = $totalVoted > 0 ? ($totalPaid / $totalVoted) * 100 : 0;

        return [
            Stat::make('Registered voters', $totalVoters),
            Stat::make('Voted voters', sprintf('%d (%d%%)', $totalVoted, round($percentageVoted)))
                ->chart($votedChart)
                ->color('primary'),
            Stat::make('Paid voters', sprintf('%d (%d%%)', $totalPaid, round($percentagePaidOfVoted)))
                ->chart($paidChart)
                ->color('success'),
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
