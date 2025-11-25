<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('general.name', 'John Doe');
        $this->migrator->add('general.email', 'representative@example.com');
        $this->migrator->add('general.address', 'Awesome Street 123');
    }
};
