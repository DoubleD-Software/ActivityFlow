<?php

use App\Enums\ActivityFieldType;
use App\Models\Activity;
use App\Settings\GeneralSettings;
use App\Support\Translations;
use function Livewire\Volt\{mount, state};

$priorityIds = session('priorities', []);
$activities = Activity::with('fields.options')
    ->whereIn('id', $priorityIds)
    ->get()
    ->sortBy(fn($activity) => array_search($activity->id, $priorityIds))
    ->values();

state([
    'priorities' => $priorityIds,
    'activities' => $activities,
    'price_suffix' => app(GeneralSettings::class)->price_suffix,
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

    $defaults = [];
    foreach ($activities as $activity) {
        foreach ($activity->fields as $field) {
            if ($field->type !== ActivityFieldType::Select->value || blank($field->default_value)) {
                continue;
            }
            $optionId = (int) $field->default_value;
            if ($field->options->contains('id', $optionId)) {
                $defaults[$activity->id][$field->id] = (string) $optionId;
            }
        }
    }
    $this->answers = $defaults;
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
                    Translations::get('fields.option_required')
                );
                continue;
            }
            if ($value !== null && $value !== '') {
                if (!is_numeric($value) || !$field->options->contains('id', (int) $value)) {
                    $this->addError(
                        "answers.$answerPath",
                        Translations::get('fields.invalid_option')
                    );
                }
            }
        }
    }
    if ($this->getErrorBag()->isNotEmpty()) {
        return;
    }
    foreach ($this->activities as $activity) {
        if ($activity->fields->isNotEmpty() && !isset($this->answers[$activity->id])) {
            $this->answers[$activity->id] = [];
        }
    }
    session()->put('activity_answers', $this->answers);
    return redirect()->route('flow.terms');
};

$back = function () {
    return redirect()->route('flow.selection');
};

?>

<div>
    <x-flow-progress step="questions" has-questions />

    <p class="text-xl font-bold mb-4">{{ Translations::get('fields.heading') }}</p>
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
                    $selectedOption = $field->options->firstWhere('id', (int) $selectedIndex);
                    $totalModifier += (float) ($selectedOption?->price_modifier ?? 0);
                }
                $currentPrice = (float) ($activity->base_price ?? 0) + $totalModifier;
            @endphp
            <x-card shadow>
                <div class="flex flex-row justify-between items-center">
                    <p class="text-lg font-semibold">
                        {{ $loop->iteration }}. {{ $activity->name }}
                    </p>
                    <p class="text-lg font-semibold">
                        ≈ {{ number_format($currentPrice) }} {{ $price_suffix }}
                    </p>
                </div>
                @if($activity->fields->isEmpty())
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        {{ Translations::get('fields.no_details_required') }}
                    </p>
                @else
                    <div class="flex flex-col gap-4">
                        @foreach($activity->fields as $field)
                            @if($field->type === ActivityFieldType::Select->value)
                                @php
                                    $parsedOptions = [];
                                    foreach ($field->options as $option) {
                                        $modifier = (float) $option->price_modifier;
                                        $labelWithPrice = $option->label;
                                        if ($modifier != 0) {
                                            $sign = $modifier > 0 ? '+' : '';
                                            $labelWithPrice .= ' (' . $sign . number_format($modifier) . ' ' . $price_suffix . ')';
                                        }
                                        $parsedOptions[] = [
                                            'id' => (string) $option->id,
                                            'label' => $labelWithPrice,
                                            'modifier' => $modifier,
                                        ];
                                    }
                                @endphp
                                <div class="flex flex-col gap-1">
                                    <x-select
                                        :options="$parsedOptions"
                                        label="{{ $field->label }}"
                                        placeholder="{{ Translations::get('fields.select_placeholder') }}"
                                        option-value="id"
                                        option-label="label"
                                        wire:model.live="answers.{{ $activity->id }}.{{ $field->id }}"
                                        wire:change="clearAnswerError({{ $activity->id }}, {{ $field->id }})"
                                    />
                                </div>
                            @else
                                <p class="text-sm text-gray-500 italic">
                                    {{ Translations::get('fields.unsupported_field_type', ['type' => $field->type]) }}
                                </p>
                            @endif
                        @endforeach
                    </div>
                @endif
            </x-card>
        @endforeach
        <x-slot:actions class="justify-between">
            <x-button icon="o-arrow-left" label="{{ Translations::get('common.back') }}" wire:click="back" />
            <x-button icon="o-arrow-right" label="{{ Translations::get('common.next') }}" class="btn-primary" type="submit" spinner="save"/>
        </x-slot:actions>
    </x-form>
</div>
