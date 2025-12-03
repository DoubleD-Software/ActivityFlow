<?php

use App\Models\Activity;
use App\Models\ActivityField;
use App\Models\Voter;
use App\Models\VoterActivityField;
use App\Models\VoterPriority;
use App\Settings\GeneralSettings;
use Illuminate\Support\Facades\DB;
use function Livewire\Volt\{state};

$priorityIds = session('priorities', []);

state([
    'generalTerms' => app(GeneralSettings::class)->general_terms,
    'activities' => Activity::whereIn('id', $priorityIds)
        ->get()
        ->sortBy(fn($activity) => array_search($activity->id, $priorityIds))
        ->values(),
    'accepted_terms' => false,
]);

$save = function () {
    $this->resetErrorBag();

    if (!$this->accepted_terms) {
        $this->addError('accepted_terms', 'Bitte akzeptiere die Bedingungen.');
        return;
    }

    $priorityIds = session('priorities', []);
    $answers = session('activity_answers', []);

    if (empty($priorityIds)) {
        return redirect()->route('flow.selection');
    }

    $voter = Voter::where('code', session('code'))->first();
    if (!$voter) {
        return redirect()->route('login');
    }

    $alreadyHasPriorities = VoterPriority::where('voter_id', $voter->id)->exists();
    if ($alreadyHasPriorities) {
        return redirect()->route('view');
    }

    DB::transaction(function () use ($voter, $priorityIds, $answers) {
        foreach ($priorityIds as $priorityIndex => $activityId) {
            $priority = VoterPriority::create([
                'voter_id' => $voter->id,
                'activity_id' => $activityId,
                'priority' => $priorityIndex,
            ]);
            $activityAnswers = $answers[$activityId] ?? [];
            foreach ($activityAnswers as $fieldId => $optionIndex) {
                if ($optionIndex === null || $optionIndex === '') {
                    continue;
                }
                $field = ActivityField::find($fieldId);
                if (!$field) {
                    continue;
                }
                $parts = explode(';', $field->options);
                $idx = (int)$optionIndex;
                $label = $parts[$idx * 2] ?? null;
                $modifier = $parts[$idx * 2 + 1] ?? null;
                $valuePayload = [
                    'index' => $idx,
                    'label' => $label,
                    'price_modifier' => $modifier !== null ? (float)$modifier : 0,
                ];
                VoterActivityField::create([
                    'priority_id' => $priority->id,
                    'activity_field_id' => $field->id,
                    'value' => json_encode($valuePayload),
                ]);
            }
        }
    });

    $voter->voted_at = now();
    $voter->save();

    return redirect()->route('view');
};

?>

<div>
    <p class="text-xl mb-2 font-bold">Allgemeine Bedingungen</p>
    <p class="mb-6">
        {{ $generalTerms }}
    </p>
    @if($activities->isNotEmpty())
        <div class="mb-4 space-y-4">
            @foreach($activities as $activity)
                <div>
                    <p class="font-semibold">
                        {{ $loop->iteration }}. {{ $activity->name }}
                    </p>
                    @if($activity->terms)
                        <p>
                            {{ $activity->terms }}
                        </p>
                    @else
                        <p>
                            Keine zusätzlichen Bedingungen für diese Aktivität.
                        </p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
    <x-menu-separator/>
    <x-form wire:submit="save" class="flex flex-col gap-3">
        <div>
            <x-checkbox label="Ich akzeptiere die Bedingungen" wire:model="accepted_terms"/>
            <p class="text-sm mt-1">Sie haben diese durchgelesen, verstanden und Ihrem Kind erklärt.</p>
        </div>
        <x-slot:actions>
            <x-button
                icon="o-rocket-launch"
                label="Verbindlich wählen"
                class="btn-primary"
                type="submit"
                spinner="save"
            />
        </x-slot:actions>
    </x-form>
</div>
