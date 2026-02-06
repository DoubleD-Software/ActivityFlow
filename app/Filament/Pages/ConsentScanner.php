<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

class ConsentScanner extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;
    protected static ?string $navigationLabel = 'Consent Scanner';
    protected static ?string $title = 'Consent Scanner';
    protected string $view = 'filament.pages.consent-scanner';

    public function getConsentSyncData(): array
    {
        $rows = DB::table('voters')
            ->leftJoin('voter_priorities', 'voter_priorities.id', '=', 'voters.priority_id')
            ->leftJoin('activities', 'activities.id', '=', 'voter_priorities.activity_id')
            ->select('voters.code', 'voters.consent_received_at', 'activities.name as activity_name')
            ->orderBy('voters.code')
            ->get();

        $data = $rows->map(fn ($row) => [
            'code' => (string) $row->code,
            'activity' => $row->activity_name ? (string) $row->activity_name : '',
            'consent_received_at' => $row->consent_received_at ? (string) $row->consent_received_at : null,
        ])->all();

        return [
            'status' => 'ok',
            'rows' => $data,
        ];
    }

    public function syncConsentCodes(array $codes): array
    {
        $clean = collect($codes)
            ->filter(fn ($code) => is_string($code) && trim($code) !== '')
            ->map(fn ($code) => trim((string) $code))
            ->unique()
            ->values();

        if ($clean->isEmpty()) {
            return [
                'status' => 'ok',
                'updated' => 0,
            ];
        }

        $now = now();
        $updated = DB::table('voters')
            ->whereIn('code', $clean->all())
            ->update([
                'consent_received_at' => $now,
                'updated_at' => $now,
            ]);

        return [
            'status' => 'ok',
            'updated' => $updated,
        ];
    }
}
