<?php

use App\Models\Activity;
use App\Settings\GeneralSettings;
use function Livewire\Volt\{mount, state};

state([
    'activities' => Activity::all(),
    'priorities' => [],
    'priority_amount' => app(GeneralSettings::class)->priority_count - 1,
    'show_activity_overview' => app(GeneralSettings::class)->show_activity_overview,
    'searchable_priority_selects' => app(GeneralSettings::class)->searchable_priority_selects,
    'price_suffix' => app(GeneralSettings::class)->price_suffix,
    'code' => session('code'),
]);

$clearAnswerError = fn(int $priority) => $this->resetErrorBag("priorities.$priority");

$save = function () {
    $this->resetErrorBag();
    $indices = range(0, $this->priority_amount);
    foreach ($indices as $index) {
        if (!isset($this->priorities[$index]) || $this->priorities[$index] === null || $this->priorities[$index] === '') {
            $this->addError("priorities.$index", 'Bitte wähle eine Aktivität.');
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
                    'Jede Priorität muss unterschiedlich sein.'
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
});

?>

<div>
    <x-card class="border-primary border" shadow>
        <p>
            Sie haben sich erfolgreich mit dem Code <strong>{{ $code }}</strong> angemeldet.
        </p>
    </x-card>
    @if($show_activity_overview)
        <x-menu-separator/>
        <p class="text-xl font-bold mb-3">Aktivitäten</p>
        <div class="flex flex-col gap-3">
            @foreach($activities as $activity)
                <x-card shadow>
                    <div class="flex flex-row justify-between text-lg font-semibold">
                        <p>{{ $activity->name }}</p>
                        <p>
                            ≈ {{ number_format($activity->base_price) }}{{ $price_suffix }}
                        </p>
                    </div>
                    @if($activity->description)
                        <x-menu-separator/>
                        <p>{{ $activity->description }}</p>
                    @endif
                    @if($activity->info_file)
                        <x-menu-separator/>
                        <div class="flex flex-row items-center gap-1">
                            <x-icon name="o-arrow-top-right-on-square" />
                            <a target="_blank" class="underline text-sm" href="/storage/{{ $activity->info_file }}">Info-PDF ansehen</a>
                        </div>
                    @endif
                </x-card>
            @endforeach
        </div>
    @endif
    <x-menu-separator/>
    <p class="text-xl font-bold mb-4">Prioritäten</p>
    <x-form wire:submit="save">
        @foreach(range(0, $this->priority_amount) as $i)
            @if($searchable_priority_selects)
                <x-choices-offline
                    :options="$activities"
                    placeholder="Wähle eine Aktivität"
                    label="Priorität {{ $i + 1 }}"
                    option-value="id"
                    option-label="name"
                    wire:model="priorities.{{ $i }}"
                    @change-selection="$wire.clearAnswerError({{ $i }})"
                    searchable
                    single
                    no-result-text="Keine Aktivitäten gefunden."
                />
            @else
                <x-select
                    :options="$activities"
                    placeholder="Wähle eine Aktivität"
                    label="Priorität {{ $i + 1 }}"
                    option-value="id"
                    option-label="name"
                    wire:model="priorities.{{ $i }}"
                    wire:change="clearAnswerError({{ $i }})"
                />
            @endif
        @endforeach
        <x-slot:actions>
            <x-button icon="o-arrow-right" label="Weiter" class="btn-primary" type="submit" spinner="save"/>
        </x-slot:actions>
    </x-form>
</div>
