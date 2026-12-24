<?php

use App\Enums\PhaseEnum;
use App\Settings\GeneralSettings;
use App\Support\Translations;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use App\Models\Voter;
use function Livewire\Volt\mount;
use function Livewire\Volt\rules;
use function Livewire\Volt\state;

defined('GLOBAL_LOGIN_LIMITER') || define('GLOBAL_LOGIN_LIMITER', 'login-global');

rules(['code' => 'required|string'])
    ->messages([
        '*' => Translations::get('login.invalid_code'),
    ]);
state([
    'code' => '',
    'privacy_policy_accepted' => false,
    'requires_privacy_policy_acceptance' => app(GeneralSettings::class)->require_privacy_policy_acceptance,
]);

$redirectFlow = function () {
    if (app(GeneralSettings::class)->phase !== PhaseEnum::Phase1) {
        return redirect()->route('view');
    }
    $code = session('code');
    $voter = Voter::where('code', $code)->first();
    if ($voter->priorities()->exists()) {
        return redirect()->route('view');
    }
    return redirect()->route('flow.selection');
};

mount(function () use ($redirectFlow) {
    if (app(GeneralSettings::class)->phase === PhaseEnum::Idle) {
        return null;
    }
    if (request()->filled('code')) {
        $code = Str::upper(request('code'));
        if ($this->requires_privacy_policy_acceptance) {
            $this->code = $code;
            return null;
        }
        if (RateLimiter::tooManyAttempts(GLOBAL_LOGIN_LIMITER, 10)) {
            $this->resetErrorBag();
            $this->addError('code', Translations::get('login.too_many_attempts_later'));
            return null;
        }
        RateLimiter::hit(GLOBAL_LOGIN_LIMITER);
        $voter = Voter::where('code', $code)->first();
        if (!$voter) {
            session()->flush();
            $this->addError('code', Translations::get('login.invalid_code'));
            return null;
        }
        session(['code' => $voter->code]);
        return $redirectFlow();
    }
    if (session()->has('code')) {
        return $redirectFlow();
    }
});

$login = function () use ($redirectFlow) {
    $this->resetErrorBag();
    if ($this->requires_privacy_policy_acceptance && !$this->privacy_policy_accepted) {
        $this->addError('privacy_policy_accepted', Translations::get('login.privacy_required'));
        return null;
    }
    if (RateLimiter::tooManyAttempts(GLOBAL_LOGIN_LIMITER, 10)) {
        $seconds = RateLimiter::availableIn(GLOBAL_LOGIN_LIMITER);
        $this->addError('code', Translations::get('login.too_many_attempts', ['seconds' => $seconds]));
        return null;
    }
    RateLimiter::hit(GLOBAL_LOGIN_LIMITER);
    $this->code = Str::upper($this->code);
    $this->validate();
    $voter = Voter::where('code', $this->code)->first();
    if (!$voter) {
        $this->addError('code', Translations::get('login.invalid_code'));
        return null;
    }
    session(['code' => $voter->code]);
    return $redirectFlow();
};
?>

<div class="flex items-center justify-center h-full flex-col">
    @if(app(GeneralSettings::class)->phase === PhaseEnum::Idle)
        <p class="text-center text-xl">{{ Translations::get('login.idle') }}</p>
    @else
        <h2 class="text-xl font-bold mb-4">{{ Translations::get('login.title') }}</h2>
        <x-form class="w-full" wire:submit="login">
            <x-input placeholder="{{ Translations::get('login.code_placeholder') }}" wire:model="code" icon="o-ellipsis-horizontal"/>
            @if($requires_privacy_policy_acceptance)
                <div>
                    <label class="flex gap-3 items-start cursor-pointer">
                        <input
                            type="checkbox"
                            class="checkbox"
                            wire:model="privacy_policy_accepted"
                        />
                        <span class="text-sm font-medium">
                            {{ Translations::get('login.privacy_accept_prefix') }}
                            <a
                                href="{{ route('privacy') }}"
                                target="_blank"
                                rel="noopener"
                                class="underline"
                            >
                                {{ Translations::get('login.privacy_accept_link') }}
                            </a>
                            {{ Translations::get('login.privacy_accept_suffix') }}
                        </span>
                    </label>
                    @error('privacy_policy_accepted')
                        <div class="text-error">{{ $message }}</div>
                    @enderror
                </div>
            @endif
            <x-button label="{{ Translations::get('login.submit') }}" type="submit" icon="o-arrow-right-end-on-rectangle" class="btn-primary"
                      spinner="login"/>
        </x-form>
    @endif
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const url = new URL(window.location.href);
        if (url.searchParams.has('code')) {
            url.searchParams.delete('code');
            window.history.replaceState({}, document.title, url.toString());
        }
    });
</script>
