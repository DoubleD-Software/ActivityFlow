<?php

namespace App\Filament\Resources\Voters\Pages;

use App\Filament\Resources\Voters\VoterResource;
use Filament\Actions\DeleteAction;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditVoter extends EditRecord
{
    protected static string $resource = VoterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('wipeVote')
                ->label('Reset vote')
                ->color('danger')
                ->icon('heroicon-o-arrow-path')
                ->requiresConfirmation()
                ->modalHeading('Reset vote data?')
                ->modalDescription(
                    'This will clear the vote timestamp, all priorities
                    and their answers, and the final selection for ' . $this->record->code . '. This cannot be undone.'
                )
                ->action(function (): void {
                    $voter = $this->record;
                    $voter->update(['voted_at' => null, 'priority_id' => null,]);
                    $voter->priorities()->delete();
                    $this->record->refresh();
                    $this->fillForm();
                    Notification::make()->title('Vote data reset for ' . $this->record->code)->success()->send();
                }),
            DeleteAction::make()->icon('heroicon-o-trash'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
