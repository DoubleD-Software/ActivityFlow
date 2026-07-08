<?php

namespace App\Filament\Widgets\Concerns;

trait HasVoteListDisplay
{
    protected function activityRowsToChartData($rows): array
    {
        return [
            'datasets' => [[
                'data' => $rows->pluck('cnt')->map(fn ($value) => (int) $value)->all(),
                'backgroundColor' => $rows->pluck('id')->map(
                    fn ($id) => $this->colorForId((int) $id)
                )->all(),
                'borderWidth' => 0,
            ]],
            'labels' => $rows->pluck('name')->all(),
        ];
    }

    protected function emptyActivityChartData(string $label): array
    {
        return [
            'datasets' => [[
                'data' => [1],
                'backgroundColor' => ['#9CA3AF'],
                'borderWidth' => 0,
            ]],
            'labels' => [$label],
        ];
    }

    public function getVoteListRows(): array
    {
        $data = $this->getCachedData();
        $labels = $data['labels'] ?? [];
        $dataset = $data['datasets'][0] ?? [];
        $counts = $dataset['data'] ?? [];
        $colors = $dataset['backgroundColor'] ?? [];

        $rows = [];

        $hasOnlyPlaceholder = count($labels) === 1
            && in_array($labels[0] ?? null, ['No votes yet', 'Not distributed yet'], true);

        foreach ($labels as $index => $label) {
            $count = (int) ($counts[$index] ?? 0);

            $rows[] = [
                'label' => (string) $label,
                'count' => $hasOnlyPlaceholder ? 0 : $count,
                'color' => (string) ($colors[$index] ?? '#9CA3AF'),
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['count'] <=> $a['count'] ?: strnatcasecmp($a['label'], $b['label']));

        return $rows;
    }

    public function getVoteListTotal(): int
    {
        return array_sum(array_column($this->getVoteListRows(), 'count'));
    }
}
