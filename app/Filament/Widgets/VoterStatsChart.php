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
        $voted = Voter::whereNotNull('voted_at')->count();
        $notVoted = Voter::whereNull('voted_at')->count();
        return [
            'datasets' => [
                [
                    'data' => [
                        $notVoted,
                        $voted,
                    ],
                    'backgroundColor' => [
                        '#f87171',
                        '#60a5fa',
                    ],
                    'borderWidth' => 0,
                ],
            ],
            'labels' => ['Not voted', 'Voted'],
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
