<?php

use App\Enums\PhaseEnum;
use App\Models\Voter;
use App\Settings\GeneralSettings;
use App\Settings\RepresentativeSettings;
use function Livewire\Volt\{mount, state};

state([
    'voter' => null,
    'phase' => app(GeneralSettings::class)->phase,
    'price_suffix' => app(GeneralSettings::class)->price_suffix,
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
        <p class="text-center text-xl">Derzeit ist keine Wahl aktiv!</p>
    @endif

    @if(($phase == PhaseEnum::Phase1 || $phase == PhaseEnum::Tallying) && $voter && $voter->priorities()->exists())
        @if($phase == PhaseEnum::Phase1)
            <x-card class="border-primary border" shadow>
                <p class="font-semibold text-lg mb-1">Sie haben bereits gewählt!</p>
                <p class="mb-1">
                    Die Aktivitäten und die exakten Preise werden nach Ende der Wahl
                    ({{ app(GeneralSettings::class)->phase_1_end->format('d.m.Y') }})
                    schnellstmöglich bekannt gegeben.
                </p>
                <p>
                    Möchten Sie Ihre Auswahl ändern, kontaktieren Sie bitte den Verantwortlichen.
                    (E-Mail: <a href="mailto:{{ app(RepresentativeSettings::class)->email }}"
                                class="underline">{{ app(RepresentativeSettings::class)->email }}</a>)
                </p>
            </x-card>
        @else
            <x-card class="border-primary border" shadow>
                <p class="font-semibold text-lg mb-1">Sie haben erfolgreich gewählt!</p>
                <p class="mb-1">
                    Die Aktivitäten und die exakten Preise werden schnellstmöglich bekanntgegeben.
                </p>
            </x-card>
        @endif
        <x-menu-separator/>
        <p class="text-xl font-bold mb-3">Gewählte Aktivitäten</p>
        <div class="flex flex-col gap-3">
            @foreach($voter->priorities as $priority)
                <x-card shadow>
                    <div class="flex flex-row justify-between text-lg font-semibold">
                        <p>{{ $loop->iteration }}. {{ $priority->activity->name }}</p>
                        <p>≈ {{ number_format($priority->calculatePrice()) }} {{ $price_suffix }}</p>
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
                <p class="font-semibold text-lg mb-1">Sie haben nicht gewählt!</p>
                <p class="mb-1">
                    Es wird Ihrem Kind eine Aktivität zugewiesen.
                </p>
                <p>
                    Sollte dies ein Fehler sein, kontaktieren Sie bitte den Verantwortlichen.
                    (E-Mail: <a href="mailto:{{ app(RepresentativeSettings::class)->email }}"
                                class="underline">{{ app(RepresentativeSettings::class)->email }}</a>)
                </p>
            </x-card>
    @endif
</div>
