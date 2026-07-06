<?php

use App\Models\Activity;
use App\Settings\ContentSettings;
use App\Settings\GeneralSettings;
use App\Support\Translations;
use function Livewire\Volt\{mount, state};

$priorityCount = app(GeneralSettings::class)->priority_count;

state([
    'activities' => Activity::all(),
    'priorities' => array_fill(0, $priorityCount, null),
    'priority_amount' => $priorityCount - 1,
    'show_activity_overview' => app(GeneralSettings::class)->show_activity_overview,
    'searchable_priority_selects' => app(GeneralSettings::class)->searchable_priority_selects,
    'price_suffix' => app(GeneralSettings::class)->price_suffix,
    'phase_1_price' => app(GeneralSettings::class)->phase_1_price,
    'code' => session('code'),
    'show_activity_prices' => false,
    'info_file' => app(ContentSettings::class)->info_file,
]);

$clearAnswerError = fn(int $priority) => $this->resetErrorBag("priorities.$priority");

$save = function () {
    $this->resetErrorBag();
    $indices = range(0, $this->priority_amount);
    foreach ($indices as $index) {
        if (!isset($this->priorities[$index]) || $this->priorities[$index] === null || $this->priorities[$index] === '') {
            $this->addError("priorities.$index", Translations::get('selection.activity_required'));
        }
    }
    if ($this->getErrorBag()->isNotEmpty()) {
        return;
    }
    $valueToIndices = [];
    foreach ($indices as $index) {
        $value = $this->priorities[$index];
        $valueToIndices[$value][] = $index;
    }
    $hasDuplicates = false;
    foreach ($valueToIndices as $dupIndices) {
        if (count($dupIndices) > 1) {
            $hasDuplicates = true;
            foreach ($dupIndices as $idx) {
                $this->addError(
                    "priorities.$idx",
                    Translations::get('selection.priority_duplicate')
                );
            }
        }
    }
    if ($hasDuplicates) {
        return;
    }
    $selectedIds = array_map(
        fn($index) => $this->priorities[$index],
        $indices
    );
    session()->put('priorities', $selectedIds);
    $hasAnyFields = Activity::whereIn('id', $selectedIds)
        ->whereHas('fields')
        ->exists();
    if ($hasAnyFields) {
        return redirect()->route('flow.fields');
    }
    return redirect()->route('flow.terms');
};

mount(function () {
    session()->remove('priorities');
    session()->remove('activity_answers');
    $this->show_activity_prices = $this->activities->contains(fn($activity) => (float)$activity->base_price > 0);
});

?>

<div>
    <x-flow-progress step="selection"/>

    <x-card class="border-primary border" shadow>
        <p>
            {{ Translations::get('selection.logged_in', ['code' => $code]) }}
        </p>
    </x-card>
    @if($phase_1_price > 0)
        <x-card shadow class="mt-3">
            <div class="flex flex-row justify-between text-lg font-semibold">
                <p>{{ Translations::get('common.event_price') }}</p>
                <p>{{ number_format($phase_1_price) }} {{ $price_suffix }}</p>
            </div>
        </x-card>
    @endif
    @if($info_file)
        <x-card shadow class="mt-3">
            <div class="flex flex-row justify-between text-lg font-semibold">
                <p>{{ Translations::get('selection.info_file_label') }}</p>
                <div class="flex flex-row items-center gap-1">
                    <x-icon name="o-arrow-top-right-on-square"/>
                    <a target="_blank" class="underline text-sm"
                       href="/storage/{{ $info_file }}">{{ Translations::get('selection.info_file') }}</a>
                </div>
            </div>
        </x-card>
    @endif
    @if($show_activity_overview)
        <x-menu-separator/>
        <p class="text-xl font-bold mb-3">{{ Translations::get('selection.activities_heading') }}</p>
        <div class="flex flex-col gap-3">
            @foreach($activities as $activity)
                <x-card shadow>
                    <div class="flex flex-row justify-between text-lg font-semibold">
                        <p>{{ $activity->name }}</p>
                        @if($show_activity_prices)
                            <p>
                                ≈ {{ number_format($activity->base_price) }}{{ $price_suffix }}
                            </p>
                        @endif
                    </div>
                    @if($activity->description)
                        <x-menu-separator/>
                        <p>{{ $activity->description }}</p>
                    @endif
                    @if($activity->info_file)
                        <x-menu-separator/>
                        <div class="flex flex-row items-center gap-1">
                            <x-icon name="o-arrow-top-right-on-square"/>
                            <a target="_blank" class="underline text-sm"
                               href="/storage/{{ $activity->info_file }}">{{ Translations::get('selection.info_file') }}</a>
                        </div>
                    @endif
                </x-card>
            @endforeach
        </div>
    @endif
    <x-menu-separator/>
    <p class="text-xl font-bold mb-4">{{ Translations::get('selection.priorities_heading') }}</p>
    <x-form wire:submit="save">
        @foreach(range(0, $this->priority_amount) as $i)
            @if($searchable_priority_selects)
                <x-choices-offline
                    :options="$activities"
                    placeholder="{{ Translations::get('selection.choose_activity') }}"
                    label="{{ Translations::get('selection.priority_label', ['number' => $i + 1]) }}"
                    option-value="id"
                    option-label="name"
                    wire:model.live="priorities.{{ $i }}"
                    @change-selection="$wire.set('priorities.{{ $i }}', $event.detail.value); $wire.clearAnswerError({{ $i }})"
                    searchable
                    single
                    no-result-text="{{ Translations::get('selection.no_activities_found') }}"
                />
            @else
                <x-select
                    :options="$activities"
                    placeholder="{{ Translations::get('selection.choose_activity') }}"
                    label="{{ Translations::get('selection.priority_label', ['number' => $i + 1]) }}"
                    option-value="id"
                    option-label="name"
                    wire:model="priorities.{{ $i }}"
                    wire:change="clearAnswerError({{ $i }})"
                />
            @endif
        @endforeach
        <x-slot:actions>
            <x-button icon="o-arrow-right" label="{{ Translations::get('common.next') }}" class="btn-primary"
                      type="submit" spinner="save"/>
        </x-slot:actions>
    </x-form>
</div>
