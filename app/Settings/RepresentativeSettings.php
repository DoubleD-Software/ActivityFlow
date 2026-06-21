<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class RepresentativeSettings extends Settings
{
    public string $name;
    public string $email;
    public string $address;

    public static function group(): string
    {
        return 'representative';
    }
}
