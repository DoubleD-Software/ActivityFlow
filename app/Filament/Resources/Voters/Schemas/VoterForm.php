<?php

namespace App\Filament\Resources\Voters\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class VoterForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->required(),
                Select::make('activity_id')
                    ->relationship('activity', 'name')
                    ->searchable(),
                DateTimePicker::make('voted_at')
                    ->native(false),
                DateTimePicker::make('paid_at')
                    ->native(false),
                TextInput::make('amount_paid')
                    ->numeric()
                    ->prefix('$'),
            ]);
    }
}
