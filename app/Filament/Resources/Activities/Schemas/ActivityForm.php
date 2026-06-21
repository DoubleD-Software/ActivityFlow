<?php

namespace App\Filament\Resources\Activities\Schemas;

use App\Enums\ActivityFieldType;
use App\Settings\GeneralSettings;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ActivityForm
{
    public static function configure(Schema $schema): Schema
    {
        $priceSuffix = app(GeneralSettings::class)->price_suffix;

        return $schema
            ->components([
                TextInput::make('name')
                    ->unique()
                    ->required(),
                TextInput::make('base_price')
                    ->numeric()
                    ->suffix($priceSuffix),
                TextInput::make('operating_cost')
                    ->numeric()
                    ->hint('The price for the entire activity, is used to calculate the financial overview of this event.')
                    ->suffix($priceSuffix),
                Textarea::make('description')
                    ->autosize(),
                Textarea::make('template_description')
                    ->autosize(),
                Textarea::make('terms')
                    ->autosize(),
                Textarea::make('template_terms')
                    ->autosize(),
                FileUpload::make('info_file')
                    ->disk('public')
                    ->directory('activities')
                    ->acceptedFileTypes(['application/pdf'])
                    ->nullable(),
                TextInput::make('max_participants')
                    ->numeric(),
                Repeater::make('fields')
                    ->relationship()
                    ->schema([
                        TextInput::make('label')
                            ->required(),
                        Select::make('type')
                            ->options([
                                ActivityFieldType::Text->value => 'Text Input',
                                ActivityFieldType::Boolean->value => 'Yes/No',
                                ActivityFieldType::Select->value => 'Select',
                                ActivityFieldType::Textarea->value => 'Textarea',
                                ActivityFieldType::Number->value => 'Number Input',
                            ])
                            ->reactive()
                            ->required(),
                        TextInput::make('price_modifier')
                            ->numeric()
                            ->suffix($priceSuffix)
                            ->visible(fn($get) => $get('type') !== ActivityFieldType::Select->value),
                        Repeater::make('options')
                            ->relationship('options')
                            ->label('Select options')
                            ->schema([
                                Hidden::make('id'),
                                TextInput::make('label')
                                    ->columnSpan(3)
                                    ->required(),
                                TextInput::make('price_modifier')
                                    ->columnSpan(1)
                                    ->numeric()
                                    ->default(0)
                                    ->required()
                                    ->suffix($priceSuffix),
                            ])
                            ->columns(4)
                            ->minItems(1)
                            ->defaultItems(1)
                            ->addActionLabel('Add option')
                            ->grid(1)
                            ->visible(fn($get) => $get('type') === ActivityFieldType::Select->value),
                        Select::make('default_value')
                            ->label('Default value')
                            ->placeholder('No default')
                            ->native(false)
                            ->options(function (Get $get): array {
                                $options = $get('options') ?? [];
                                if (!is_array($options)) {
                                    return [];
                                }
                                return collect($options)
                                    ->filter(fn ($option) => !blank($option['id'] ?? null) && !blank($option['label'] ?? null))
                                    ->mapWithKeys(fn ($option) => [(string) $option['id'] => (string) $option['label']])
                                    ->all();
                            })
                            ->helperText('For new select options, save the activity first so option IDs exist.')
                            ->visible(fn($get) => $get('type') === ActivityFieldType::Select->value),
                        TextInput::make('default_value')
                            ->label('Default value')
                            ->visible(fn($get) => $get('type') !== ActivityFieldType::Select->value),
                        Toggle::make('required'),
                    ])
                    ->columnSpan('full')
                    ->grid()
                    ->orderColumn()
                    ->default([])
                    ->addActionLabel('Add Field'),
            ]);
    }
}
