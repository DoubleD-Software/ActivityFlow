<?php

namespace App\Filament\Resources\Voters\Schemas;

use App\Models\Voter;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class VoterForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->required(),
                TextEntry::make('activity')
                    ->label('Activity')
                    ->state(fn (?Voter $record) =>
                        $record?->finalPriority?->activity?->name ?? '—'
                    ),
                DateTimePicker::make('voted_at')
                    ->native(false),
                DateTimePicker::make('paid_at')
                    ->native(false),
                TextInput::make('amount_paid')
                    ->numeric()
                    ->suffix(' €'),
            ]);
    }
}
