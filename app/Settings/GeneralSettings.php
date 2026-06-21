<?php

namespace App\Settings;

use App\Enums\LocaleEnum;
use App\Enums\PhaseEnum;
use Carbon\Carbon;
use Spatie\LaravelSettings\Settings;

class GeneralSettings extends Settings
{
    public string $event_name;
    public LocaleEnum $locale = LocaleEnum::EN;
    public PhaseEnum $phase = PhaseEnum::Idle;
    public int $priority_count = 2;
    public bool $show_activity_overview = true;
    public bool $searchable_priority_selects = false;
    public bool $require_privacy_policy_acceptance = false;
    public string $price_suffix = '€';
    public float $phase_1_price = 0.0;
    public string $code_pattern = '[ACDEFGHJKLMNPQRSTUVWXYZ]{3}[2345679]{3}';
    public Carbon $phase_1_end;
    public Carbon $phase_2_end;

    public static function group(): string
    {
        return 'general';
    }
}
