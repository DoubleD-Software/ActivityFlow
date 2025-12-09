<?php

namespace App\Filament\Widgets;

use App\Models\Voter;
use Carbon\CarbonPeriod;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        [$paidChart, $totalPaid]   = $this->buildChartData('paid_at');
        [$votedChart, $totalVoted] = $this->buildChartData('voted_at');
        return [
            Stat::make('Registered voters', Voter::count()),
            Stat::make('Voted voters', $totalVoted)
                ->description('Graph based on last 30 days')
                ->chart($votedChart)
                ->color('primary'),
            Stat::make('Paid voters', $totalPaid)
                ->description('Graph based on last 30 days')
                ->chart($paidChart)
                ->color('success'),
        ];
    }

    protected function buildChartData(string $column): array
    {
        $start = now()->subDays(29)->startOfDay();
        $end = now()->endOfDay();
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
