<?php

namespace App\Filament\Pages;

use App\Settings\TranslationsSettings;
use App\Support\Translations as TranslationRegistry;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class Translations extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;
    protected static string|null|\UnitEnum $navigationGroup = 'Settings';

    protected string $view = 'filament.pages.translations';

    public string $defaultLanguage = 'DE';

    public array $languages = [];

    public array $rows = [];

    public function mount(): void
    {
        $settings = app(TranslationsSettings::class);
        $this->languages = TranslationRegistry::languages();
        $this->defaultLanguage = $settings->default_language;
        $this->rows = $this->buildRows($settings->strings);
    }

    public function save(): void
    {
        $settings = app(TranslationsSettings::class);
        $settings->default_language = strtoupper($this->defaultLanguage);
        $language = $settings->default_language;
        $settings->strings = collect($this->rows)
            ->mapWithKeys(function (array $row) use ($language): array {
                $key = $row['key'];
                $value = (string) ($row['value'] ?? '');
                $default = TranslationRegistry::default($key, $language);

                return $value === $default ? [] : [$key => $value];
            })
            ->all();
        $settings->save();

        Notification::make()
            ->title('Translations saved')
            ->success()
            ->send();
    }

    public function resetRow(int $index): void
    {
        if (!isset($this->rows[$index])) {
            return;
        }

        $key = $this->rows[$index]['key'];
        $this->rows[$index]['value'] = TranslationRegistry::default($key, $this->defaultLanguage);
        $this->rows[$index]['is_override'] = false;
    }

    public function resetAll(): void
    {
        foreach ($this->rows as $index => $row) {
            $this->rows[$index]['value'] = TranslationRegistry::default($row['key'], $this->defaultLanguage);
            $this->rows[$index]['is_override'] = false;
        }
    }

    public function updatedDefaultLanguage(): void
    {
        $this->defaultLanguage = strtoupper($this->defaultLanguage);

        foreach ($this->rows as $index => $row) {
            $default = TranslationRegistry::default($row['key'], $this->defaultLanguage);
            $this->rows[$index]['default'] = $default;

            if (!($row['is_override'] ?? false)) {
                $this->rows[$index]['value'] = $default;
            }
        }
    }

    protected function buildRows(array $values): array
    {
        return collect(TranslationRegistry::registry())
            ->map(function (array $definition, string $key) use ($values) {
                $hasOverride = array_key_exists($key, $values);
                $default = TranslationRegistry::default($key, $this->defaultLanguage);

                return [
                    'key' => $key,
                    'group' => $definition['group'] ?? 'General',
                    'description' => $definition['description'] ?? '',
                    'default' => $default,
                    'value' => $hasOverride ? (string) $values[$key] : $default,
                    'is_override' => $hasOverride,
                ];
            })
            ->values()
            ->all();
    }
}
