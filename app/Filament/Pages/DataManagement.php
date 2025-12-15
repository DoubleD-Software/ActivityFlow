<?php

namespace App\Filament\Pages;

use App\Settings\GeneralSettings;
use App\Settings\RepresentativeSettings;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

class DataManagement extends Page
{
    protected static string|null|\BackedEnum $navigationIcon = Heroicon::OutlinedCog6Tooth;
    protected string $view = 'filament.pages.data-management';

    public function checkCodes(array $codes): array
    {
        $duplicates = DB::table('voters')
            ->whereIn('code', $codes)
            ->pluck('code')
            ->toArray();

        if (!empty($duplicates)) {
            return [
                'status' => 'error',
                'duplicates' => $duplicates,
            ];
        }

        $rows = collect($codes)->map(fn ($code) => [
            'code' => $code,
            'created_at' => now(),
            'updated_at' => now(),
        ])->toArray();

        DB::table('voters')->insert($rows);

        return [
            'status' => 'ok',
        ];
    }

    public function deleteAllCodes(): void
    {
        DB::table('voters')->truncate();
        Notification::make()
            ->title('All codes deleted')
            ->success()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('deleteAllCodes')
                ->label('Delete all codes')
                ->icon('heroicon-m-exclamation-triangle')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Delete all codes?')
                ->modalDescription('This will permanently delete all stored voter codes. This cannot be undone.')
                ->modalSubmitActionLabel('Yes, delete everything')
                ->action(function (): void {
                    DB::table('voters')->truncate();
                    Notification::make()
                        ->title('All codes deleted')
                        ->success()
                        ->send();
                }),
        ];
    }

    public function verifyCodes(array $codes): array
    {
        $serverCodes = DB::table('voters')->pluck('code')->toArray();

        $client = collect($codes)->unique()->values();
        $server = collect($serverCodes)->unique()->values();

        $missingOnServer = $client->diff($server)->values()->all();
        $extraOnServer = $server->diff($client)->values()->all();

        if (empty($missingOnServer) && empty($extraOnServer)) {
            return [
                'status' => 'ok',
            ];
        }

        return [
            'status' => 'mismatch',
            'missingOnServer' => $missingOnServer,
            'extraOnServer' => $extraOnServer,
        ];
    }


    public function getPhase1Template(): string
    {
        /** @var GeneralSettings $settings */
        $settings = app(GeneralSettings::class);
        return $settings->phase_1_generator ?? '';
    }

    public function getQRPath(): string
    {
        return config('app.url') . '/?code=';
    }

    public function getRepresentativeEmail(): string
    {
        return app(RepresentativeSettings::class)->email;
    }

    public function getPhase1End(): string
    {
        return app(GeneralSettings::class)->phase_1_end->format('d.m.Y');
    }

    public function getClassStats(array $codes): array
    {
        if (empty($codes)) {
            return [
                'status' => 'ok',
                'paid' => 0,
                'voted' => 0,
            ];
        }
        $row = DB::table('voters')
            ->whereIn('code', $codes)
            ->selectRaw('SUM(CASE WHEN paid_at IS NOT NULL THEN 1 ELSE 0 END) as paid,
                SUM(CASE WHEN voted_at IS NOT NULL THEN 1 ELSE 0 END) as voted')
            ->first();
        return [
            'status' => 'ok',
            'paid' => (int) ($row->paid ?? 0),
            'voted' => (int) ($row->voted ?? 0),
        ];
    }

    public function getVotedStates(array $codes): array
    {
        $codes = collect($codes)
            ->filter(fn ($c) => is_string($c) && trim($c) !== '')
            ->map(fn ($c) => trim($c))
            ->unique()
            ->values();
        if ($codes->isEmpty()) {
            return [
                'status' => 'ok',
                'votedByCode' => [],
            ];
        }
        $votedCodes = DB::table('voters')
            ->whereIn('code', $codes->all())
            ->whereNotNull('voted_at')
            ->pluck('code')
            ->all();
        $votedSet = array_fill_keys($votedCodes, true);
        $votedByCode = [];
        foreach ($codes as $code) {
            $votedByCode[$code] = isset($votedSet[$code]);
        }
        return [
            'status' => 'ok',
            'votedByCode' => $votedByCode,
        ];
    }
}
