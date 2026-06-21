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
        $settings->strings = collect($this->rows)
            ->mapWithKeys(fn (array $row) => [$row['key'] => (string) ($row['value'] ?? '')])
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
    }

    public function resetAll(): void
    {
        foreach ($this->rows as $index => $row) {
            $this->rows[$index]['value'] = TranslationRegistry::default($row['key'], $this->defaultLanguage);
        }
    }

    public function updatedDefaultLanguage(): void
    {
        $this->defaultLanguage = strtoupper($this->defaultLanguage);

        foreach ($this->rows as $index => $row) {
            $this->rows[$index]['default'] = TranslationRegistry::default($row['key'], $this->defaultLanguage);
        }
    }

    protected function buildRows(array $values): array
    {
        return collect(TranslationRegistry::registry())
            ->map(fn (array $definition, string $key) => [
                'key' => $key,
                'group' => $definition['group'] ?? 'General',
                'description' => $definition['description'] ?? '',
                'default' => TranslationRegistry::default($key, $this->defaultLanguage),
                'value' => $values[$key] ?? TranslationRegistry::default($key, $this->defaultLanguage),
            ])
            ->values()
            ->all();
    }
}
