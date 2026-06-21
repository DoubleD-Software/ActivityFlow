<?php

use App\Enums\PhaseEnum;
use App\Models\Voter;
use App\Settings\GeneralSettings;
use App\Settings\RepresentativeSettings;
use App\Support\Translations;
use function Livewire\Volt\{mount, state};

state([
    'voter' => null,
    'phase' => app(GeneralSettings::class)->phase,
    'price_suffix' => app(GeneralSettings::class)->price_suffix,
    'phase_1_price' => app(GeneralSettings::class)->phase_1_price,
]);

mount(function () {
    if (!session()->has('code')) {
        return redirect()->route('login');
    }
    $voter = Voter::where('code', session('code'))
        ->with(['priorities' => function ($query) {
            $query->orderBy('priority');
        }, 'priorities.activity'])
        ->first();
    if (!$voter) {
        session()->flush();
        return redirect()->route('login');
    }
    if (!$voter->priorities()->exists() && app(GeneralSettings::class)->phase == PhaseEnum::Phase1) {
        return redirect()->route('flow.selection');
    }
    $this->voter = $voter;
});

?>

<div>
    @if(app(GeneralSettings::class)->phase == PhaseEnum::Idle)
        <p class="text-center text-xl">{{ Translations::get('login.idle') }}</p>
    @endif

    @if(($phase == PhaseEnum::Phase1 || $phase == PhaseEnum::Tallying) && $voter && $voter->priorities()->exists())
        @if($phase == PhaseEnum::Phase1)
            <x-card class="border-primary border" shadow>
                <p class="font-semibold text-lg mb-1">{{ Translations::get('view.already_voted_title') }}</p>
                <p class="mb-1">
                    {{ Translations::get('view.phase1_after_vote', ['date' => app(GeneralSettings::class)->phase_1_end->format('d.m.Y')]) }}
                </p>
                @if($phase_1_price > 0)
                    <p class="mb-1 font-semibold">
                        {{ Translations::get('common.event_price', ['price' => number_format($phase_1_price), 'suffix' => $price_suffix]) }}
                    </p>
                @endif
                <p>
                    @php($parts = explode(':email_link', Translations::get('view.change_selection_contact', ['email_link' => ':email_link'])))
                    {{ $parts[0] ?? '' }}<a href="mailto:{{ app(RepresentativeSettings::class)->email }}" class="underline">{{ app(RepresentativeSettings::class)->email }}</a>{{ $parts[1] ?? '' }}
                </p>
            </x-card>
        @else
            <x-card class="border-primary border" shadow>
                <p class="font-semibold text-lg mb-1">{{ Translations::get('view.voted_title') }}</p>
                <p class="mb-1">
                    {{ Translations::get('view.voted_waiting') }}
                </p>
                @if($phase_1_price > 0)
                    <p class="font-semibold">
                        {{ Translations::get('common.event_price', ['price' => number_format($phase_1_price), 'suffix' => $price_suffix]) }}
                    </p>
                @endif
            </x-card>
        @endif
        <x-menu-separator/>
        <p class="text-xl font-bold mb-3">{{ Translations::get('view.selected_activities') }}</p>
        <div class="flex flex-col gap-3">
            @foreach($voter->priorities as $priority)
                <x-card shadow>
                    <div class="flex flex-row justify-between text-lg font-semibold">
                        <p>{{ $loop->iteration }}. {{ $priority->activity->name }}</p>
                        <p>≈ {{ number_format($priority->calculateActivityPrice()) }} {{ $price_suffix }}</p>
                    </div>
                    @if($priority->activity->description)
                        <x-menu-separator/>
                        <p>{{ $priority->activity->description }}</p>
                    @endif
                </x-card>
            @endforeach
        </div>
    @elseif($phase == PhaseEnum::Tallying && $voter && !$voter->priorities()->exists())
            <x-card class="border-error border" shadow>
                <p class="font-semibold text-lg mb-1">{{ Translations::get('view.not_voted_title') }}</p>
                <p class="mb-1">
                    {{ Translations::get('view.not_voted_assigned') }}
                </p>
                <p>
                    @php($parts = explode(':email_link', Translations::get('view.not_voted_contact', ['email_link' => ':email_link'])))
                    {{ $parts[0] ?? '' }}<a href="mailto:{{ app(RepresentativeSettings::class)->email }}" class="underline">{{ app(RepresentativeSettings::class)->email }}</a>{{ $parts[1] ?? '' }}
                </p>
            </x-card>
    @endif
</div>
