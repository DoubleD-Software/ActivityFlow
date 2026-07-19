<?php

namespace App\Filament\Pages;

use App\Enums\ActivityFieldType;
use App\Settings\GeneralSettings;
use Filament\Actions\Action;
use Filament\Schemas\Components\Actions as SchemaActions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Size;
use Illuminate\Support\Facades\DB;

class DataManagement extends Page
{
    protected static string|null|\BackedEnum $navigationIcon = Heroicon::OutlinedCog6Tooth;
    protected static string|null|\UnitEnum $navigationGroup = 'Management';

    public function deleteAllCodes(): void
    {
        DB::table('voters')->truncate();
        Notification::make()
            ->title('All codes deleted')
            ->success()
            ->send();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Distribution')
                ->description('Assign final activities to voters based on their priorities.')
                ->schema([
                    SchemaActions::make([
                        $this->distributeAction(),
                    ])
                        ->fullWidth()
                        ->alignment(Alignment::Center),
                ]),
            Section::make('Reset & Delete')
                ->description('Destructive actions that affect all voters.')
                ->schema([
                    Grid::make(['default' => 1, 'sm' => 2, 'lg' => 3])
                        ->schema([
                            SchemaActions::make([$this->resetAllDistributionsAction()])
                                ->fullWidth()
                                ->alignment(Alignment::Center),
                            SchemaActions::make([$this->resetFallbackDistributionsAction()])
                                ->fullWidth()
                                ->alignment(Alignment::Center),
                            SchemaActions::make([$this->resetAllVotesAction()])
                                ->fullWidth()
                                ->alignment(Alignment::Center),
                            SchemaActions::make([$this->resetAllPaymentsAction()])
                                ->fullWidth()
                                ->alignment(Alignment::Center),
                            SchemaActions::make([$this->resetAllConsentAction()])
                                ->fullWidth()
                                ->alignment(Alignment::Center),
                            SchemaActions::make([$this->deleteAllCodesAction()])
                                ->fullWidth()
                                ->alignment(Alignment::Center),
                        ]),
                ]),
        ]);
    }

    protected function distributeAction(): Action
    {
        return Action::make('distributePriorities')
            ->label('Distribute priorities')
            ->icon('heroicon-m-arrow-path')
            ->size(Size::Large)
            ->form([
                Toggle::make('any_fallback_activity')
                    ->label('Any fallback activity')
                    ->helperText('Use any activity with available capacity as a fallback.')
                    ->live(),
                Select::make('fallback_activity_ids')
                    ->label('Fallback activities')
                    ->options(fn () => DB::table('activities')->orderBy('name')->pluck('name', 'id')->all())
                    ->multiple()
                    ->searchable()
                    ->required(fn (Get $get): bool => ! $get('any_fallback_activity'))
                    ->visible(fn (Get $get): bool => ! $get('any_fallback_activity')),
            ])
            ->action(function (array $data): void {
                $anyFallbackActivity = (bool) ($data['any_fallback_activity'] ?? false);
                $activityIds = array_values(array_filter(array_map(
                    'intval',
                    $data['fallback_activity_ids'] ?? []
                )));
                if (! $anyFallbackActivity && empty($activityIds)) {
                    Notification::make()
                        ->title('Fallback activities required')
                        ->danger()
                        ->send();
                    return;
                }

                $res = $this->distributePriorities($activityIds, $anyFallbackActivity);
                if (!is_array($res) || ($res['status'] ?? 'error') !== 'ok') {
                    $message = $res['message'] ?? 'Unexpected response while distributing priorities.';
                    Notification::make()
                        ->title('Distribution failed')
                        ->danger()
                        ->body($message)
                        ->send();
                    return;
                }

                $assigned = (int) ($res['assigned'] ?? 0);
                $failed = (int) ($res['failed'] ?? 0);
                $skipped = (int) ($res['skipped'] ?? 0);
                $message = "Assigned {$assigned} voters. Failed: {$failed}.";
                if ($skipped > 0) {
                    $message .= " Skipped (already assigned): {$skipped}.";
                }
                $failedCodes = $res['failedCodes'] ?? [];
                if (is_array($failedCodes) && count($failedCodes) > 0) {
                    $list = array_slice($failedCodes, 0, 10);
                    $suffix = count($failedCodes) > 10 ? '…' : '';
                    $message .= ' Failed codes: ' . implode(', ', $list) . $suffix;
                }

                Notification::make()
                    ->title('Distribution complete')
                    ->success()
                    ->body($message)
                    ->send();
            });
    }

    protected function deleteAllCodesAction(): Action
    {
        return Action::make('deleteAllCodes')
            ->label('Delete all codes')
            ->icon('heroicon-m-trash')
            ->color('danger')
            ->size(Size::Large)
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
            });
    }

    protected function resetAllDistributionsAction(): Action
    {
        return Action::make('resetAllDistributions')
            ->label('Reset all distributions')
            ->icon('heroicon-m-arrow-path')
            ->color('danger')
            ->size(Size::Large)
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
                DB::table('voter_priorities')
                    ->where('fallback', true)
                    ->delete();
                Notification::make()->title('All distributions reset')->success()->send();
            });
    }

    protected function resetFallbackDistributionsAction(): Action
    {
        return Action::make('resetFallbackDistributions')
            ->label('Reset fallback distributions')
            ->icon('heroicon-m-arrow-uturn-left')
            ->color('danger')
            ->size(Size::Large)
            ->requiresConfirmation()
            ->modalHeading('Reset fallback distributions?')
            ->modalDescription('This will clear final assignments that use generated fallback priorities and delete those fallback priorities. Regular voted priorities stay unchanged.')
            ->modalSubmitActionLabel('Yes, reset fallback distributions')
            ->action(function (): void {
                DB::transaction(function (): void {
                    DB::table('voters')
                        ->whereIn('priority_id', function ($query) {
                            $query->select('id')
                                ->from('voter_priorities')
                                ->where('fallback', true);
                        })
                        ->update(['priority_id' => null]);

                    DB::table('voter_priorities')
                        ->where('fallback', true)
                        ->delete();
                });

                Notification::make()->title('Fallback distributions reset')->success()->send();
            });
    }

    protected function resetAllVotesAction(): Action
    {
        return Action::make('resetAllVotes')
            ->label('Reset all votes')
            ->icon('heroicon-m-exclamation-triangle')
            ->color('danger')
            ->size(Size::Large)
            ->requiresConfirmation()
            ->modalHeading('Reset all votes?')
            ->modalDescription('This will clear all voting timestamps and priorities for every voter. This cannot
                    be undone and is destructive.')
            ->modalSubmitActionLabel('Yes, reset votes')
            ->action(function (): void {
                DB::table('voters')->update(['voted_at' => null, 'priority_id' => null]);
                DB::table('voter_priorities')->truncate();
                Notification::make()->title('All votes reset')->success()->send();
            });
    }

    protected function resetAllPaymentsAction(): Action
    {
        return Action::make('resetAllPayments')
            ->label('Reset all payments')
            ->icon('heroicon-m-banknotes')
            ->color('danger')
            ->size(Size::Large)
            ->requiresConfirmation()
            ->modalHeading('Reset all payments?')
            ->modalDescription('This will clear the paid timestamp and amount for every voter. This cannot be undone.')
            ->modalSubmitActionLabel('Yes, reset payments')
            ->action(function (): void {
                DB::table('voters')->update([
                    'paid_at' => null,
                    'amount_paid' => null,
                ]);
                Notification::make()->title('All payments reset')->success()->send();
            });
    }

    protected function resetAllConsentAction(): Action
    {
        return Action::make('resetAllConsent')
            ->label('Reset all consent')
            ->icon('heroicon-m-clipboard-document-check')
            ->color('danger')
            ->size(Size::Large)
            ->requiresConfirmation()
            ->modalHeading('Reset all consent?')
            ->modalDescription('This will clear the consent received timestamp for every voter. This cannot be undone.')
            ->modalSubmitActionLabel('Yes, reset consent')
            ->action(function (): void {
                DB::table('voters')->update([
                    'consent_received_at' => null,
                ]);
                Notification::make()->title('All consent reset')->success()->send();
            });
    }


    public function distributePriorities(int|array|null $fallbackActivityIds = null, bool $anyFallbackActivity = false): array
    {
        $fallbackActivityIds = is_array($fallbackActivityIds)
            ? $fallbackActivityIds
            : [$fallbackActivityIds];
        $fallbackActivityIds = array_values(array_unique(array_filter(
            array_map('intval', $fallbackActivityIds),
            fn (int $activityId): bool => $activityId > 0
        )));

        if ($anyFallbackActivity) {
            $fallbackActivityIds = DB::table('activities')->pluck('id')->all();
        } else {
            $fallbackActivityIds = DB::table('activities')
                ->whereIn('id', $fallbackActivityIds)
                ->pluck('id')
                ->all();
        }
        $fallbackActivityIds = array_map('intval', $fallbackActivityIds);

        if (empty($fallbackActivityIds)) {
            return ['status' => 'error', 'message' => 'At least one fallback activity must be selected.'];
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

        $fallbackFieldDefaults = [];
        foreach ($fallbackActivityIds as $fallbackActivityId) {
            $fallbackFieldDefaults[$fallbackActivityId] = $this->getFallbackFieldDefaults($fallbackActivityId);
        }
        $assigned = 0;
        $failedCodes = [];
        DB::transaction(function () use ($earlyVoterIds, $lateVoterIds, $noVoteVoterIds, $fallbackActivityIds, $activityCaps,
            &$activityCounts, &$prioritiesByVoter, $voterCodes, $fallbackFieldDefaults, &$assigned, &$failedCodes
        ): void {
            $this->assignVotersByPriority($earlyVoterIds, true, $fallbackActivityIds, $activityCounts,
                $activityCaps, $prioritiesByVoter, $voterCodes, $fallbackFieldDefaults, $assigned, $failedCodes
            );
            $this->assignVotersByPriority($lateVoterIds, true, $fallbackActivityIds, $activityCounts,
                $activityCaps, $prioritiesByVoter, $voterCodes, $fallbackFieldDefaults, $assigned, $failedCodes
            );
            $this->assignVotersByPriority(
                $noVoteVoterIds, false, $fallbackActivityIds, $activityCounts, $activityCaps,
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

    private function assignVotersByPriority(array $voterIds, bool $usePriorities, array $fallbackActivityIds,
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

            if (! $selectedPriorityId) {
                $shuffledFallbackActivityIds = $fallbackActivityIds;
                shuffle($shuffledFallbackActivityIds);
                foreach ($shuffledFallbackActivityIds as $fallbackActivityId) {
                    if (! $this->canAssignActivity($fallbackActivityId, $activityCounts, $activityCaps)) {
                        continue;
                    }

                    $selectedPriorityId = $this->getOrCreateFallbackPriorityId(
                        $voterId,
                        $fallbackActivityId,
                        $prioritiesByVoter,
                        $fallbackFieldDefaults[$fallbackActivityId] ?? []
                    );
                    if ($selectedPriorityId) {
                        $activityCounts[$fallbackActivityId] = ($activityCounts[$fallbackActivityId] ?? 0) + 1;
                        break;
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
            'fallback' => true,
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
            'fallback' => true,
        ];

        return $newId;
    }

    private function getFallbackFieldDefaults(int $activityId): array
    {
        $fields = DB::table('activity_fields')
            ->where('activity_id', $activityId)
            ->where('type', ActivityFieldType::Select->value)
            ->whereNotNull('default_value')
            ->select('id', 'default_value')
            ->get();

        $defaults = [];
        foreach ($fields as $field) {
            $optionId = (int) $field->default_value;
            if (!$optionId) {
                continue;
            }
            $optionExists = DB::table('activity_field_options')
                ->where('id', $optionId)
                ->where('activity_field_id', (int) $field->id)
                ->exists();
            if ($optionExists) {
                $defaults[(int) $field->id] = $optionId;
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
        foreach ($defaults as $fieldId => $optionId) {
            $rows[] = [
                'priority_id' => $priorityId,
                'activity_field_id' => (int) $fieldId,
                'value' => (string) $optionId,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        if (!empty($rows)) {
            DB::table('voter_activity_fields')->insert($rows);
        }
    }
}
