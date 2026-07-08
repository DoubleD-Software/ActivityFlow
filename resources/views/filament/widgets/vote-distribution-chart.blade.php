@php
    $heading = $this->getHeading();
    $description = $this->getDescription();
    $rows = $this->getVoteListRows();
    $total = $this->getVoteListTotal();
@endphp

<x-filament-widgets::widget
    class="fi-wi-chart"
    x-data="{
        display: window.localStorage.getItem('activityStatsDisplay') || 'chart',
        init() {
            window.addEventListener('activity-stats-display-changed', (event) => {
                this.display = event.detail;
            });
        },
    }"
>
    <x-filament::section
        :description="$description"
        :heading="$heading"
    >
        <div x-show="display === 'chart'">
            <div
                x-load
                x-load-src="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc('chart', 'filament/widgets') }}"
                wire:ignore
                data-chart-type="doughnut"
                x-data="chart({
                            cachedData: @js($this->getCachedData()),
                            options: null,
                            type: 'doughnut',
                        })"
                class="fi-wi-chart-canvas-ctn"
            >
                <canvas
                    x-ref="canvas"
                    style="width: 100%;"
                ></canvas>

                <span
                    x-ref="backgroundColorElement"
                    class="fi-wi-chart-bg-color"
                ></span>

                <span
                    x-ref="borderColorElement"
                    class="fi-wi-chart-border-color"
                ></span>

                <span
                    x-ref="gridColorElement"
                    class="fi-wi-chart-grid-color"
                ></span>

                <span
                    x-ref="textColorElement"
                    class="fi-wi-chart-text-color"
                ></span>
            </div>
        </div>

        <div x-show="display === 'list'" x-cloak class="fi-wi-chart-canvas-ctn overflow-hidden">
            <div class="h-full w-full overflow-y-auto pr-1">
                <div class="divide-y divide-gray-200 dark:divide-white/10">
                    @foreach ($rows as $row)
                        <div class="flex items-center gap-3 px-3 py-2">
                            <span
                                class="h-3 w-3 shrink-0 rounded-full"
                                style="background-color: {{ $row['color'] }}"
                            ></span>
                            <span class="min-w-0 flex-1 truncate text-sm font-medium text-gray-950 dark:text-white">
                                {{ $row['label'] }}
                            </span>
                            <span class="shrink-0 text-sm font-semibold tabular-nums text-gray-950 dark:text-white">
                                {{ $row['count'] }}
                            </span>
                            @if ($total > 0)
                                <span class="w-12 shrink-0 text-right text-sm tabular-nums text-gray-500 dark:text-gray-400">
                                    {{ number_format(($row['count'] / $total) * 100, 0) }}%
                                </span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
