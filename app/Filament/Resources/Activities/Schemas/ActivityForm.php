<?php

namespace App\Filament\Resources\Activities\Schemas;

use App\Enums\ActivityFieldType;
use App\Models\ActivityField;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
                    ->suffix(' €'),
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
                                ActivityFieldType::Select->value => 'Dropdown Select',
                                ActivityFieldType::Textarea->value => 'Textarea',
                                ActivityFieldType::Number->value => 'Number Input',
                            ])
                            ->reactive()
                            ->required(),
                        TextInput::make('price_modifier')
                            ->numeric()
                            ->prefix('$')
                            ->visible(fn($get) => $get('type') !== ActivityFieldType::Select->value),
                        TextInput::make('options')
                            ->label('Select Options (value,modifier;value,modifier...)')
                            ->placeholder('By Train,2;By Plane,55')
                            ->required()
                            ->visible(fn($get) => $get('type') === ActivityFieldType::Select->value),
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
