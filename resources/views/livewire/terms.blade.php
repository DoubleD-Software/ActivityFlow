<?php

use App\Enums\ActivityFieldType;
use App\Models\Activity;
use App\Models\ActivityField;
use App\Models\Voter;
use App\Models\VoterActivityField;
use App\Models\VoterPriority;
use App\Settings\ContentSettings;
use App\Settings\GeneralSettings;
use Illuminate\Support\Facades\DB;
use function Livewire\Volt\{mount, state};

$priorityIds = session('priorities', []);
$answers = session('activity_answers', []);
$activities = Activity::whereIn('id', $priorityIds)
    ->with('fields.options')
    ->get()
    ->sortBy(fn($activity) => array_search($activity->id, $priorityIds))
    ->values();
$answerCount = $activities->filter(fn($a) => $a->fields->isNotEmpty())->count();
$priorityCount = app(GeneralSettings::class)->priority_count;

state([
    'generalTerms' => app(ContentSettings::class)->general_terms,
    'activities' => $activities,
    'accepted_terms' => false,
]);

$save = function () use ($answerCount, $answers, $priorityIds) {
    $this->resetErrorBag();

    if (!$this->accepted_terms) {
        $this->addError('accepted_terms', 'Bitte akzeptiere die Bedingungen.');
        return null;
    }

    if (count($priorityIds) < app(GeneralSettings::class)->priority_count) {
        return redirect()->route('flow.selection');
    }
    if ($answerCount != count($answers)) {
        return redirect()->route('flow.fields');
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
                $field = ActivityField::query()
                    ->with('options')
                    ->find($fieldId);
                if (!$field || $field->type !== ActivityFieldType::Select->value) {
                    continue;
                }
                $option = $field->options->firstWhere('id', (int) $optionIndex);
                if (!$option) {
                    continue;
                }
                VoterActivityField::create([
                    'priority_id' => $priority->id,
                    'activity_field_id' => $field->id,
                    'value' => (string) $option->id,
                ]);
            }
        }
    });

    $voter->voted_at = now();
    $voter->save();

    return redirect()->route('view');
};

mount(function () use ($answers, $answerCount, $priorityIds, $priorityCount) {
    if (count($priorityIds) < $priorityCount) {
        return redirect()->route('flow.selection');
    }
    if ($answerCount != count($answers)) {
        return redirect()->route('flow.fields');
    }
    return null;
});

$back = function () use ($answerCount) {
    if ($answerCount > 0) {
        return redirect()->route('flow.fields');
    } else {
        return redirect()->route('flow.selection');
    }
};

?>

<div>
    <p class="text-xl mb-2 font-bold">Allgemeine Bedingungen</p>
    <p class="mb-6 whitespace-pre-line">{{ $generalTerms }}</p>
    @if($activities->isNotEmpty())
        <div class="mb-4 space-y-4">
            @foreach($activities as $activity)
                <div>
                    <p class="font-semibold">{{ $loop->iteration }}. {{ $activity->name }}</p>
                    @if($activity->terms)
                        <p class="whitespace-pre-line">{{ $activity->terms }}</p>
                    @else
                        <p>Keine zusätzlichen Bedingungen für diese Aktivität.</p>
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
            <x-button icon="o-arrow-left" label="Zurück" wire:click="back" />
            <x-button icon="o-rocket-launch" label="Verbindlich wählen" class="btn-primary" type="submit" spinner="save" />
        </x-slot:actions>
    </x-form>
</div>
