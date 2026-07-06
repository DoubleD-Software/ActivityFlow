<?php

namespace App\Filament\Pages;

use App\Settings\ContentSettings;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class Content extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;
    protected static string|null|\UnitEnum $navigationGroup = 'Settings';

    protected static string $settings = ContentSettings::class;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                FileUpload::make('info_file')
                    ->disk('public')
                    ->directory('activities')
                    ->acceptedFileTypes(['application/pdf'])
                    ->nullable(),
                Textarea::make('general_terms')
                    ->helperText('General terms and conditions displayed alongside activity specific ones when voting.')
                    ->autosize()
                    ->required(),
                Textarea::make('phase_1_generator')
                    ->helperText('Typst source for the phase 1 PDFs.')
                    ->autosize()
                    ->required(),
                Textarea::make('phase_2_generator')
                    ->helperText('Typst source for the phase 2 PDFs.')
                    ->autosize()
                    ->required(),
                Textarea::make('privacy_policy_markdown')
                    ->helperText('Markdown for the privacy policy. Available placeholders: {{ representative_name }}, {{ representative_address }}, {{ representative_email_reveal }}.')
                    ->autosize()
                    ->required(),
            ]);
    }
}
