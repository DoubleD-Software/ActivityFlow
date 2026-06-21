<?php

namespace App\Filament\Pages;

use App\Enums\LocaleEnum;
use App\Enums\PhaseEnum;
use App\Settings\GeneralSettings;
use BackedEnum;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class General extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;
    protected static string|null|\UnitEnum $navigationGroup = 'Settings';

    protected static string $settings = GeneralSettings::class;

    public function form(Schema $schema): Schema
    {
        $priceSuffix = app(GeneralSettings::class)->price_suffix;

        return $schema
            ->components([
                TextInput::make('event_name')
                    ->required(),
                Select::make('locale')
                    ->options(LocaleEnum::class)
                    ->required(),
                Select::make('phase')
                    ->helperText('The current phase, independent of the phase dates.')
                    ->options(PhaseEnum::class)
                    ->required(),
                TextInput::make('priority_count')
                    ->helperText('How many priorities the voters can select.')
                    ->numeric()
                    ->minValue(1)
                    ->required(),
                Toggle::make('show_activity_overview')
                    ->helperText('Show activity overview before priority selection.'),
                Toggle::make('searchable_priority_selects')
                    ->helperText('Use searchable priority selects.'),
                Toggle::make('require_privacy_policy_acceptance')
                    ->helperText('Require privacy policy acceptance on login.'),
                TextInput::make('price_suffix')
                    ->helperText('Currency suffix for prices.')
                    ->maxLength(16)
                    ->required(),
                TextInput::make('phase_1_price')
                    ->label('Global phase 1 price')
                    ->helperText('If set, this price will be used in phase 1 for every voter, regardless of activity.')
                    ->numeric()
                    ->minValue(0)
                    ->suffix($priceSuffix)
                    ->required(),
                TextInput::make('code_pattern')
                    ->helperText('Pattern to generate voter codes like [ACDEFGHJKLMNPQRSTUVWXYZ]{3}[2345679]{3}.')
                    ->required(),
                $this->properDatePicker('phase_1_end'),
                $this->properDatePicker('phase_2_end'),
            ]);
    }

    protected function properDatePicker(string $name): DatePicker
    {
        return DatePicker::make($name)
            ->required()
            ->native(false)
            ->displayFormat('d.m.Y')
            ->dehydrateStateUsing(
                fn ($state) => $state ? Carbon::parse($state) : null
            );
    }
}
