<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('general.representative_name', 'John Doe');
        $this->migrator->add('general.representative_email', 'representative@example.com');
        $this->migrator->add('general.representative_address', 'Awesome Street 123');
    }
};
