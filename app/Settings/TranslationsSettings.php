<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class TranslationsSettings extends Settings
{
    public string $default_language = 'DE';

    public array $strings = [];

    public static function group(): string
    {
        return 'translations';
    }
}
