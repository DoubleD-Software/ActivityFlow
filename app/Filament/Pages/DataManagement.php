<?php

namespace App\Filament\Pages;

use App\Enums\ActivityFieldType;
use App\Models\Voter;
use App\Settings\GeneralSettings;
use App\Settings\BankSettings;
use App\Settings\RepresentativeSettings;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use stdClass;

class DataManagement extends Page
{
    protected static string|null|\BackedEnum $navigationIcon = Heroicon::OutlinedCog6Tooth;
    protected static string|null|\UnitEnum $navigationGroup = 'Management';
    protected string $view = 'filament.pages.data-management';

    public function deleteAllCodes(): void
    {
        DB::table('voters')->truncate();
        Notification::make()
            ->title('All codes deleted')
            ->success()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('deleteAllCodes')
                ->label('Delete all codes')
                ->icon('heroicon-m-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Delete all codes?')
                ->modalDescription('This will permanently delete all stored voter codes. This cannot be undone.')
                ->modalSubmitActionLabel('Yes, delete everything')
                ->action(function (): void {
                    DB::table('voters')->delete();
                    Notification::make()
                        ->title('All codes deleted')
                        ->success()
                        ->send();
                }),
            Action::make('resetAllDistributions')
                ->label('Reset all distributions')
                ->icon('heroicon-m-arrow-path')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Reset all distributions?')
                ->modalDescription('This will clear all final activity assignments for every voter. This cannot be undone.
                    It isn\'t as destructive as deleting all codes, you can redistribute again afterwards.')
                ->modalSubmitActionLabel('Yes, reset distributions')
                ->action(function (): void {
                    DB::table('voters')->update(['priority_id' => null]);
                    DB::table('voter_priorities')
                        ->whereIn('voter_id', function ($query) {
                            $query->select('id')
                                ->from('voters')
                                ->whereNull('voted_at');
                        })
                        ->delete();
                    // TODO consider deleting the priorities added as fallbacks to voters that vote but didn't get any of their choices
                    // to basically go back to the way it was before distribution, but that would require a central amount of priorities
                    // which will be added sometime in the future
                    Notification::make()->title('All distributions reset')->success()->send();
                }),
            Action::make('resetAllVotes')
                ->label('Reset all votes')
                ->icon('heroicon-m-exclamation-triangle')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Reset all votes?')
                ->modalDescription('This will clear all voting timestamps and priorities for every voter. This cannot
                    be undone and is destructive.')
                ->modalSubmitActionLabel('Yes, reset votes')
                ->action(function (): void {
                    DB::table('voters')->update(['voted_at' => null, 'priority_id' => null]);
                    DB::table('voter_priorities')->truncate();
                    Notification::make()->title('All votes reset')->success()->send();
                }),
        ];
    }


    public function getPhase1Template(): string
    {
        /** @var GeneralSettings $settings */
        $settings = app(GeneralSettings::class);
        return $settings->phase_1_generator ?? '';
    }

    public function getPhase2Template(): string
    {
        /** @var GeneralSettings $settings */
        $settings = app(GeneralSettings::class);
        return $settings->phase_2_generator ?? '';
    }

    public function getQRPath(): string
    {
        return config('app.url') . '/?code=';
    }

    public function getRepresentativeEmail(): string
    {
        return app(RepresentativeSettings::class)->email;
    }

    public function getBankDetails(): array
    {
        $settings = app(BankSettings::class);
        return [
            'iban' => $settings->iban ?? '',
            'bic' => $settings->bic ?? '',
            'account_holder' => $settings->account_holder ?? '',
        ];
    }

    public function getPhase1End(): string
    {
        return app(GeneralSettings::class)->phase_1_end->format('d.m.Y');
    }

    public function getPhase2End(): string
    {
        return app(GeneralSettings::class)->phase_2_end->format('d.m.Y');
    }

