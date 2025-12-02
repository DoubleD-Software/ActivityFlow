<?php

use App\Enums\PhaseEnum;
use App\Settings\GeneralSettings;
use Illuminate\Support\Str;
use App\Models\Voter;
use function Livewire\Volt\mount;
use function Livewire\Volt\rules;
use function Livewire\Volt\state;

rules(['code' => 'required|size:6|string'])
    ->messages([
        '*' => 'Ungültiger Code.',
    ]);
state(['code' => '']);

function redirectFlow()
{
    if (app(GeneralSettings::class)->phase !== PhaseEnum::Phase1) {
        return redirect()->route('view');
    }
    $code = session('code');
    $voter = Voter::where('code', $code)->first();
    if ($voter->priorities()->exists()) {
        return redirect()->route('view');
    }
    return redirect()->route('flow.selection');
}

mount(function () {
    if (request()->filled('code')) {
        $code = Str::upper(request('code'));
        $voter = Voter::where('code', $code)->first();
        if (!$voter) {
            session()->flush();
            return redirect()->route('login');
        }
        session(['code' => $voter->code]);
        return redirectFlow();
    }
    if (session()->has('code')) {
        return redirectFlow();
    }
});

$login = function () {
    $this->code = Str::upper($this->code);
    $this->validate();
    $voter = Voter::where('code', $this->code)->first();
    if (!$voter) {
        $this->addError('code', 'Ungültiger Code.');
        return;
    }
    session(['code' => $voter->code]);
    return redirectFlow();
};
?>

<div class="flex items-center justify-center h-full flex-col">
    <h2 class="text-xl font-bold mb-4">Anmelden mit Code</h2>
    <x-form class="w-full" wire:submit="login">
        <x-input placeholder="6-stelliger Code" wire:model="code" icon="o-ellipsis-horizontal"/>
        <x-button label="Login" type="submit" icon="o-arrow-right-end-on-rectangle" class="btn-primary"
                  spinner="login"/>
    </x-form>
</div>
