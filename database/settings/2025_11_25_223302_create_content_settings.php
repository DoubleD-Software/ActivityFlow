<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('content.info_file');
        $this->migrator->add('content.general_terms', 'These are the general terms.');
        $this->migrator->add('content.phase_1_generator', 'PDF Generator for Phase 1');
        $this->migrator->add('content.phase_2_generator', 'PDF Generator for Phase 2');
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
