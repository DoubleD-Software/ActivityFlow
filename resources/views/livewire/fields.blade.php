<?php

use App\Enums\ActivityFieldType;
use App\Models\Activity;
use App\Settings\GeneralSettings;
use function Livewire\Volt\{mount, state};

$priorityIds = session('priorities', []);
$activities = Activity::with('fields')
    ->whereIn('id', $priorityIds)
    ->get()
    ->sortBy(fn($activity) => array_search($activity->id, $priorityIds))
    ->values();

state([
    'priorities' => $priorityIds,
    'activities' => $activities,
    // answers[activityId][fieldId] = optionIndex (0,1,2, …)
    'answers' => [],
]);

mount(function () use ($priorityIds, $activities) {
    if (count($priorityIds) < app(GeneralSettings::class)->priority_count) {
        return redirect()->route('flow.selection');
    }
    if ($activities->every(fn ($activity) => $activity->fields->isEmpty())) {
        return redirect()->route('flow.terms');
    }
    session()->remove('activity_answers');
});

$clearAnswerError = fn(int $activityId, int $fieldId) => $this->resetErrorBag("answers.$activityId.$fieldId");

$save = function () {
    $this->resetErrorBag();
    foreach ($this->activities as $activity) {
        foreach ($activity->fields as $field) {
            if ($field->type !== ActivityFieldType::Select->value) {
                continue;
            }
            $answerPath = "$activity->id.$field->id";
            $value = data_get($this->answers, $answerPath);
            if ($field->required && ($value === null || $value === '')) {
                $this->addError(
                    "answers.$answerPath",
                    'Bitte wähle eine Option.'
                );
                continue;
            }
            if ($value !== null && $value !== '') {
                $parts = explode(';', $field->options);
                $maxIndex = intdiv(count($parts), 2) - 1;
                if (!is_numeric($value) || $value < 0 || $value > $maxIndex) {
                    $this->addError(
                        "answers.$answerPath",
                        'Ungültige Auswahl.'
                    );
                }
            }
        }
    }
    if ($this->getErrorBag()->isNotEmpty()) {
        return;
    }
    session()->put('activity_answers', $this->answers);
    return redirect()->route('flow.terms');
};

$back = function () {
    return redirect()->route('flow.selection');
};

?>

<div>
    <p class="text-xl font-bold mb-4">Zusätzliche Angaben</p>
    <x-form wire:submit="save" class="flex flex-col gap-1">
        @foreach($activities as $activity)
            @php
                $activityAnswer = $answers[$activity->id] ?? [];
                $totalModifier = 0;
                foreach ($activity->fields as $field) {
                    if ($field->type !== ActivityFieldType::Select->value) {
                        continue;
                    }
                    $selectedIndex = $activityAnswer[$field->id] ?? null;
                    if ($selectedIndex === null || $selectedIndex === '') {
                        continue;
                    }
                    $parts = explode(';', $field->options);
                    $idx = (int) $selectedIndex;
                    $modifier = isset($parts[$idx * 2 + 1]) ? (float) $parts[$idx * 2 + 1] : 0;
                    $totalModifier += $modifier;
                }
                $currentPrice = $activity->base_price + $totalModifier;
            @endphp
            <x-card shadow>
                <div class="flex flex-row justify-between items-center">
                    <p class="text-lg font-semibold">
                        {{ $loop->iteration }}. {{ $activity->name }}
                    </p>
                    <p class="text-lg font-semibold">
                        ≈ {{ number_format($currentPrice) }} €
                    </p>
                </div>
                @if($activity->fields->isEmpty())
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        Diese Aktivität benötigt keine Angaben.
                    </p>
                @else
                    <div class="flex flex-col gap-4">
                        @foreach($activity->fields as $field)
                            @if($field->type === ActivityFieldType::Select->value)
                                @php
                                    $parsedOptions = [];
                                    $parts = explode(';', $field->options);
                                    for ($i = 0; $i < count($parts); $i += 2) {
                                        $label = $parts[$i] ?? null;
                                        $modifier = isset($parts[$i + 1]) ? (float) $parts[$i + 1] : 0;
                                        if ($label === null) {
                                            continue;
                                        }
                                        $labelWithPrice = $label;
                                        if ($modifier != 0) {
                                            $sign = $modifier > 0 ? '+' : '';
                                            $labelWithPrice .= ' (' . $sign . number_format($modifier) . ' €)';
                                        }
                                        $parsedOptions[] = [
                                            'id' => $i / 2, // option index
                                            'label' => $labelWithPrice,
                                            'modifier' => $modifier,
                                        ];
                                    }
                                @endphp
                                <div class="flex flex-col gap-1">
                                    <x-select
                                        :options="$parsedOptions"
                                        label="{{ $field->label }}"
                                        placeholder="Bitte auswählen"
                                        option-value="id"
                                        option-label="label"
                                        wire:model.live="answers.{{ $activity->id }}.{{ $field->id }}"
                                        wire:change="clearAnswerError({{ $activity->id }}, {{ $field->id }})"
                                    />
                                </div>
                            @else
                                <p class="text-sm text-gray-500 italic">
                                    Fragetyp "{{ $field->type }}" ist noch nicht implementiert.
                                </p>
                            @endif
                        @endforeach
                    </div>
                @endif
            </x-card>
        @endforeach
        <x-slot:actions class="justify-between">
            <x-button icon="o-arrow-left" label="Zurück" wire:click="back" />
            <x-button icon="o-arrow-right" label="Weiter" class="btn-primary" type="submit" spinner="save"/>
        </x-slot:actions>
    </x-form>
</div>
