<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\StatsOverview;
use App\Filament\Widgets\VoterStatsChart;
use App\Filament\Widgets\ActivityStatsChart;
use App\Models\VoterPriority;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    public function getWidgets(): array
    {
        return [
            StatsOverview::make(),
            VoterStatsChart::make(),
            ...collect([0, 1])
                ->map(fn (int $priority) => ActivityStatsChart::make([
                    'priority' => $priority,
                ]))
                ->all(),
        ];
    }

    public function getColumns(): int| array
    {
        return [
            'default' => 1,
            'md' => 2,
            'xl' => 3,
        ];
    }
}
