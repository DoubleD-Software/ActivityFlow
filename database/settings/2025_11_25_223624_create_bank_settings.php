<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('bank.iban', 'GB33 BUKB 2020 1555 5555 55');
        $this->migrator->add('bank.bic', 'BUKBGB22');
        $this->migrator->add('bank.account_holder', 'Event Organizer GmbH');
    }
};
