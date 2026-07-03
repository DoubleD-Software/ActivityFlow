<?php

use App\Enums\ActivityFieldType;
use App\Models\Activity;
use App\Models\ActivityField;
use App\Models\Voter;
use App\Models\VoterActivityField;
use App\Models\VoterPriority;
use App\Settings\ContentSettings;
use App\Settings\GeneralSettings;
use App\Support\Translations;
use Illuminate\Support\Facades\DB;
use function Livewire\Volt\{mount, state};

$priorityIds = session('priorities', []);
$answers = session('activity_answers', []);
$activities = Activity::whereIn('id', $priorityIds)
    ->with('fields.options')
    ->get()
    ->sortBy(fn($activity) => array_search($activity->id, $priorityIds))
    ->values();
$hasActivityTerms = $activities->contains(fn($activity) => filled($activity->terms));
$answerCount = $activities->filter(fn($a) => $a->fields->isNotEmpty())->count();
$priorityCount = app(GeneralSettings::class)->priority_count;

state([
    'generalTerms' => app(ContentSettings::class)->general_terms,
    'activities' => $activities,
    'accepted_terms' => false,
    'has_questions' => $answerCount > 0,
    'has_activity_terms' => $hasActivityTerms,
]);

$save = function () use ($answerCount, $answers, $priorityIds) {
    $this->resetErrorBag();

    if (!$this->accepted_terms) {
        $this->addError('accepted_terms', Translations::get('terms.accept_required'));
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

    session()->flash('just_voted', true);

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
    <x-flow-progress step="terms" :has-questions="$has_questions" />

    <p class="text-xl mb-2 font-bold">{{ Translations::get('terms.heading') }}</p>
    <p class="mb-6 whitespace-pre-line">{{ $generalTerms }}</p>
    @if($activities->isNotEmpty())
        <p class="text-xl font-bold mb-2">{{ Translations::get('terms.activity_heading') }}</p>
        <div class="mb-4 {{ $has_activity_terms ? 'space-y-4' : 'space-y-2' }}">
            @foreach($activities as $activity)
                <div>
                    <p class="font-semibold">{{ $loop->iteration }}. {{ $activity->name }}</p>
                    @if($activity->terms)
                        <p class="whitespace-pre-line">{{ $activity->terms }}</p>
                    @elseif($has_activity_terms)
                        <p>{{ Translations::get('terms.none') }}</p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
    <x-menu-separator/>
    <x-form wire:submit="save" class="flex flex-col gap-3">
        <div>
            <x-checkbox label="{{ Translations::get('terms.accept_label') }}" wire:model="accepted_terms"/>
            <p class="text-sm mt-1">{{ Translations::get('terms.accept_help') }}</p>
        </div>
        <x-slot:actions>
            <x-button icon="o-arrow-left" label="{{ Translations::get('common.back') }}" wire:click="back" />
            <x-button icon="o-rocket-launch" label="{{ Translations::get('terms.submit') }}" class="btn-primary" type="submit" spinner="save" />
        </x-slot:actions>
    </x-form>
</div>
