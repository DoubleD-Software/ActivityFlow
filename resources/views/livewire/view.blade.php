<?php

use App\Enums\PhaseEnum;
use App\Settings\GeneralSettings;
use function Livewire\Volt\{state};

//

?>

<div>
    @if(app(GeneralSettings::class)->phase == PhaseEnum::Idle)
        <p class="text-center text-xl">Derzeit ist keine Wahl aktiv!</p>
    @endif
</div>
