<?php

namespace App\Filament\Widgets;

use App\Models\VoterPriority;
use Filament\Widgets\ChartWidget;

class ActivityStatsChart extends ChartWidget
{
    protected ?string $pollingInterval = null;

    public int $priority = 0;

    public function getHeading(): ?string
    {
        return 'Priority ' . ($this->priority + 1);
    }

    protected function getData(): array
    {
        $items = VoterPriority::query()
            ->where('priority', $this->priority)
            ->with('activity:id,name')
            ->get();
        $grouped = $items
            ->groupBy(fn ($vp) => $vp->activity->name)
            ->map(fn ($group) => $group->count());
        $activityIds = $items
            ->groupBy(fn ($vp) => $vp->activity->name)
            ->map(fn ($group) => $group->first()->activity->id);
        $labels = $grouped->keys()->all();
        $data = $grouped->values()->all();
        $colors = collect($activityIds)->map(
            fn ($id) => $this->colorForId($id)
        )->values()->all();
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
