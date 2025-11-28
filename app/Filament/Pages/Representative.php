<?php

namespace App\Filament\Pages;

use App\Settings\RepresentativeSettings;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class Representative extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUser;
    protected static string|null|\UnitEnum $navigationGroup = 'Settings';

    protected static string $settings = RepresentativeSettings::class;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('email')
                    ->email()
                    ->required(),
                TextInput::make('address')
                    ->required(),
            ]);
    }
}
