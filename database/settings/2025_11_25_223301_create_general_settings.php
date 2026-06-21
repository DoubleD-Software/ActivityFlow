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
        $this->migrator->add('content.general_terms', 'These are the general terms.');
        $this->migrator->add('content.phase_1_generator', 'PDF Generator for Phase 1');
        $this->migrator->add('content.phase_2_generator', 'PDF Generator for Phase 2');
        $this->migrator->add('translations.default_language', 'DE');
        $this->migrator->add('translations.strings', []);
        $this->migrator->add('content.privacy_policy_markdown', <<<'MARKDOWN'
# Privacy Policy

Use this field to write your privacy policy in Markdown.

Available placeholders:

- `{{ representative_name }}`
- `{{ representative_address }}`
- `{{ representative_email_reveal }}`

## Contact

{{ representative_name }}

{{ representative_email_reveal }}

{{ representative_address }}
MARKDOWN);
    }
};