    public function getPhase2PdfData(array $codes): array
    {
        $cleanCodes = collect($codes)
            ->filter(fn ($c) => is_string($c) && trim($c) !== '')
            ->map(fn ($c) => trim((string) $c))
            ->unique()
            ->values()
            ->all();

        if (empty($cleanCodes)) {
            return ['status' => 'ok', 'data' => new stdClass()];
        }

        $voters = Voter::query()
            ->whereIn('code', $cleanCodes)
            ->whereNotNull('priority_id')
            ->with([
                'finalPriority.activity:id,name,template_description,template_terms,base_price',
                'finalPriority.fields.field',
            ])
            ->get();

        $data = [];
        foreach ($voters as $voter) {
            $priority = $voter->finalPriority;
            $activity = $priority?->activity;
            if (!$priority || !$activity) {
                continue;
            }
            $data[$voter->code] = [
                'activity' => [
                    'name' => (string) $activity->name,
                    'description' => (string) ($activity->template_description ?? ''),
                    'terms' => (string) ($activity->template_terms ?? ''),
                ],
                'price' => $priority->calculatePrice(),
            ];
        }

        return ['status' => 'ok', 'data' => (object) $data];
    }

    public function getActivitiesList(): array
    {
        $rows = DB::table('activities')
            ->select('id', 'name')
            ->orderBy('name')
            ->get()
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name])
            ->values()
            ->all();
        return ['status' => 'ok', 'activities' => $rows,];
    }

    public function getActivityDebugInfo(int $activityId): array
    {
        $activity = DB::table('activities')
            ->select('id', 'name', 'template_description', 'template_terms', 'base_price')
            ->where('id', $activityId)
            ->first();

        if (!$activity) {
            return [
                'status' => 'error',
                'message' => 'Activity not found.',
                'activity' => null,
            ];
        }

        return [
            'status' => 'ok',
            'activity' => [
                'id' => (int) $activity->id,
                'name' => (string) $activity->name,
                'description' => (string) ($activity->template_description ?? ''),
                'terms' => (string) ($activity->template_terms ?? ''),
                'base_price' => is_null($activity->base_price) ? null : (float) $activity->base_price,
            ],
        ];
    }

    public function distributePriorities(?int $fallbackActivityId = null): array
    {
        if (!$fallbackActivityId) {
            return ['status' => 'noop'];
        }

        $fallbackExists = DB::table('activities')->where('id', $fallbackActivityId)->exists();
        if (!$fallbackExists) {
            return ['status' => 'error', 'message' => 'Fallback activity not found.'];
        }

        $phase1End = app(GeneralSettings::class)->phase_1_end;
        if (!$phase1End) {
            return ['status' => 'error', 'message' => 'Phase 1 end date is not set.'];
        }

        $phase1End = $phase1End->copy()->endOfDay();
        $earlyVoterIds = DB::table('voters')
            ->whereNotNull('voted_at')
            ->where('voted_at', '<=', $phase1End)
            ->whereNull('priority_id')
            ->pluck('id')
            ->all();
        $lateVoterIds = DB::table('voters')
            ->whereNotNull('voted_at')
            ->where('voted_at', '>', $phase1End)
            ->whereNull('priority_id')
            ->pluck('id')
            ->all();
        $noVoteVoterIds = DB::table('voters')
            ->whereNull('voted_at')
            ->whereNull('priority_id')
            ->pluck('id')
            ->all();

        shuffle($earlyVoterIds);
        shuffle($lateVoterIds);
        shuffle($noVoteVoterIds);

        $orderedVoterIds = array_merge($earlyVoterIds, $lateVoterIds, $noVoteVoterIds);
        $skipped = DB::table('voters')->whereNotNull('priority_id')->count();
        if (empty($orderedVoterIds)) {
            return [
                'status' => 'ok',
                'assigned' => 0,
                'skipped' => $skipped,
                'failed' => 0,
                'failedCodes' => [],
            ];
        }

        $activityCaps = [];
        $activityCapRows = DB::table('activities')->pluck('max_participants', 'id');
        foreach ($activityCapRows as $id => $cap) {
            $activityCaps[(int) $id] = is_null($cap) ? null : (int) $cap;
        }

        $activityCounts = [];
        $countRows = DB::table('voters')
            ->join('voter_priorities', 'voter_priorities.id', '=', 'voters.priority_id')
            ->select('voter_priorities.activity_id', DB::raw('count(*) as cnt'))
            ->groupBy('voter_priorities.activity_id')
            ->get();
        foreach ($countRows as $row) {
            $activityCounts[(int) $row->activity_id] = (int) $row->cnt;
        }

        $voterCodes = DB::table('voters')
            ->whereIn('id', $orderedVoterIds)
            ->pluck('code', 'id')
            ->all();

        $prioritiesByVoter = [];
        $priorityRows = DB::table('voter_priorities')
            ->whereIn('voter_id', $orderedVoterIds)
            ->orderBy('voter_id')
            ->orderBy('priority')
            ->select('id', 'voter_id', 'activity_id', 'priority')
            ->get();
        foreach ($priorityRows as $row) {
            $vid = (int) $row->voter_id;
            if (!isset($prioritiesByVoter[$vid])) {
                $prioritiesByVoter[$vid] = [];
            }
            $prioritiesByVoter[$vid][] = [
                'id' => (int) $row->id,
                'activity_id' => (int) $row->activity_id,
                'priority' => (int) $row->priority,
            ];
        }

        $fallbackFieldDefaults = $this->getFallbackFieldDefaults($fallbackActivityId);
        $assigned = 0;
        $failedCodes = [];
        DB::transaction(function () use ($earlyVoterIds, $lateVoterIds, $noVoteVoterIds, $fallbackActivityId, $activityCaps,
            &$activityCounts, &$prioritiesByVoter, $voterCodes, $fallbackFieldDefaults, &$assigned, &$failedCodes
        ): void {
            $this->assignVotersByPriority($earlyVoterIds, true, $fallbackActivityId, $activityCounts,
                $activityCaps, $prioritiesByVoter, $voterCodes, $fallbackFieldDefaults, $assigned, $failedCodes
            );
            $this->assignVotersByPriority($lateVoterIds, true, $fallbackActivityId, $activityCounts,
                $activityCaps, $prioritiesByVoter, $voterCodes, $fallbackFieldDefaults, $assigned, $failedCodes
            );
            $this->assignVotersByPriority(
                $noVoteVoterIds, false, $fallbackActivityId, $activityCounts, $activityCaps,
                $prioritiesByVoter, $voterCodes, $fallbackFieldDefaults, $assigned, $failedCodes
            );
        });

        return [
            'status' => 'ok',
            'assigned' => $assigned,
            'skipped' => $skipped,
            'failed' => count($failedCodes),
            'failedCodes' => $failedCodes,
        ];
    }

    private function assignVotersByPriority(array $voterIds, bool $usePriorities, int $fallbackActivityId,
        array &$activityCounts, array $activityCaps, array &$prioritiesByVoter, array $voterCodes,
        array $fallbackFieldDefaults, int &$assigned, array &$failedCodes
    ): void {
        foreach ($voterIds as $voterId) {
            $voterId = (int) $voterId;
            $selectedPriorityId = null;

            if ($usePriorities) {
                foreach ($prioritiesByVoter[$voterId] ?? [] as $priority) {
                    $activityId = (int) ($priority['activity_id'] ?? 0);
                    if ($activityId && $this->canAssignActivity($activityId, $activityCounts, $activityCaps)) {
                        $selectedPriorityId = (int) $priority['id'];
                        $activityCounts[$activityId] = ($activityCounts[$activityId] ?? 0) + 1;
                        break;
                    }
                }
            }

            if (!$selectedPriorityId) {
                if ($this->canAssignActivity($fallbackActivityId, $activityCounts, $activityCaps)) {
                    $selectedPriorityId = $this->getOrCreateFallbackPriorityId(
                        $voterId,
                        $fallbackActivityId,
                        $prioritiesByVoter,
                        $fallbackFieldDefaults
                    );
                    if ($selectedPriorityId) {
                        $activityCounts[$fallbackActivityId] = ($activityCounts[$fallbackActivityId] ?? 0) + 1;
                    }
                }
            }

            if ($selectedPriorityId) {
                DB::table('voters')
                    ->where('id', $voterId)
                    ->update(['priority_id' => $selectedPriorityId]);
                $assigned++;
            } else {
                $failedCodes[] = (string) ($voterCodes[$voterId] ?? $voterId);
            }
        }
    }

    private function canAssignActivity(int $activityId, array $activityCounts, array $activityCaps): bool
    {
        $cap = $activityCaps[$activityId] ?? null;
        if ($cap === null) {
            return true;
        }
        if ($cap <= 0) {
            return false;
        }
        return ($activityCounts[$activityId] ?? 0) < $cap;
    }

    private function getOrCreateFallbackPriorityId(
        int $voterId,
        int $fallbackActivityId,
        array &$prioritiesByVoter,
        array $fallbackFieldDefaults
    ): ?int {
        $current = $prioritiesByVoter[$voterId] ?? [];
        foreach ($current as $priority) {
            if ((int) ($priority['activity_id'] ?? 0) === $fallbackActivityId) {
                return (int) $priority['id'];
            }
        }

        $nextPriority = 0;
        if (!empty($current)) {
            $last = end($current);
            $lastPriority = (int) ($last['priority'] ?? count($current) - 1);
            $nextPriority = $lastPriority + 1;
        }

        $newId = DB::table('voter_priorities')->insertGetId([
            'voter_id' => $voterId,
            'activity_id' => $fallbackActivityId,
            'priority' => $nextPriority,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if (!empty($fallbackFieldDefaults)) {
            $this->createFallbackFieldDefaults($newId, $fallbackFieldDefaults);
        }

        $prioritiesByVoter[$voterId][] = [
            'id' => $newId,
            'activity_id' => $fallbackActivityId,
            'priority' => $nextPriority,
        ];

        return $newId;
    }

    private function getFallbackFieldDefaults(int $activityId): array
    {
        $fields = DB::table('activity_fields')
            ->where('activity_id', $activityId)
            ->where('type', ActivityFieldType::Select->value)
            ->whereNotNull('default_value')
            ->select('id', 'options', 'default_value')
            ->get();

        $defaults = [];
        foreach ($fields as $field) {
            $defaultLabel = trim((string) $field->default_value);
            if ($defaultLabel === '') {
                continue;
            }
            $optionsRaw = trim((string) ($field->options ?? ''), " \t\n\r\0\x0B\"'");
            $parts = $optionsRaw === '' ? [] : explode(';', $optionsRaw);
            for ($i = 0; $i < count($parts); $i += 2) {
                $label = $parts[$i] ?? null;
                if ($label === null) {
                    continue;
                }
                $label = trim((string) $label, " \t\n\r\0\x0B\"'");
                if ($label === $defaultLabel) {
                    $defaults[(int) $field->id] = [
                        'index' => (int) ($i / 2),
                        'label' => $label,
                    ];
                    break;
                }
            }
        }

        return $defaults;
    }

    private function createFallbackFieldDefaults(int $priorityId, array $defaults): void
    {
        if (empty($defaults)) {
            return;
        }
        $rows = [];
        foreach ($defaults as $fieldId => $payload) {
            $rows[] = [
                'priority_id' => $priorityId,
                'activity_field_id' => (int) $fieldId,
                'value' => json_encode([
                    'index' => (int) $payload['index'],
                    'label' => (string) $payload['label'],
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        if (!empty($rows)) {
            DB::table('voter_activity_fields')->insert($rows);
        }
    }
}
