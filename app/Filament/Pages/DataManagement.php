<?php

namespace App\Filament\Pages;

use App\Enums\ActivityFieldType;
use App\Models\Voter;
use App\Settings\GeneralSettings;
use App\Settings\BankSettings;
use App\Settings\RepresentativeSettings;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class DataManagement extends Page
{
    protected static string|null|\BackedEnum $navigationIcon = Heroicon::OutlinedCog6Tooth;
    protected static string|null|\UnitEnum $navigationGroup = 'Management';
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
                ->icon('heroicon-m-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Delete all codes?')
                ->modalDescription('This will permanently delete all stored voter codes. This cannot be undone.')
                ->modalSubmitActionLabel('Yes, delete everything')
                ->action(function (): void {
                    DB::table('voters')->delete();
                    Notification::make()
                        ->title('All codes deleted')
                        ->success()
                        ->send();
                }),
            Action::make('resetAllDistributions')
                ->label('Reset all distributions')
                ->icon('heroicon-m-arrow-path')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Reset all distributions?')
                ->modalDescription('This will clear all final activity assignments for every voter. This cannot be undone.
                    It isn\'t as destructive as deleting all codes, you can redistribute again afterwards.')
                ->modalSubmitActionLabel('Yes, reset distributions')
                ->action(function (): void {
                    DB::table('voters')->update(['priority_id' => null]);
                    DB::table('voter_priorities')
                        ->whereIn('voter_id', function ($query) {
                            $query->select('id')
                                ->from('voters')
                                ->whereNull('voted_at');
                        })
                        ->delete();
                    // TODO consider deleting the priorities added as fallbacks to voters that vote but didn't get any of their choices
                    // to basically go back to the way it was before distribution, but that would require a central amount of priorities
                    // which will be added sometime in the future
                    Notification::make()->title('All distributions reset')->success()->send();
                }),
            Action::make('resetAllVotes')
                ->label('Reset all votes')
                ->icon('heroicon-m-exclamation-triangle')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Reset all votes?')
                ->modalDescription('This will clear all voting timestamps and priorities for every voter. This cannot
                    be undone and is destructive.')
                ->modalSubmitActionLabel('Yes, reset votes')
                ->action(function (): void {
                    DB::table('voters')->update(['voted_at' => null, 'priority_id' => null]);
                    DB::table('voter_priorities')->truncate();
                    Notification::make()->title('All votes reset')->success()->send();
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


    public function getPhase1Template(): string
    {
        /** @var GeneralSettings $settings */
        $settings = app(GeneralSettings::class);
        return $settings->phase_1_generator ?? '';
    }

    public function getPhase2Template(): string
    {
        /** @var GeneralSettings $settings */
        $settings = app(GeneralSettings::class);
        return $settings->phase_2_generator ?? '';
    }

    public function getQRPath(): string
    {
        return config('app.url') . '/?code=';
    }

    public function getRepresentativeEmail(): string
    {
        return app(RepresentativeSettings::class)->email;
    }

    public function getBankDetails(): array
    {
        $settings = app(BankSettings::class);
        return [
            'iban' => $settings->iban ?? '',
            'bic' => $settings->bic ?? '',
            'account_holder' => $settings->account_holder ?? '',
        ];
    }

    public function getPhase1End(): string
    {
        return app(GeneralSettings::class)->phase_1_end->format('d.m.Y');
    }

    public function getPhase2End(): string
    {
        return app(GeneralSettings::class)->phase_2_end->format('d.m.Y');
    }

    public function getPhase2PdfData(array $codes): array
    {
        $cleanCodes = collect($codes)
            ->filter(fn ($c) => is_string($c) && trim($c) !== '')
            ->map(fn ($c) => trim((string) $c))
            ->unique()
            ->values()
            ->all();

        if (empty($cleanCodes)) {
            return ['status' => 'ok', 'data' => new stdClass()];
        }

        $voters = Voter::query()
            ->whereIn('code', $cleanCodes)
            ->whereNotNull('priority_id')
            ->with([
                'finalPriority.activity:id,name,template_description,template_terms,base_price',
                'finalPriority.fields.field',
            ])
            ->get();

        $data = [];
        foreach ($voters as $voter) {
            $priority = $voter->finalPriority;
            $activity = $priority?->activity;
            if (!$priority || !$activity) {
                continue;
            }
            $data[$voter->code] = [
                'activity' => [
                    'name' => (string) $activity->name,
                    'description' => (string) ($activity->template_description ?? ''),
                    'terms' => (string) ($activity->template_terms ?? ''),
                ],
                'price' => $priority->calculatePrice(),
            ];
        }

        return ['status' => 'ok', 'data' => (object) $data];
    }

    // Array of buckets: [{ classId: string|int, codes: string[] }, ...]
    public function getExportData(array $buckets, int $maxPriorities = 2): array
    {
        $bucketCol = collect($buckets)
            ->filter(fn ($b) => is_array($b))
            ->map(function ($b) {
                $classId = isset($b['classId']) ? (string) $b['classId'] : '';
                $codes = collect($b['codes'] ?? [])
                    ->filter(fn ($c) => is_string($c) && trim($c) !== '')
                    ->map(fn ($c) => trim((string) $c))
                    ->unique()
                    ->values()
                    ->all();
                return [
                    'classId' => $classId,
                    'codes' => $codes,
                ];
            })
            ->filter(fn ($b) => $b['classId'] !== '' && !empty($b['codes']))
            ->values();

        if ($bucketCol->isEmpty()) {
            return [
                'status' => 'ok',
                'activities' => [],
                'classesRows' => [], // [{ classId, total, voted, paid, final, priorities }]
                'totalRow' => null, // { total, voted, paid, final, priorities }
                'votersByCode' => new stdClass(), // { code: { voted, paid, final, priorities[] } }
                'classesOrder' => [],
                'maxPriorities' => $maxPriorities,
            ];
        }

        $classesOrder = $bucketCol->pluck('classId')->all();
        $codes = $bucketCol
            ->flatMap(fn ($b) => $b['codes'])
            ->unique()
            ->values();
        $rows = DB::table('voters')
            ->whereIn('code', $codes->all())
            ->select('id', 'code', 'voted_at', 'paid_at', 'priority_id')
            ->get();
        $byCode = $rows->keyBy('code');
        $voterIds = $rows->pluck('id')->filter()->values();
        $finalPriorityIds = $rows->pluck('priority_id')->filter()->unique()->values();
        $finalActivitiesByPriorityId = collect();
        if ($finalPriorityIds->isNotEmpty()) {
            $finalActivitiesByPriorityId = DB::table('voter_priorities')
                ->join('activities', 'activities.id', '=', 'voter_priorities.activity_id')
                ->whereIn('voter_priorities.id', $finalPriorityIds->all())
                ->select('voter_priorities.id', 'activities.name as activity_name')
                ->get()
                ->keyBy('id');
        }
        $priorityRows = collect();
        if ($voterIds->isNotEmpty()) {
            $priorityRows = DB::table('voter_priorities')
                ->join('activities', 'activities.id', '=', 'voter_priorities.activity_id')
                ->whereIn('voter_id', $voterIds->all())
                ->whereBetween('priority', [0, max(1, $maxPriorities) - 1])
                ->select('voter_priorities.voter_id', 'voter_priorities.priority', 'activities.name as activity_name')
                ->get();
        }

        $priorityByVoter = [];
        foreach ($priorityRows as $pr) {
            $vid = (int) $pr->voter_id;
            $p = ((int) $pr->priority) + 1;
            if (!isset($priorityByVoter[$vid])) $priorityByVoter[$vid] = [];
            if (!isset($priorityByVoter[$vid][$p])) {
                $priorityByVoter[$vid][$p] = $pr->activity_name;
            }
        }
        $activities = DB::table('activities')->pluck('name')->filter()->unique()->sort()->values()->all();
        $classesRows = [];
        $totalAccumulator = [
            'total' => 0,
            'voted' => 0,
            'paid' => 0,
            'final' => array_fill_keys($activities, 0),
            'priorities' => array_fill(0, max(1, $maxPriorities), array_fill_keys($activities, 0)),
        ];

        foreach ($bucketCol as $bucket) {
            $classId = $bucket['classId'];
            $codesForClass = collect($bucket['codes']);
            $total = $codesForClass->count();
            $voted = 0; $paid = 0;
            $finalCounts = array_fill_keys($activities, 0);
            $priorityCounts = array_fill(0, max(1, $maxPriorities), array_fill_keys($activities, 0));
            foreach ($codesForClass as $code) {
                $row = $byCode->get($code);
                if ($row) {
                    if (!is_null($row->voted_at)) $voted++;
                    if (!is_null($row->paid_at)) $paid++;
                    if (!is_null($row->priority_id)) {
                        $fa = $finalActivitiesByPriorityId->get($row->priority_id);
                        if ($fa && isset($finalCounts[$fa->activity_name])) {
                            $finalCounts[$fa->activity_name]++;
                        }
                    }
                    $vid = (int) $row->id;
                    if (isset($priorityByVoter[$vid])) {
                        for ($p = 1; $p <= max(1, $maxPriorities); $p++) {
                            $an = $priorityByVoter[$vid][$p] ?? null;
                            if ($an && isset($priorityCounts[$p-1][$an])) {
                                $priorityCounts[$p-1][$an]++;
                            }
                        }
                    }
                }
            }

            $classesRows[] = [
                'classId' => $classId,
                'total' => $total,
                'voted' => $voted,
                'paid' => $paid,
                'final' => $finalCounts,
                'priorities' => $priorityCounts,
            ];

            $totalAccumulator['total'] += $total;
            $totalAccumulator['voted'] += $voted;
            $totalAccumulator['paid'] += $paid;
            foreach ($finalCounts as $an => $cnt) {
                $totalAccumulator['final'][$an] += $cnt;
            }
            for ($p = 0; $p < max(1, $maxPriorities); $p++) {
                foreach ($priorityCounts[$p] as $an => $cnt) {
                    $totalAccumulator['priorities'][$p][$an] += $cnt;
                }
            }
        }

        $votersByCode = [];
        foreach ($codes as $code) {
            $row = $byCode->get($code);
            $voted = $row && !is_null($row->voted_at);
            $paid = $row && !is_null($row->paid_at);
            $finalActivity = '';
            if ($row && !is_null($row->priority_id)) {
                $fa = $finalActivitiesByPriorityId->get($row->priority_id);
                $finalActivity = $fa->activity_name ?? '';
            }
            $priorityNames = [];
            if ($row) {
                $vid = (int) $row->id;
                for ($p = 1; $p <= max(1, $maxPriorities); $p++) {
                    $priorityNames[] = $priorityByVoter[$vid][$p] ?? '';
                }
            } else {
                for ($p = 1; $p <= max(1, $maxPriorities); $p++) {
                    $priorityNames[] = '';
                }
            }
            $votersByCode[$code] = [
                'voted' => $voted,
                'paid' => $paid,
                'final' => $finalActivity,
                'priorities' => $priorityNames,
            ];
        }

        return [
            'status' => 'ok',
            'activities' => $activities,
            'classesRows' => $classesRows,
            'totalRow' => $totalAccumulator,
            'votersByCode' => (object) $votersByCode,
            'classesOrder' => $classesOrder,
            'maxPriorities' => max(1, $maxPriorities),
        ];
    }

    public function getActivitiesList(): array
    {
        $rows = DB::table('activities')
            ->select('id', 'name')
            ->orderBy('name')
            ->get()
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name])
            ->values()
            ->all();
        return ['status' => 'ok', 'activities' => $rows,];
    }

    public function getActivityDebugInfo(int $activityId): array
    {
        $activity = DB::table('activities')
            ->select('id', 'name', 'template_description', 'template_terms', 'base_price')
            ->where('id', $activityId)
            ->first();

        if (!$activity) {
            return [
                'status' => 'error',
                'message' => 'Activity not found.',
                'activity' => null,
            ];
        }

        return [
            'status' => 'ok',
            'activity' => [
                'id' => (int) $activity->id,
                'name' => (string) $activity->name,
                'description' => (string) ($activity->template_description ?? ''),
                'terms' => (string) ($activity->template_terms ?? ''),
                'base_price' => is_null($activity->base_price) ? null : (float) $activity->base_price,
            ],
        ];
    }

    /* This thing outputs this:
     * - activity: { id, name }
     * - fields: [ { id, label, required, options: [ { index, label } ] } ]
     * - overview: { totalFinal:int, paid:int, fieldCounts: { [fieldId]: { options: { [index]: count }, unset?: int } } }
     * - votersByCode: { [code]: { paid: bool, answers: { [fieldId]: { index:int|null, label:string|null } } } }
     */
    public function getActivityExportData(int $activityId): array
    {
        $activity = DB::table('activities')->where('id', $activityId)->first();
        if (!$activity) {
            return [
                'status' => 'ok',
                'activity' => null,
                'fields' => [],
                'overview' => [
                    'totalFinal' => 0,
                    'paid' => 0,
                    'fieldCounts' => new stdClass(),
                ],
                'votersByCode' => new stdClass(),
            ];
        }
        $finalRows = DB::table('voters')
            ->join('voter_priorities', 'voter_priorities.id', '=', 'voters.priority_id')
            ->where('voter_priorities.activity_id', $activityId)
            ->select('voters.id as voter_id', 'voters.code', 'voters.paid_at', 'voters.priority_id')
            ->get();
        $totalFinal = $finalRows->count();
        $paidCount = $finalRows->filter(fn ($r) => !is_null($r->paid_at))->count();
        $priorityIds = $finalRows->pluck('priority_id')->filter()->unique()->values();
        $priorityIdToCode = [];
        $codeToPaid = [];
        foreach ($finalRows as $r) {
            $priorityIdToCode[(int) $r->priority_id] = (string) $r->code;
            $codeToPaid[(string) $r->code] = !is_null($r->paid_at);
        }

        $fieldRows = DB::table('activity_fields')
            ->where('activity_id', $activityId)
            ->where('type', ActivityFieldType::Select->value)
            ->select('id', 'label', 'required', 'options')
            ->orderBy('id')
            ->get();
        $fields = [];
        $fieldIds = [];
        foreach ($fieldRows as $fr) {
            $opts = [];
            $optionsRaw = trim((string) ($fr->options ?? ''), " \t\n\r\0\x0B\"'"); // trim from DB
            $parts = explode(';', $optionsRaw);
            for ($i = 0; $i < count($parts); $i += 2) {
                $label = $parts[$i] ?? null;
                if ($label === null) continue;
                $label = trim($label, " \t\n\r\0\x0B\"'");
                $opts[] = [
                    'index' => (int) ($i / 2),
                    'label' => $label,
                ];
            }
            $fields[] = [
                'id' => (int) $fr->id,
                'label' => (string) $fr->label,
                'required' => (bool) $fr->required,
                'options' => $opts,
            ];
            $fieldIds[] = (int) $fr->id;
        }

        $fieldCounts = [];
        $answeredNonNull = [];
        foreach ($fields as $f) {
            $counts = [];
            foreach ($f['options'] as $opt) {
                $counts[(int) $opt['index']] = 0;
            }
            $fieldCounts[$f['id']] = [
                'options' => $counts,
            ];
            $answeredNonNull[$f['id']] = 0;
        }

        $votersByCode = [];
        if ($priorityIds->isNotEmpty() && !empty($fieldIds)) {
            $answers = DB::table('voter_activity_fields')
                ->whereIn('priority_id', $priorityIds->all())
                ->whereIn('activity_field_id', $fieldIds)
                ->select('priority_id', 'activity_field_id', 'value')
                ->get();
            foreach ($answers as $ans) {
                $code = $priorityIdToCode[(int) $ans->priority_id] ?? null;
                if ($code === null) continue;
                $fieldId = (int) $ans->activity_field_id;
                $val = $ans->value;
                $decoded = is_array($val) ? $val : json_decode($val ?? 'null', true);
                $idx = null;
                $label = null;
                if (is_array($decoded)) {
                    $idx = isset($decoded['index']) ? (int) $decoded['index'] : null;
                    $label = isset($decoded['label']) ? (string) $decoded['label'] : null;
                }
                if (!isset($votersByCode[$code])) {
                    $votersByCode[$code] = [
                        'paid' => $codeToPaid[$code] ?? false,
                        'answers' => [],
                    ];
                }
                $votersByCode[$code]['answers'][$fieldId] = [
                    'index' => $idx,
                    'label' => $label,
                ];
                if ($idx !== null && isset($fieldCounts[$fieldId])) {
                    if (!isset($fieldCounts[$fieldId]['options'][$idx])) {
                        $fieldCounts[$fieldId]['options'][$idx] = 0;
                    }
                    $fieldCounts[$fieldId]['options'][$idx]++;
                    $answeredNonNull[$fieldId]++;
                }
            }
        }

        foreach ($finalRows as $r) {
            $code = (string) $r->code;
            if (!isset($votersByCode[$code])) {
                $votersByCode[$code] = [
                    'paid' => !is_null($r->paid_at),
                    'answers' => [],
                ];
            }
        }

        foreach ($fields as $f) {
            if (!($f['required'] ?? false)) {
                $unset = max(0, $totalFinal - ($answeredNonNull[$f['id']] ?? 0));
                $fieldCounts[$f['id']]['unset'] = $unset;
            }
        }

        return [
            'status' => 'ok',
            'activity' => [
                'id' => (int) $activity->id,
                'name' => (string) $activity->name,
            ],
            'fields' => $fields,
            'overview' => [
                'totalFinal' => $totalFinal,
                'paid' => $paidCount,
                'fieldCounts' => (object) $fieldCounts,
            ],
            'votersByCode' => (object) $votersByCode,
        ];
    }

    public function distributePriorities(?int $fallbackActivityId = null): array
    {
        if (!$fallbackActivityId) {
            return ['status' => 'noop'];
        }

        $fallbackExists = DB::table('activities')->where('id', $fallbackActivityId)->exists();
        if (!$fallbackExists) {
            return ['status' => 'error', 'message' => 'Fallback activity not found.'];
        }

        $phase1End = app(GeneralSettings::class)->phase_1_end;
        if (!$phase1End) {
            return ['status' => 'error', 'message' => 'Phase 1 end date is not set.'];
        }

        $phase1End = $phase1End->copy()->endOfDay();
        $earlyVoterIds = DB::table('voters')
            ->whereNotNull('voted_at')
            ->where('voted_at', '<=', $phase1End)
            ->whereNull('priority_id')
            ->pluck('id')
            ->all();
        $lateVoterIds = DB::table('voters')
            ->whereNotNull('voted_at')
            ->where('voted_at', '>', $phase1End)
            ->whereNull('priority_id')
            ->pluck('id')
            ->all();
        $noVoteVoterIds = DB::table('voters')
            ->whereNull('voted_at')
            ->whereNull('priority_id')
            ->pluck('id')
            ->all();

        shuffle($earlyVoterIds);
        shuffle($lateVoterIds);
        shuffle($noVoteVoterIds);

        $orderedVoterIds = array_merge($earlyVoterIds, $lateVoterIds, $noVoteVoterIds);
        $skipped = DB::table('voters')->whereNotNull('priority_id')->count();
        if (empty($orderedVoterIds)) {
            return [
                'status' => 'ok',
                'assigned' => 0,
                'skipped' => $skipped,
                'failed' => 0,
                'failedCodes' => [],
            ];
        }

        $activityCaps = [];
        $activityCapRows = DB::table('activities')->pluck('max_participants', 'id');
        foreach ($activityCapRows as $id => $cap) {
            $activityCaps[(int) $id] = is_null($cap) ? null : (int) $cap;
        }

        $activityCounts = [];
        $countRows = DB::table('voters')
            ->join('voter_priorities', 'voter_priorities.id', '=', 'voters.priority_id')
            ->select('voter_priorities.activity_id', DB::raw('count(*) as cnt'))
            ->groupBy('voter_priorities.activity_id')
            ->get();
        foreach ($countRows as $row) {
            $activityCounts[(int) $row->activity_id] = (int) $row->cnt;
        }

        $voterCodes = DB::table('voters')
            ->whereIn('id', $orderedVoterIds)
            ->pluck('code', 'id')
            ->all();

        $prioritiesByVoter = [];
        $priorityRows = DB::table('voter_priorities')
            ->whereIn('voter_id', $orderedVoterIds)
            ->orderBy('voter_id')
            ->orderBy('priority')
            ->select('id', 'voter_id', 'activity_id', 'priority')
            ->get();
        foreach ($priorityRows as $row) {
            $vid = (int) $row->voter_id;
            if (!isset($prioritiesByVoter[$vid])) {
                $prioritiesByVoter[$vid] = [];
            }
            $prioritiesByVoter[$vid][] = [
                'id' => (int) $row->id,
                'activity_id' => (int) $row->activity_id,
                'priority' => (int) $row->priority,
            ];
        }

        $fallbackFieldDefaults = $this->getFallbackFieldDefaults($fallbackActivityId);
        $assigned = 0;
        $failedCodes = [];
        DB::transaction(function () use ($earlyVoterIds, $lateVoterIds, $noVoteVoterIds, $fallbackActivityId, $activityCaps,
            &$activityCounts, &$prioritiesByVoter, $voterCodes, $fallbackFieldDefaults, &$assigned, &$failedCodes
        ): void {
            $this->assignVotersByPriority($earlyVoterIds, true, $fallbackActivityId, $activityCounts,
                $activityCaps, $prioritiesByVoter, $voterCodes, $fallbackFieldDefaults, $assigned, $failedCodes
            );
            $this->assignVotersByPriority($lateVoterIds, true, $fallbackActivityId, $activityCounts,
                $activityCaps, $prioritiesByVoter, $voterCodes, $fallbackFieldDefaults, $assigned, $failedCodes
            );
            $this->assignVotersByPriority(
                $noVoteVoterIds, false, $fallbackActivityId, $activityCounts, $activityCaps,
                $prioritiesByVoter, $voterCodes, $fallbackFieldDefaults, $assigned, $failedCodes
            );
        });

        return [
            'status' => 'ok',
            'assigned' => $assigned,
            'skipped' => $skipped,
            'failed' => count($failedCodes),
            'failedCodes' => $failedCodes,
        ];
    }

    private function assignVotersByPriority(array $voterIds, bool $usePriorities, int $fallbackActivityId,
        array &$activityCounts, array $activityCaps, array &$prioritiesByVoter, array $voterCodes,
        array $fallbackFieldDefaults, int &$assigned, array &$failedCodes
    ): void {
        foreach ($voterIds as $voterId) {
            $voterId = (int) $voterId;
            $selectedPriorityId = null;

            if ($usePriorities) {
                foreach ($prioritiesByVoter[$voterId] ?? [] as $priority) {
                    $activityId = (int) ($priority['activity_id'] ?? 0);
                    if ($activityId && $this->canAssignActivity($activityId, $activityCounts, $activityCaps)) {
                        $selectedPriorityId = (int) $priority['id'];
                        $activityCounts[$activityId] = ($activityCounts[$activityId] ?? 0) + 1;
                        break;
                    }
                }
            }

            if (!$selectedPriorityId) {
                if ($this->canAssignActivity($fallbackActivityId, $activityCounts, $activityCaps)) {
                    $selectedPriorityId = $this->getOrCreateFallbackPriorityId(
                        $voterId,
                        $fallbackActivityId,
                        $prioritiesByVoter,
                        $fallbackFieldDefaults
                    );
                    if ($selectedPriorityId) {
                        $activityCounts[$fallbackActivityId] = ($activityCounts[$fallbackActivityId] ?? 0) + 1;
                    }
                }
            }

            if ($selectedPriorityId) {
                DB::table('voters')
                    ->where('id', $voterId)
                    ->update(['priority_id' => $selectedPriorityId]);
                $assigned++;
            } else {
                $failedCodes[] = (string) ($voterCodes[$voterId] ?? $voterId);
            }
        }
    }

    private function canAssignActivity(int $activityId, array $activityCounts, array $activityCaps): bool
    {
        $cap = $activityCaps[$activityId] ?? null;
        if ($cap === null) {
            return true;
        }
        if ($cap <= 0) {
            return false;
        }
        return ($activityCounts[$activityId] ?? 0) < $cap;
    }

    private function getOrCreateFallbackPriorityId(
        int $voterId,
        int $fallbackActivityId,
        array &$prioritiesByVoter,
        array $fallbackFieldDefaults
    ): ?int {
        $current = $prioritiesByVoter[$voterId] ?? [];
        foreach ($current as $priority) {
            if ((int) ($priority['activity_id'] ?? 0) === $fallbackActivityId) {
                return (int) $priority['id'];
            }
        }

        $nextPriority = 0;
        if (!empty($current)) {
            $last = end($current);
            $lastPriority = (int) ($last['priority'] ?? count($current) - 1);
            $nextPriority = $lastPriority + 1;
        }

        $newId = DB::table('voter_priorities')->insertGetId([
            'voter_id' => $voterId,
            'activity_id' => $fallbackActivityId,
            'priority' => $nextPriority,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if (!empty($fallbackFieldDefaults)) {
            $this->createFallbackFieldDefaults($newId, $fallbackFieldDefaults);
        }

        $prioritiesByVoter[$voterId][] = [
            'id' => $newId,
            'activity_id' => $fallbackActivityId,
            'priority' => $nextPriority,
        ];

        return $newId;
    }

    private function getFallbackFieldDefaults(int $activityId): array
    {
        $fields = DB::table('activity_fields')
            ->where('activity_id', $activityId)
            ->where('type', ActivityFieldType::Select->value)
            ->whereNotNull('default_value')
            ->select('id', 'options', 'default_value')
            ->get();

        $defaults = [];
        foreach ($fields as $field) {
            $defaultLabel = trim((string) $field->default_value);
            if ($defaultLabel === '') {
                continue;
            }
            $optionsRaw = trim((string) ($field->options ?? ''), " \t\n\r\0\x0B\"'");
            $parts = $optionsRaw === '' ? [] : explode(';', $optionsRaw);
            for ($i = 0; $i < count($parts); $i += 2) {
                $label = $parts[$i] ?? null;
                if ($label === null) {
                    continue;
                }
                $label = trim((string) $label, " \t\n\r\0\x0B\"'");
                if ($label === $defaultLabel) {
                    $defaults[(int) $field->id] = [
                        'index' => (int) ($i / 2),
                        'label' => $label,
                    ];
                    break;
                }
            }
        }

        return $defaults;
    }

    private function createFallbackFieldDefaults(int $priorityId, array $defaults): void
    {
        if (empty($defaults)) {
            return;
        }
        $rows = [];
        foreach ($defaults as $fieldId => $payload) {
            $rows[] = [
                'priority_id' => $priorityId,
                'activity_field_id' => (int) $fieldId,
                'value' => json_encode([
                    'index' => (int) $payload['index'],
                    'label' => (string) $payload['label'],
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        if (!empty($rows)) {
            DB::table('voter_activity_fields')->insert($rows);
        }
    }
}
