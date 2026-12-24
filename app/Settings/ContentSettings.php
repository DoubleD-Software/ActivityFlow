<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class ContentSettings extends Settings
{
    public string $general_terms;
    public string $phase_1_generator;
    public string $phase_2_generator;
    public string $privacy_policy_markdown;
    public ?string $info_file = null;

    public static function group(): string
    {
        return 'content';
    }
}
