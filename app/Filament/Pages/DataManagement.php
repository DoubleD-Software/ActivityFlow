<?php

namespace App\Filament\Pages;

use App\Services\Distribution\PriorityDistributionService;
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
                Select::make('distribution_strategy')
                    ->label('Distribution strategy')
                    ->options([
                        PriorityDistributionService::STRATEGY_OPTIMIZED => 'Balanced priority matching',
                        PriorityDistributionService::STRATEGY_SEQUENTIAL => 'First-come randomized',
                    ])
                    ->default(PriorityDistributionService::STRATEGY_OPTIMIZED)
                    ->native(false)
                    ->required(),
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
                $strategy = (string) ($data['distribution_strategy'] ?? PriorityDistributionService::STRATEGY_OPTIMIZED);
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

                $res = $this->distributePriorities($activityIds, $anyFallbackActivity, $strategy);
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
                $message .= sprintf(
                    ' Voters receiving one of their selected priorities: %.1f%% (%d/%d).',
                    $res['percentage'],
                    $res['selected'],
                    $res['voted']
                );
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

    public function distributePriorities(
        int|array|null $fallbackActivityIds = null,
        bool $anyFallbackActivity = false,
        string $strategy = PriorityDistributionService::STRATEGY_SEQUENTIAL
    ): array
    {
        return app(PriorityDistributionService::class)->distribute(
            $fallbackActivityIds,
            $anyFallbackActivity,
            $strategy
        );
    }
}
