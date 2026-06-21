<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('representative.name', 'John Doe');
        $this->migrator->add('representative.email', 'representative@example.com');
        $this->migrator->add('representative.address', 'Awesome Street 123');
    }
};
