<?php

namespace App\Filament\Pages;

use App\Settings\BankSettings;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Intervention\Validation\Rules\Bic;
use Intervention\Validation\Rules\Iban;

class Bank extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;
    protected static string|null|\UnitEnum $navigationGroup = 'Settings';

    protected static string $settings = BankSettings::class;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('iban')
                    ->label('IBAN')
                    ->required()
                    ->rules([ new Iban() ]),
                TextInput::make('bic')
                    ->label('BIC')
                    ->required()
                    ->rules([ new Bic() ]),
                TextInput::make('account_holder')
                    ->required(),
            ]);
    }
}
