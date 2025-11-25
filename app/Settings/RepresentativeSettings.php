<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class RepresentativeSettings extends Settings
{
    public string $representative_name;
    public string $representative_email;
    public string $representative_address;

    public static function group(): string
    {
        return 'general';
    }
}
