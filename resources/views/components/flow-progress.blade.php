@props([
    'step' => 'selection',
    'hasQuestions' => false,
])

@php
    $steps = $hasQuestions
        ? [
            'selection' => 'o-list-bullet',
            'questions' => 'o-question-mark-circle',
            'terms' => 'o-clipboard-document-check',
            'done' => 'o-check',
        ]
        : [
            'selection' => 'o-list-bullet',
            'terms' => 'o-clipboard-document-check',
            'done' => 'o-check',
        ];

    $currentIndex = array_search($step, array_keys($steps), true);
    $currentIndex = $currentIndex === false ? 0 : $currentIndex;
@endphp

<div {{ $attributes->class('relative z-0 mb-6') }} aria-hidden="true">
    <div class="absolute left-7 right-7 top-1/2 z-0 h-2 -translate-y-1/2 rounded-full bg-primary"></div>

    <div class="relative z-0 flex items-center justify-between">
        @foreach($steps as $name => $icon)
            @php($isComplete = $loop->index <= $currentIndex)

            <div class="relative z-[1] flex h-14 w-14 shrink-0 items-center justify-center rounded-full border-2 border-primary {{ $isComplete ? 'bg-primary text-primary-content' : 'bg-base-100 text-primary' }}">
                <x-icon :name="$icon" class="h-8 w-8" />
            </div>
        @endforeach
    </div>
</div>
