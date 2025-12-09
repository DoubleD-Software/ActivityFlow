<?php

namespace App\Filament\Widgets;

use App\Models\Voter;
use Filament\Widgets\ChartWidget;

class VoterStatsChart extends ChartWidget
{
    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Voter distribution';

    protected function getData(): array
    {
        $paid = Voter::whereNotNull('paid_at')->count();
        $voted = Voter::whereNotNull('voted_at')
            ->whereNull('paid_at')
            ->count();
        $notVoted = Voter::whereNull('voted_at')->count();
        return [
            'datasets' => [
                [
                    'data' => [
                        $notVoted,
                        $voted,
                        $paid,
                    ],
                    'backgroundColor' => [
                        '#f87171',
                        '#60a5fa',
                        '#34d399',
                    ],
                    'borderWidth' => 0,
                ],
            ],
            'labels' => ['Not voted', 'Voted', 'Paid'],
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
