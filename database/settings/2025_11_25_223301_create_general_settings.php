<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('general.event_name', 'Awesome Event');
        $this->migrator->add('general.general_terms', 'These are the general terms.');
        $this->migrator->add('general.locale', 'en');
        $this->migrator->add('general.phase', 'Idle');
        $this->migrator->add('general.phase_1_end', now()->addWeeks(2)->toDateTimeString());
        $this->migrator->add('general.phase_2_end', now()->addWeeks(4)->toDateTimeString());
        $this->migrator->add('general.phase_1_generator', 'PDF Generator for Phase 1');
        $this->migrator->add('general.phase_2_generator', 'PDF Generator for Phase 2');
    }
};
