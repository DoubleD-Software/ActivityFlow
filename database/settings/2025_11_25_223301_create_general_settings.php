<?php

use Carbon\Carbon;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('general.event_name', 'Awesome Event');
        $this->migrator->add('general.phase', 'Idle');
        $this->migrator->add('general.show_activity_overview', true);
        $this->migrator->add('general.searchable_priority_selects', false);
        $this->migrator->add('general.require_privacy_policy_acceptance', false);
        $this->migrator->add('general.price_suffix', '€');
        $this->migrator->add('general.phase_1_end', Carbon::now()->addWeeks(2));
        $this->migrator->add('general.phase_2_end', Carbon::now()->addWeeks(4));
        $this->migrator->add('general.priority_count', 2);
        $this->migrator->add('general.phase_1_price', 0.0);
        $this->migrator->add(
            'general.code_pattern',
            '[ACDEFGHJKLMNPQRSTUVWXYZ]{3}[2345679]{3}'
        );
    }
};
