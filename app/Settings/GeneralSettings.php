<?php

namespace App\Settings;

use App\Enums\LocaleEnum;
use App\Enums\PhaseEnum;
use DateTime;
use Spatie\LaravelSettings\Settings;

class GeneralSettings extends Settings
{
    public string $event_name;
    public string $general_terms;
    public LocaleEnum $locale = LocaleEnum::en;
    public PhaseEnum $phase = PhaseEnum::Idle;
    public DateTime $phase_1_end;
    public DateTime $phase_2_end;
    public string $phase_1_generator;
    public string $phase_2_generator;


    public static function group(): string
    {
        return 'general';
    }
}
