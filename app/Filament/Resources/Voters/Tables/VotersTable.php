<?php

namespace App\Filament\Resources\Voters\Tables;

use App\Settings\GeneralSettings;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class VotersTable
{
    public static function configure(Table $table): Table
    {
        $priceSuffix = app(GeneralSettings::class)->price_suffix;

        return $table
            ->columns([
                TextColumn::make('code')
                    ->searchable(),
                TextColumn::make('finalPriority.activity.name')
                    ->label('Activity')
                    ->sortable()
                    ->searchable(),
                IconColumn::make('is_voted')
                    ->label('Voted?')
                    ->boolean()
                    ->getStateUsing(fn ($record) => ! is_null($record->voted_at))
                    ->sortable(),
                IconColumn::make('is_paid')
                    ->label('Paid?')
                    ->boolean()
                    ->getStateUsing(fn ($record) => ! is_null($record->paid_at))
                    ->sortable(),
                IconColumn::make('is_consent_received')
                    ->label('Consent?')
                    ->boolean()
                    ->getStateUsing(fn ($record) => ! is_null($record->consent_received_at))
                    ->sortable(),
                TextColumn::make('amount_paid')
                    ->numeric()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->suffix($priceSuffix)
                    ->sortable(),
                TextColumn::make('voted_at')
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                TextColumn::make('paid_at')
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                TextColumn::make('consent_received_at')
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('voted_at')
                    ->label('Voted?')
                    ->queries(
                        true: fn ($query) => $query->whereNotNull('voted_at'),
                        false: fn ($query) => $query->whereNull('voted_at'),
                    ),
                TernaryFilter::make('paid_at')
                    ->label('Paid?')
                    ->queries(
                        true: fn ($query) => $query->whereNotNull('paid_at'),
                        false: fn ($query) => $query->whereNull('paid_at'),
                    ),
                TernaryFilter::make('consent_received_at')
                    ->label('Consent?')
                    ->queries(
                        true: fn ($query) => $query->whereNotNull('consent_received_at'),
                        false: fn ($query) => $query->whereNull('consent_received_at'),
                    ),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
