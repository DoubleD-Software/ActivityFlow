<?php

namespace App\Filament\Resources\Voters\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class VotersTable
{
    public static function configure(Table $table): Table
    {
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
                TextColumn::make('amount_paid')
                    ->numeric()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->suffix(' €')
                    ->sortable(),
                TextColumn::make('voted_at')
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                TextColumn::make('paid_at')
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
