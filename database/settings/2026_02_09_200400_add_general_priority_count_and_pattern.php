<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('general.priority_count', 2);
        $this->migrator->add(
            'general.code_pattern',
            '[ACDEFGHJKLMNPQRSTUVWXYZ]{3}[23456779]{3}'
        );
    }
};
