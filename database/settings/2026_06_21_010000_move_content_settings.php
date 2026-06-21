<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->move('general.general_terms', 'content.general_terms', 'These are the general terms.');
        $this->move('general.phase_1_generator', 'content.phase_1_generator', 'PDF Generator for Phase 1');
        $this->move('general.phase_2_generator', 'content.phase_2_generator', 'PDF Generator for Phase 2');
    }

    protected function move(string $from, string $to, string $default): void
    {
        if ($this->migrator->exists($from) && !$this->migrator->exists($to)) {
            $this->migrator->rename($from, $to);

            return;
        }

        if (!$this->migrator->exists($to)) {
            $this->migrator->add($to, $default);
        }

        $this->migrator->deleteIfExists($from);
    }
};
