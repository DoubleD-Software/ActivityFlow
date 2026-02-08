<?php

namespace App\Filament\Pages;

use App\Models\Voter;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class Upload extends Page
{
    protected static string|null|\BackedEnum $navigationIcon = Heroicon::OutlinedArrowUpTray;
    protected static string|null|\UnitEnum $navigationGroup = 'Management';
    protected string $view = 'filament.pages.upload';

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

    protected function parseBankAmount(mixed $value): ?float
    {
        if (is_null($value)) {
            return null;
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        $raw = str_replace(' ', '', $raw);
        if (str_contains($raw, ',') && str_contains($raw, '.')) {
            $raw = str_replace('.', '', $raw);
        }
        $raw = str_replace(',', '.', $raw);

        if (!is_numeric($raw)) {
            return null;
        }

        return (float) $raw;
    }

    protected function parseBankDate(mixed $value): ?Carbon
    {
        if (is_null($value)) {
            return null;
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        $formats = ['d.m.Y', 'd.m.y'];
        foreach ($formats as $format) {
            try {
                $date = Carbon::createFromFormat($format, $raw);
                if ($date !== false) {
                    return $date->startOfDay();
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    public function verifyBankPayments(array $rows): array
    {
        $cleanRows = collect($rows)
            ->filter(fn ($row) => is_array($row))
            ->map(function ($row) {
                return [
                    'purpose' => trim((string) ($row['purpose'] ?? '')),
                    'amount' => $this->parseBankAmount($row['amount'] ?? null),
                    'bookingDate' => $this->parseBankDate($row['bookingDate'] ?? null),
                ];
            })
            ->filter(fn ($row) => $row['purpose'] !== '' && !is_null($row['amount']))
            ->values();

        $importedRows = $cleanRows->count();
        if ($importedRows === 0) {
            return [
                'status' => 'ok',
                'importedRows' => 0,
                'matchedCodes' => 0,
                'paidCorrect' => 0,
                'mismatches' => [],
            ];
        }

        $pattern = '/[ACDEFGHJKLMNPQRSTUVWXYZ]{3}[23456779]{3}/';
        $rowsWithCodes = $cleanRows->map(function ($row) use ($pattern) {
            $upper = Str::upper($row['purpose']);
            preg_match_all($pattern, $upper, $matches);
            $codes = array_values(array_unique($matches[0] ?? []));
            return [
                'amount' => $row['amount'],
                'codes' => $codes,
                'bookingDate' => $row['bookingDate'] ?? null,
            ];
        });

        $allCodes = $rowsWithCodes
            ->flatMap(fn ($row) => $row['codes'])
            ->unique()
            ->values();

        if ($allCodes->isEmpty()) {
            return [
                'status' => 'ok',
                'importedRows' => $importedRows,
                'matchedCodes' => 0,
                'paidCorrect' => 0,
                'mismatches' => [],
            ];
        }

        $voters = Voter::query()
            ->whereIn('code', $allCodes->all())
            ->with(['finalPriority.activity', 'finalPriority.fields.field'])
            ->get()
            ->keyBy('code');

        $codeToAmount = [];
        foreach ($rowsWithCodes as $row) {
            foreach ($row['codes'] as $code) {
                if (!$voters->has($code)) {
                    continue;
                }
                $codeToAmount[$code] = ($codeToAmount[$code] ?? 0) + (float) $row['amount'];
            }
        }

        $mismatches = [];
        $paidCorrect = 0;
        $now = now();
        foreach ($codeToAmount as $code => $amount) {
            $voter = $voters->get($code);
            $expected = null;
            if ($voter?->finalPriority) {
                $expected = (float) $voter->finalPriority->calculatePrice();
            }

            $roundedAmount = round($amount, 2);
            $matches = $expected !== null && abs($roundedAmount - $expected) < 0.01;
            if ($matches) {
                $paidCorrect++;
            }
            $update = ['amount_paid' => $roundedAmount];
            if ($matches && is_null($voter?->paid_at)) {
                $matchedRow = $rowsWithCodes->first(fn ($row) => in_array($code, $row['codes'], true));
                $paidAt = is_array($matchedRow) ? ($matchedRow['bookingDate'] ?? null) : null;
                $update['paid_at'] = $paidAt ?? $now;
            }
            DB::table('voters')->where('code', $code)->update($update);

            if ($expected !== null && !$matches) {
                $mismatches[] = [
                    'code' => $code,
                    'paid' => $roundedAmount,
                    'expected' => $expected,
                ];
            }
        }

        return [
            'status' => 'ok',
            'importedRows' => $importedRows,
            'matchedCodes' => count($codeToAmount),
            'paidCorrect' => $paidCorrect,
            'mismatches' => $mismatches,
        ];
    }
}
