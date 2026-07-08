<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasVoteListDisplay;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class FinalDistributionChart extends ChartWidget
{
    use HasVoteListDisplay;

    protected ?string $pollingInterval = null;

    protected string $view = 'filament.widgets.vote-distribution-chart';

    public function getHeading(): ?string
    {
        return 'Final distribution';
    }

    protected function getData(): array
    {
        $rows = DB::table('voters')
            ->join('voter_priorities', 'voter_priorities.id', '=', 'voters.priority_id')
            ->join('activities', 'activities.id', '=', 'voter_priorities.activity_id')
            ->select('activities.id', 'activities.name', DB::raw('count(*) as cnt'))
            ->groupBy('activities.id', 'activities.name')
            ->orderBy('activities.name')
            ->get();

        if ($rows->isEmpty()) {
            return [
                'datasets' => [[
                    'data' => [1],
                    'backgroundColor' => ['#9CA3AF'],
                    'borderWidth' => 0,
                ]],
                'labels' => ['Not distributed yet'],
            ];
        }

        $labels = $rows->pluck('name')->all();
        $data = $rows->pluck('cnt')->map(fn ($v) => (int) $v)->all();
        $colors = $rows->pluck('id')->map(
            fn ($id) => $this->colorForId((int) $id)
        )->all();

        return [
            'datasets' => [[
                'data' => $data,
                'backgroundColor' => $colors,
                'borderWidth' => 0,
            ]],
            'labels' => $labels,
        ];
    }

    protected function colorForId(int $id): string
    {
        $hue = crc32($id) % 360;
        return "hsl($hue, 70%, 50%)";
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
