@php
    use Filament\Widgets\View\Components\ChartWidgetComponent;
    use Illuminate\View\ComponentAttributeBag;

    $color = $this->getColor();
    $heading = $this->getHeading();
    $description = $this->getDescription();
    $filters = $this->getFilters();
    $isCollapsible = $this->isCollapsible();
    $type = $this->getType();
    $maxHeight = $this->getMaxHeight();
    $hasMaxHeight = filled($maxHeight) && $maxHeight !== '100%';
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
        :collapsible="$isCollapsible"
    >
        @if ($filters || method_exists($this, 'getFiltersSchema'))
            <x-slot name="afterHeader">
                <div class="flex flex-wrap items-center justify-end gap-2">
                    @if ($filters)
                        <x-filament::input.wrapper
                            inline-prefix
                            wire:target="filter"
                            class="fi-wi-chart-filter"
                        >
                            <x-filament::input.select
                                inline-prefix
                                wire:model.live="filter"
                            >
                                @foreach ($filters as $value => $label)
                                    <option value="{{ $value }}">
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    @endif

                    @if (method_exists($this, 'getFiltersSchema'))
                        <x-filament::dropdown
                            placement="bottom-end"
                            shift
                            width="xs"
                            class="fi-wi-chart-filter"
                        >
                            <x-slot name="trigger">
                                {{ $this->getFiltersTriggerAction() }}
                            </x-slot>

                            <div class="fi-wi-chart-filter-content">
                                {{ $this->getFiltersSchema() }}

                                @if (method_exists($this, 'hasDeferredFilters') && $this->hasDeferredFilters())
                                    <div class="fi-wi-chart-filter-content-actions-ctn">
                                        {{ $this->getFiltersApplyAction() }}

                                        {{ $this->getFiltersResetAction() }}
                                    </div>
                                @endif
                            </div>
                        </x-filament::dropdown>
                    @endif
                </div>
            </x-slot>
        @endif

        <div
            x-show="display === 'chart'"
            @if ($pollingInterval = $this->getPollingInterval())
                wire:poll.{{ $pollingInterval }}="updateChartData"
            @endif
        >
            <div
                x-load
                x-load-src="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc('chart', 'filament/widgets') }}"
                wire:ignore
                data-chart-type="{{ $type }}"
                x-data="chart({
                            cachedData: @js($this->getCachedData()),
                            options: @js($this->getOptions()),
                            type: @js($type),
                        })"
                {{
                    (new ComponentAttributeBag)
                        ->color(ChartWidgetComponent::class, $color)
                        ->class([
                            'fi-wi-chart-canvas-ctn',
                            'fi-wi-chart-canvas-ctn-no-aspect-ratio' => $hasMaxHeight,
                        ])
                }}
            >
                <canvas
                    x-ref="canvas"
                    @style([
                        'width: 100%',
                        'height: 100%; max-height: 100%' => ! $hasMaxHeight,
                        ('max-height: ' . e($maxHeight)) => $hasMaxHeight,
                    ])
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
                                <span class="w-12 shrink-0 text-right text-xs tabular-nums text-gray-500 dark:text-gray-400">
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
