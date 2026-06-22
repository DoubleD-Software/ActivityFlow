<?php

use App\Enums\PhaseEnum;
use App\Models\Voter;
use App\Settings\BankSettings;
use App\Settings\GeneralSettings;
use App\Settings\RepresentativeSettings;
use App\Support\Translations;
use function Livewire\Volt\{mount, state};

state([
    'voter' => null,
    'phase' => app(GeneralSettings::class)->phase,
    'price_suffix' => app(GeneralSettings::class)->price_suffix,
    'phase_1_price' => app(GeneralSettings::class)->phase_1_price,
    'just_voted' => false,
    'had_questions' => false,
    'payment' => null,
    'show_priority_prices' => false,
]);

mount(function () {
    if (!session()->has('code')) {
        return redirect()->route('login');
    }
    $voter = Voter::where('code', session('code'))
        ->with(['priorities' => function ($query) {
            $query->orderBy('priority');
        }, 'priorities.activity', 'finalPriority.activity'])
        ->first();
    if (!$voter) {
        session()->flush();
        return redirect()->route('login');
    }
    if (!$voter->priorities()->exists() && app(GeneralSettings::class)->phase == PhaseEnum::Phase1) {
        return redirect()->route('flow.selection');
    }
    $this->voter = $voter;
    $this->just_voted = (bool) session()->pull('just_voted', false);
    $this->had_questions = !empty(session('activity_answers', []));
    $this->show_priority_prices = $voter->priorities->contains(fn ($priority) => $priority->calculateActivityPrice() > 0);

    $paymentAmount = null;

    if (in_array($this->phase, [PhaseEnum::Phase1, PhaseEnum::Tallying], true) && (float) $this->phase_1_price > 0) {
        $paymentAmount = (float) $this->phase_1_price;
    } elseif ($this->phase === PhaseEnum::Phase2 && $voter->finalPriority) {
        $activityPrice = (float) $voter->finalPriority->calculateActivityPrice();
        $paymentAmount = $activityPrice > 0
            ? $activityPrice
            : ((float) $this->phase_1_price > 0 ? (float) $this->phase_1_price : null);
    }

    if ($paymentAmount > 0) {
        $bankSettings = app(BankSettings::class);
        $this->payment = [
            'paid' => !is_null($voter->paid_at),
            'recipient' => $bankSettings->account_holder ?? '',
            'iban' => $bankSettings->iban ?? '',
            'bic' => $bankSettings->bic ?? '',
            'amount' => $paymentAmount,
            'amount_display' => number_format($paymentAmount, fmod($paymentAmount, 1.0) === 0.0 ? 0 : 2, ',', '.') . ' ' . $this->price_suffix,
            'reference' => (string) $voter->code,
        ];
    }
});

?>

<div>
    @if($just_voted)
        <x-flow-progress step="done" :has-questions="$had_questions" />
    @endif

    @if(app(GeneralSettings::class)->phase == PhaseEnum::Idle)
        <p class="text-center text-xl">{{ Translations::get('login.idle') }}</p>
    @endif

    @if(($phase == PhaseEnum::Phase1 || $phase == PhaseEnum::Tallying) && $voter && $voter->priorities()->exists())
        @if($phase == PhaseEnum::Phase1)
            <x-card class="border-primary border" shadow>
                <p class="font-semibold text-lg mb-1">
                    {{ Translations::get($just_voted ? 'view.voted_title' : 'view.already_voted_title') }}
                </p>
                <p class="mb-1">
                    {{ Translations::get('view.phase1_after_vote', ['date' => app(GeneralSettings::class)->phase_1_end->format('d.m.Y')]) }}
                </p>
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
            </x-card>
        @endif
        @if($phase_1_price > 0 && !$payment)
            <x-card shadow class="mt-3">
                <div class="flex flex-row items-center justify-between text-lg font-semibold">
                    <p>{{ Translations::get('common.event_price') }}</p>
                    <p class="whitespace-nowrap">{{ number_format($phase_1_price) }} {{ $price_suffix }}</p>
                </div>
            </x-card>
        @endif
        @if($payment)
            <x-payment-card :payment="$payment" />
        @endif
        <x-menu-separator/>
        <p class="text-xl font-bold mb-3">{{ Translations::get('view.selected_activities') }}</p>
        <div class="flex flex-col gap-3">
            @foreach($voter->priorities as $priority)
                <x-card shadow>
                    <div class="flex flex-row justify-between text-lg font-semibold">
                        <p>{{ $loop->iteration }}. {{ $priority->activity->name }}</p>
                        @if($show_priority_prices)
                            <p>≈ {{ number_format($priority->calculateActivityPrice()) }} {{ $price_suffix }}</p>
                        @endif
                    </div>
                    @if($priority->activity->description)
                        <x-menu-separator/>
                        <p>{{ $priority->activity->description }}</p>
                    @endif
                    @if($priority->activity->info_file)
                        <x-menu-separator/>
                        <div class="flex flex-row items-center gap-1">
                            <x-icon name="o-arrow-top-right-on-square" />
                            <a target="_blank" class="underline text-sm" href="/storage/{{ $priority->activity->info_file }}">{{ Translations::get('selection.info_file') }}</a>
                        </div>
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
            @if($payment)
                <x-payment-card :payment="$payment" />
            @endif
    @elseif($phase == PhaseEnum::Phase2 && $payment)
            <x-payment-card :payment="$payment" />
    @endif
</div>
