<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add("general.iban", "GB33 BUKB 2020 1555 5555 55");
        $this->migrator->add("general.bic", "BUKBGB22");
        $this->migrator->add("general.account_holder", "Event Organizer GmbH");
    }
};
