<?php

namespace App\Support;

use App\Settings\TranslationsSettings;
use Throwable;

class Translations
{
    public static function get(string $key, array $replace = []): string
    {
        $settings = self::settings();
        $strings = $settings?->strings ?? [];

        $value = array_key_exists($key, $strings)
            ? (string) $strings[$key]
            : self::default($key, $settings?->default_language ?? 'DE');

        foreach ($replace as $name => $replacement) {
            $value = str_replace(':' . $name, (string) $replacement, $value);
        }

        return $value;
    }

    public static function default(string $key, string $language): string
    {
        $strings = config('translations.strings', []);
        $language = strtoupper($language);

        return $strings[$key][$language]
            ?? $strings[$key]['EN']
            ?? $strings[$key]['DE']
            ?? $key;
    }

    public static function registry(): array
    {
        return config('translations.strings', []);
    }

    public static function languages(): array
    {
        return config('translations.languages', ['DE' => 'German', 'EN' => 'English']);
    }

    protected static function settings(): ?TranslationsSettings
    {
        try {
            return app(TranslationsSettings::class);
        } catch (Throwable) {
            return null;
        }
    }
}
