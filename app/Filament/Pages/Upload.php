<?php

namespace App\Filament\Pages;

use App\Enums\PhaseEnum;
use App\Models\Activity;
use App\Models\Voter;
use App\Settings\GeneralSettings;
use Carbon\Carbon;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

class Upload extends Page
{
    protected static string|null|\BackedEnum $navigationIcon = Heroicon::OutlinedArrowUpTray;
    protected static string|null|\UnitEnum $navigationGroup = 'Management';
    protected string $view = 'filament.pages.upload';

    public function importActivities(array $rows): array
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            if (!is_array($row)) {
                $skipped++;
                continue;
            }

            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                $skipped++;
                continue;
            }

            $attributes = [
                'base_price' => $this->parseNullableFloat($row['base_price'] ?? null),
                'operating_cost' => $this->parseNullableFloat($row['operating_cost'] ?? null),
                'description' => $this->parseNullableString($row['description'] ?? null),
                'template_description' => $this->parseNullableString($row['template_description'] ?? null),
                'terms' => $this->parseNullableString($row['terms'] ?? null),
                'template_terms' => $this->parseNullableString($row['template_terms'] ?? null),
                'max_participants' => $this->parseNullableInteger($row['max_participants'] ?? null),
            ];

            $activity = Activity::query()->where('name', $name)->first();

            if ($activity) {
                $activity->update($attributes);
                $updated++;
            } else {
                Activity::query()->create(['name' => $name] + $attributes);
                $created++;
            }
        }

        return [
            'status' => 'ok',
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    public function getActivityExportRows(): array
    {
        return Activity::query()
            ->orderBy('name')
            ->get([
                'name',
                'base_price',
                'operating_cost',
                'max_participants',
                'description',
                'terms',
                'template_description',
                'template_terms',
            ])
            ->map(fn (Activity $activity) => [
                'name' => (string) $activity->name,
                'base_price' => is_null($activity->base_price) ? '' : (float) $activity->base_price,
                'operating_cost' => is_null($activity->operating_cost) ? '' : (float) $activity->operating_cost,
                'max_participants' => is_null($activity->max_participants) ? '' : (int) $activity->max_participants,
                'description' => (string) ($activity->description ?? ''),
                'terms' => (string) ($activity->terms ?? ''),
                'template_description' => (string) ($activity->template_description ?? ''),
                'template_terms' => (string) ($activity->template_terms ?? ''),
            ])
            ->values()
            ->all();
    }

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

    protected function parseNullableString(mixed $value): ?string
    {
        if (is_null($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    protected function parseNullableFloat(mixed $value): ?float
    {
        $value = $this->parseNullableString($value);
        if (is_null($value)) {
            return null;
        }

        $value = str_replace(' ', '', $value);
        if (str_contains($value, ',') && str_contains($value, '.')) {
            $value = str_replace('.', '', $value);
        }
        $value = str_replace(',', '.', $value);

        return is_numeric($value) ? (float) $value : null;
    }

    protected function parseNullableInteger(mixed $value): ?int
    {
        $value = $this->parseNullableFloat($value);

        return is_null($value) ? null : (int) $value;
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

        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{2})$/', $raw, $matches)) {
            $day = (int) $matches[1];
            $month = (int) $matches[2];
            $year = 2000 + (int) $matches[3];
            if (checkdate($month, $day, $year)) {
                return Carbon::create($year, $month, $day)->startOfDay();
            }
            return null;
        }

        try {
            $date = Carbon::createFromFormat('d.m.Y', $raw);
            $errors = Carbon::getLastErrors();
            if ($date === false || ($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0) {
                return null;
            }
            return $date->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    public function verifyBankPayments(array $rows): array
    {
        $settings = app(GeneralSettings::class);
        $usesPhase1Price = in_array($settings->phase, [PhaseEnum::Phase1, PhaseEnum::Tallying], true);

        $cleanRows = collect($rows)
            ->filter(fn ($row) => is_array($row))
            ->map(function ($row) {
                return [
                    'codes' => $row['codes'] ?? [],
                    'amount' => $this->parseBankAmount($row['amount'] ?? null),
                    'bookingDate' => $this->parseBankDate($row['bookingDate'] ?? null),
                ];
            })
            ->filter(fn ($row) => !empty($row['codes']) && !is_null($row['amount']))
            ->values();

        $importedRows = $cleanRows->count();
        if ($importedRows === 0) {
            return [
                'status' => 'ok',
                'importedRows' => 0,
                'matchedCodes' => 0,
                'paidCorrect' => 0,
                'duplicateCodes' => [],
                'mismatches' => [],
            ];
        }

        $rowsWithCodes = $cleanRows->map(function ($row) {
            return [
                'amount' => $row['amount'],
                'codes' => $row['codes'],
                'bookingDate' => $row['bookingDate'] ?? null,
            ];
        });

        $duplicateCodes = $rowsWithCodes
            ->flatMap(fn ($row) => $row['codes'])
            ->countBy()
            ->filter(fn ($count) => $count > 1)
            ->keys()
            ->values();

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
                'duplicateCodes' => $duplicateCodes->all(),
                'mismatches' => [],
            ];
        }

        $voters = Voter::query()
            ->whereIn('code', $allCodes->all())
            ->with(['finalPriority.activity', 'finalPriority.fields.field'])
            ->get()
            ->keyBy('code');

        $mismatches = [];
        $paidCorrect = 0;
        $now = now();
        foreach ($rowsWithCodes as $row) {
            $validCodes = array_values(array_filter(
                $row['codes'],
                fn ($code) => $voters->has($code)
            ));
            if (empty($validCodes)) {
                continue;
            }

            $expectedSum = 0.0;
            $hasMissingExpected = false;
            $codeDetails = [];
            foreach ($validCodes as $code) {
                $voter = $voters->get($code);
                $expected = null;
                if ($usesPhase1Price) {
                    $expected = (float) $settings->phase_1_price;
                } elseif ($voter?->finalPriority) {
                    $expected = (float) $voter->finalPriority->calculatePrice(PhaseEnum::Phase2);
                }
                if ($expected === null) {
                    $hasMissingExpected = true;
                } else {
                    $expectedSum += $expected;
                }
                $codeDetails[] = [
                    'code' => $code,
                    'expected' => $expected,
                ];
            }

            $paid = round((float) $row['amount'], 2);
            $expectedRounded = round($expectedSum, 2);
            $matches = !$hasMissingExpected && abs($paid - $expectedRounded) < 0.01;
            if ($matches) {
                $paidCorrect += count(array_filter(
                    $codeDetails,
                    fn ($detail) => $detail['expected'] !== null
                ));
                $paidAt = $row['bookingDate'] ?? $now;
                foreach ($codeDetails as $detail) {
                    if ($detail['expected'] === null) {
                        continue;
                    }
                    $update = [
                        'amount_paid' => round((float) $detail['expected'], 2),
                    ];
                    $voter = $voters->get($detail['code']);
                    if (is_null($voter?->paid_at)) {
                        $update['paid_at'] = $paidAt;
                    }
                    DB::table('voters')->where('code', $detail['code'])->update($update);
                }
            } else {
                $mismatches[] = [
                    'paid' => $paid,
                    'expected' => $hasMissingExpected ? null : $expectedRounded,
                    'codes' => $codeDetails,
                ];
            }
        }

        return [
            'status' => 'ok',
            'importedRows' => $importedRows,
            'matchedCodes' => $voters->count(),
            'paidCorrect' => $paidCorrect,
            'duplicateCodes' => $duplicateCodes->all(),
            'mismatches' => $mismatches,
        ];
    }
}
