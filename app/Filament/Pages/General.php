<?php

namespace App\Filament\Pages;

use App\Enums\LocaleEnum;
use App\Enums\PhaseEnum;
use App\Settings\GeneralSettings;
use BackedEnum;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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
                Textarea::make('general_terms')
                    ->autosize()
                    ->required(),
                Select::make('locale')
                    ->options(LocaleEnum::class)
                    ->required(),
                Select::make('phase')
                    ->options(PhaseEnum::class)
                    ->required(),
                TextInput::make('priority_count')
                    ->numeric()
                    ->minValue(1)
                    ->required(),
                Toggle::make('show_activity_overview')
                    ->label('Show activity overview before priority selection.'),
                Toggle::make('searchable_priority_selects')
                    ->label('Use searchable priority selects.'),
                Toggle::make('require_privacy_policy_acceptance')
                    ->label('Require privacy policy acceptance on login.'),
                TextInput::make('price_suffix')
                    ->label('Price suffix')
                    ->maxLength(16)
                    ->required(),
                TextInput::make('phase_1_price')
                    ->label('Global phase 1 price')
                    ->numeric()
                    ->minValue(0)
                    ->suffix($priceSuffix)
                    ->required(),
                TextInput::make('code_pattern')
                    ->label('Code pattern')
                    ->helperText('Pattern like [ACDEFGHJKLMNPQRSTUVWXYZ]{3}[2345679]{3}.')
                    ->required(),
                $this->properDatePicker('phase_1_end'),
                $this->properDatePicker('phase_2_end'),
                Textarea::make('phase_1_generator')
                    ->autosize()
                    ->required(),
                Textarea::make('phase_2_generator')
                    ->autosize()
                    ->required(),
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
