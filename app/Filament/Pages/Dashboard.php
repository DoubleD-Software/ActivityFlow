<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\ActivityStatsChart;
use App\Filament\Widgets\ConsentPaymentChart;
use App\Filament\Widgets\FinalDistributionChart;
use App\Filament\Widgets\StatsOverview;
use App\Filament\Widgets\VoterStatsChart;
use App\Settings\GeneralSettings;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;

class Dashboard extends BaseDashboard
{
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make($this->getColumns())
                    ->schema(fn (): array => $this->getWidgetsSchemaComponents(
                        $this->getOverviewWidgets()
                    )),
                Grid::make([
                    'default' => 2,
                ])->schema([
                        Text::make('General statistics')
                            ->size('lg')
                            ->color('secondary')
                            ->weight('bold'),
                        View::make('filament.dashboard.statistic-display-toggle'),
                    ]),
                Grid::make($this->getColumns())
                    ->schema(fn (): array => $this->getWidgetsSchemaComponents(
                        $this->getGeneralStatisticsWidgets()
                    )),
                Text::make('Priority statistics')
                    ->size('lg')
                    ->color('secondary')
                    ->weight('bold'),
                Grid::make($this->getColumns())
                    ->schema(fn (): array => $this->getWidgetsSchemaComponents(
                        $this->getVoterStatisticsWidgets()
                    )),
            ]);
    }

    protected function getOverviewWidgets(): array
    {
        return [
            StatsOverview::make(),
        ];
    }

    protected function getVoterStatisticsWidgets(): array
    {
        return [
            ...collect(range(0, app(GeneralSettings::class)->priority_count - 1))
                ->map(fn (int $priority) => ActivityStatsChart::make([
                    'priority' => $priority,
                ]))
                ->all(),
        ];
    }

    protected function getGeneralStatisticsWidgets(): array
    {
        return [
            FinalDistributionChart::make(),
            VoterStatsChart::make(),
            ConsentPaymentChart::make(),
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
