<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('translations.default_language', 'DE');
        $this->migrator->add('translations.strings', []);
    }
};
