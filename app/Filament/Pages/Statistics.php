<?php

namespace App\Filament\Pages;

use App\Enums\ActivityFieldType;
use App\Settings\GeneralSettings;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use stdClass;

class Statistics extends Page
{
    protected static string|null|\BackedEnum $navigationIcon = Heroicon::OutlinedChartBar;
    protected static string|null|\UnitEnum $navigationGroup = 'Management';
    protected string $view = 'filament.pages.statistics';

    // Array of buckets: [{ classId: string|int, codes: string[] }, ...]
    public function getExportData(array $buckets, ?int $maxPriorities = null): array
    {
        $allCodes = DB::table('voters')->pluck('code')->unique()->values()->all();
        $bucketCol = collect($buckets)
            ->filter(fn ($b) => is_array($b))
            ->map(function ($b) use ($allCodes) {
                $classId = isset($b['classId']) ? (string) $b['classId'] : '';
                $codes = collect($b['codes'] ?? [])
                    ->filter(fn ($c) => is_string($c) && trim($c) !== '' && in_array($c, $allCodes))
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
            ->select('id', 'code', 'voted_at', 'paid_at', 'consent_received_at', 'priority_id')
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
                ->whereBetween('priority', [0, $maxPriorities - 1])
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
            'consent' => 0,
            'final' => array_fill_keys($activities, 0),
            'priorities' => array_fill(0, $maxPriorities, array_fill_keys($activities, 0)),
        ];

        foreach ($bucketCol as $bucket) {
            $classId = $bucket['classId'];
            $codesForClass = collect($bucket['codes']);
            $total = $codesForClass->count();
            $voted = 0; $paid = 0; $consent = 0;
            $finalCounts = array_fill_keys($activities, 0);
            $priorityCounts = array_fill(0, $maxPriorities, array_fill_keys($activities, 0));
            foreach ($codesForClass as $code) {
                $row = $byCode->get($code);
                if ($row) {
                    if (!is_null($row->voted_at)) $voted++;
                    if (!is_null($row->paid_at)) $paid++;
                    if (!is_null($row->consent_received_at)) $consent++;
                    if (!is_null($row->priority_id)) {
                        $fa = $finalActivitiesByPriorityId->get($row->priority_id);
                        if ($fa && isset($finalCounts[$fa->activity_name])) {
                            $finalCounts[$fa->activity_name]++;
                        }
                    }
                    $vid = (int) $row->id;
                    if (isset($priorityByVoter[$vid])) {
                        for ($p = 1; $p <= $maxPriorities; $p++) {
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
                'consent' => $consent,
                'final' => $finalCounts,
                'priorities' => $priorityCounts,
            ];

            $totalAccumulator['total'] += $total;
            $totalAccumulator['voted'] += $voted;
            $totalAccumulator['paid'] += $paid;
            $totalAccumulator['consent'] += $consent;
            foreach ($finalCounts as $an => $cnt) {
                $totalAccumulator['final'][$an] += $cnt;
            }
            for ($p = 0; $p < $maxPriorities; $p++) {
                foreach ($priorityCounts[$p] as $an => $cnt) {
                    $totalAccumulator['priorities'][$p][$an] += $cnt;
                }
            }
        }

        $votersByCode = [];
        foreach ($codes as $code) {
            $row = $byCode->get($code);
            if (!$row) continue;
            $voted = !is_null($row->voted_at);
            $paid = !is_null($row->paid_at);
            $consent = !is_null($row->consent_received_at);
            $finalActivity = '';
            if (!is_null($row->priority_id)) {
                $fa = $finalActivitiesByPriorityId->get($row->priority_id);
                $finalActivity = $fa->activity_name ?? '';
            }
            $priorityNames = [];
            $vid = (int) $row->id;
            for ($p = 1; $p <= $maxPriorities; $p++) {
                $priorityNames[] = $priorityByVoter[$vid][$p] ?? '';
            }
            $votersByCode[$code] = [
                'voted' => $voted,
                'paid' => $paid,
                'consent' => $consent,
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
            'maxPriorities' => $maxPriorities,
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

    /* This thing outputs this:
     * - activity: { id, name }
     * - fields: [ { id, label, required, options: [ { index, label } ] } ]
     * - overview: { totalFinal:int, paid:int, fieldCounts: { [fieldId]: { options: { [optionId]: count }, unset?: int } } }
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
            ->select('voters.id as voter_id', 'voters.code', 'voters.paid_at', 'voters.consent_received_at', 'voters.priority_id')
            ->get();
        $totalFinal = $finalRows->count();
        $paidCount = $finalRows->filter(fn ($r) => !is_null($r->paid_at))->count();
        $consentCount = $finalRows->filter(fn ($r) => !is_null($r->consent_received_at))->count();
        $priorityIds = $finalRows->pluck('priority_id')->filter()->unique()->values();
        $priorityIdToCode = [];
        $codeToPaid = [];
        $codeToConsent = [];
        foreach ($finalRows as $r) {
            $priorityIdToCode[(int) $r->priority_id] = (string) $r->code;
            $codeToPaid[(string) $r->code] = !is_null($r->paid_at);
            $codeToConsent[(string) $r->code] = !is_null($r->consent_received_at);
        }

        $fieldRows = DB::table('activity_fields')
            ->where('activity_id', $activityId)
            ->where('type', ActivityFieldType::Select->value)
            ->select('id', 'label', 'required')
            ->orderBy('id')
            ->get();
        $fieldIds = $fieldRows->pluck('id')->map(fn ($id) => (int) $id)->all();
        $optionsByField = collect();
        if (!empty($fieldIds)) {
            $optionsByField = DB::table('activity_field_options')
                ->whereIn('activity_field_id', $fieldIds)
                ->select('id', 'activity_field_id', 'label')
                ->orderBy('id')
                ->get()
                ->groupBy('activity_field_id');
        }
        $fields = [];
        $optionLabelsByField = [];
        foreach ($fieldRows as $fr) {
            $fieldId = (int) $fr->id;
            $opts = ($optionsByField->get($fieldId) ?? collect())
                ->map(function ($option) use (&$optionLabelsByField, $fieldId) {
                    $optionId = (int) $option->id;
                    $label = (string) $option->label;
                    $optionLabelsByField[$fieldId][$optionId] = $label;

                    return [
                        'index' => $optionId,
                        'label' => $label,
                    ];
                })
                ->values()
                ->all();
            $fields[] = [
                'id' => $fieldId,
                'label' => (string) $fr->label,
                'required' => (bool) $fr->required,
                'options' => $opts,
            ];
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
        $answerRows = collect();
        if (!empty($priorityIds)) {
            $answerRows = DB::table('voter_activity_fields')
                ->whereIn('priority_id', $priorityIds->all())
                ->whereIn('activity_field_id', $fieldIds)
                ->select('priority_id', 'activity_field_id', 'value')
                ->get();
        }
        $answersByPriority = [];
        foreach ($answerRows as $row) {
            $pid = (int) $row->priority_id;
            $fid = (int) $row->activity_field_id;
            if (!isset($answersByPriority[$pid])) $answersByPriority[$pid] = [];
            $answersByPriority[$pid][$fid] = $row->value;
        }

        $votersByCode = [];
        foreach ($finalRows as $r) {
            $code = (string) $r->code;
            $pid = (int) $r->priority_id;
            $answers = [];
            foreach ($fields as $f) {
                $fid = $f['id'];
                $raw = $answersByPriority[$pid][$fid] ?? null;
                $index = null;
                $label = null;
                if (!is_null($raw)) {
                    if (is_numeric($raw)) {
                        $index = (int) $raw;
                    } else {
                        $data = is_array($raw) ? $raw : json_decode($raw ?? '{}', true);
                        $index = is_array($data) && isset($data['option_id'])
                            ? (int) $data['option_id']
                            : null;
                    }
                    $label = $index ? ($optionLabelsByField[$fid][$index] ?? null) : null;
                }
                $answers[$fid] = [
                    'index' => $index,
                    'label' => $label,
                ];
                if (!is_null($index)) {
                    $fieldCounts[$fid]['options'][$index] = ($fieldCounts[$fid]['options'][$index] ?? 0) + 1;
                    $answeredNonNull[$fid] = ($answeredNonNull[$fid] ?? 0) + 1;
                }
            }
            $votersByCode[$code] = [
                'paid' => !is_null($r->paid_at),
                'consent' => !is_null($r->consent_received_at),
                'answers' => $answers,
            ];
        }

        foreach ($fields as $f) {
            if (!$f['required']) {
                $totalForField = $totalFinal;
                $answered = $answeredNonNull[$f['id']] ?? 0;
                $fieldCounts[$f['id']]['unset'] = max(0, $totalForField - $answered);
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
                'consent' => $consentCount,
                'fieldCounts' => $fieldCounts,
            ],
            'votersByCode' => $votersByCode,
        ];
    }
}
