<?php

namespace App\Filament\Resources\Activities\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ActivityForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->unique()
                    ->required(),
                TextInput::make('base_price')
                    ->numeric()
                    ->prefix('$'),
                Textarea::make('description')
                    ->autosize(),
                Textarea::make('terms')
                    ->autosize(),
            ]);
    }
}
