<?php

namespace App\Services\Distribution;

use App\Enums\ActivityFieldType;
use App\Settings\GeneralSettings;
use Illuminate\Support\Facades\DB;

final class PriorityDistributionService
{
    public const STRATEGY_OPTIMIZED = 'optimized';

    public const STRATEGY_SEQUENTIAL = 'sequential';

    public function __construct(
        private readonly OptimizedPriorityDistributor $optimizedDistributor,
        private readonly SequentialPriorityDistributor $sequentialDistributor
    ) {}

    public function distribute(
        int|array|null $fallbackActivityIds = null,
        bool $anyFallbackActivity = false,
        string $strategy = self::STRATEGY_SEQUENTIAL
    ): array
    {
        $fallbackActivityIds = is_array($fallbackActivityIds)
            ? $fallbackActivityIds
            : [$fallbackActivityIds];
        $fallbackActivityIds = array_values(array_unique(array_filter(
            array_map('intval', $fallbackActivityIds),
            fn (int $activityId): bool => $activityId > 0
        )));

        if ($anyFallbackActivity) {
            $fallbackActivityIds = DB::table('activities')->pluck('id')->all();
        } else {
            $fallbackActivityIds = DB::table('activities')
                ->whereIn('id', $fallbackActivityIds)
                ->pluck('id')
                ->all();
        }
        $fallbackActivityIds = array_map('intval', $fallbackActivityIds);

        if (empty($fallbackActivityIds)) {
            return ['status' => 'error', 'message' => 'At least one fallback activity must be selected.'];
        }

        if (! in_array($strategy, [self::STRATEGY_OPTIMIZED, self::STRATEGY_SEQUENTIAL], true)) {
            return ['status' => 'error', 'message' => 'Unknown distribution strategy.'];
        }

        $phase1End = app(GeneralSettings::class)->phase_1_end;
        if (! $phase1End) {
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

        $orderedVoterIds = array_merge($earlyVoterIds, $lateVoterIds, $noVoteVoterIds);
        $skipped = DB::table('voters')->whereNotNull('priority_id')->count();
        if (empty($orderedVoterIds)) {
            return $this->successfulResult(0, $skipped, []);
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
            ->select('id', 'voter_id', 'activity_id', 'priority', 'fallback')
            ->get();
        foreach ($priorityRows as $row) {
            $voterId = (int) $row->voter_id;
            $prioritiesByVoter[$voterId][] = [
                'id' => (int) $row->id,
                'activity_id' => (int) $row->activity_id,
                'priority' => (int) $row->priority,
                'fallback' => (bool) $row->fallback,
            ];
        }

        $fallbackFieldDefaults = [];
        foreach ($fallbackActivityIds as $fallbackActivityId) {
            $fallbackFieldDefaults[$fallbackActivityId] = $this->getFallbackFieldDefaults($fallbackActivityId);
        }

        $assigned = 0;
        $failedCodes = [];
        DB::transaction(function () use (
            $strategy,
            $earlyVoterIds,
            $lateVoterIds,
            $noVoteVoterIds,
            $fallbackActivityIds,
            $activityCaps,
            &$activityCounts,
            &$prioritiesByVoter,
            $voterCodes,
            $fallbackFieldDefaults,
            &$assigned,
            &$failedCodes
        ): void {
            if ($strategy === self::STRATEGY_OPTIMIZED) {
                $votedVoterIds = array_merge($earlyVoterIds, $lateVoterIds);
                $assignments = $this->optimizedDistributor->distribute(
                    $votedVoterIds,
                    $prioritiesByVoter,
                    $activityCaps,
                    $activityCounts,
                    $earlyVoterIds
                );
                foreach ($assignments as $voterId => $assignment) {
                    DB::table('voters')
                        ->where('id', $voterId)
                        ->update(['priority_id' => $assignment['priority_id']]);
                    $activityId = $assignment['activity_id'];
                    $activityCounts[$activityId] = ($activityCounts[$activityId] ?? 0) + 1;
                    $assigned++;
                }

                $unmatchedVoterIds = array_values(array_diff($votedVoterIds, array_keys($assignments)));
                $this->applySequentialDistribution(
                    $unmatchedVoterIds,
                    false,
                    $fallbackActivityIds,
                    $activityCounts,
                    $activityCaps,
                    $prioritiesByVoter,
                    $voterCodes,
                    $fallbackFieldDefaults,
                    $assigned,
                    $failedCodes
                );
                $this->applySequentialDistribution(
                    $noVoteVoterIds,
                    false,
                    $fallbackActivityIds,
                    $activityCounts,
                    $activityCaps,
                    $prioritiesByVoter,
                    $voterCodes,
                    $fallbackFieldDefaults,
                    $assigned,
                    $failedCodes
                );

                return;
            }

            $this->applySequentialDistribution(
                $earlyVoterIds,
                true,
                $fallbackActivityIds,
                $activityCounts,
                $activityCaps,
                $prioritiesByVoter,
                $voterCodes,
                $fallbackFieldDefaults,
                $assigned,
                $failedCodes
            );
            $this->applySequentialDistribution(
                $lateVoterIds,
                true,
                $fallbackActivityIds,
                $activityCounts,
                $activityCaps,
                $prioritiesByVoter,
                $voterCodes,
                $fallbackFieldDefaults,
                $assigned,
                $failedCodes
            );
            $this->applySequentialDistribution(
                $noVoteVoterIds,
                false,
                $fallbackActivityIds,
                $activityCounts,
                $activityCaps,
                $prioritiesByVoter,
                $voterCodes,
                $fallbackFieldDefaults,
                $assigned,
                $failedCodes
            );
        });

        return $this->successfulResult($assigned, $skipped, $failedCodes);
    }

    private function successfulResult(int $assigned, int $skipped, array $failedCodes): array
    {
        $voted = DB::table('voters')->whereNotNull('voted_at')->count();
        $selected = DB::table('voters')
            ->join('voter_priorities as final_priorities', 'final_priorities.id', '=', 'voters.priority_id')
            ->whereNotNull('voters.voted_at')
            ->where('final_priorities.fallback', false)
            ->whereColumn('final_priorities.voter_id', 'voters.id')
            ->count();

        return [
            'status' => 'ok',
            'assigned' => $assigned,
            'skipped' => $skipped,
            'failed' => count($failedCodes),
            'failedCodes' => $failedCodes,
            'voted' => $voted,
            'selected' => $selected,
            'percentage' => $voted > 0 ? ($selected / $voted) * 100 : 0.0,
        ];
    }

    private function applySequentialDistribution(
        array $voterIds,
        bool $usePriorities,
        array $fallbackActivityIds,
        array &$activityCounts,
        array $activityCaps,
        array &$prioritiesByVoter,
        array $voterCodes,
        array $fallbackFieldDefaults,
        int &$assigned,
        array &$failedCodes
    ): void
    {
        $result = $this->sequentialDistributor->distribute(
            $voterIds,
            $usePriorities,
            $fallbackActivityIds,
            $activityCounts,
            $activityCaps,
            $prioritiesByVoter
        );
        $activityCounts = $result['activity_counts'];

        foreach ($result['assignments'] as $assignment) {
            $voterId = $assignment['voter_id'];
            $selectedPriorityId = $assignment['priority_id'];
            if ($assignment['fallback']) {
                $activityId = $assignment['activity_id'];
                $selectedPriorityId = $this->getOrCreateFallbackPriorityId(
                    $voterId,
                    $activityId,
                    $prioritiesByVoter,
                    $fallbackFieldDefaults[$activityId] ?? []
                );
            }

            DB::table('voters')
                ->where('id', $voterId)
                ->update(['priority_id' => $selectedPriorityId]);
            $assigned++;
        }

        foreach ($result['failed_voter_ids'] as $voterId) {
            $failedCodes[] = (string) ($voterCodes[$voterId] ?? $voterId);
        }
    }

    private function getOrCreateFallbackPriorityId(
        int $voterId,
        int $fallbackActivityId,
        array &$prioritiesByVoter,
        array $fallbackFieldDefaults
    ): int
    {
        $current = $prioritiesByVoter[$voterId] ?? [];
        foreach ($current as $priority) {
            if ((int) ($priority['activity_id'] ?? 0) === $fallbackActivityId) {
                return (int) $priority['id'];
            }
        }

        $nextPriority = 0;
        if (! empty($current)) {
            $last = end($current);
            $nextPriority = (int) ($last['priority'] ?? count($current) - 1) + 1;
        }

        $newId = DB::table('voter_priorities')->insertGetId([
            'voter_id' => $voterId,
            'activity_id' => $fallbackActivityId,
            'priority' => $nextPriority,
            'fallback' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (! empty($fallbackFieldDefaults)) {
            $this->createFallbackFieldDefaults($newId, $fallbackFieldDefaults);
        }

        $prioritiesByVoter[$voterId][] = [
            'id' => $newId,
            'activity_id' => $fallbackActivityId,
            'priority' => $nextPriority,
            'fallback' => true,
        ];

        return $newId;
    }

    private function getFallbackFieldDefaults(int $activityId): array
    {
        $fields = DB::table('activity_fields')
            ->where('activity_id', $activityId)
            ->where('type', ActivityFieldType::Select->value)
            ->whereNotNull('default_value')
            ->select('id', 'default_value')
            ->get();

        $defaults = [];
        foreach ($fields as $field) {
            $optionId = (int) $field->default_value;
            if (! $optionId) {
                continue;
            }
            $optionExists = DB::table('activity_field_options')
                ->where('id', $optionId)
                ->where('activity_field_id', (int) $field->id)
                ->exists();
            if ($optionExists) {
                $defaults[(int) $field->id] = $optionId;
            }
        }

        return $defaults;
    }

    private function createFallbackFieldDefaults(int $priorityId, array $defaults): void
    {
        $rows = [];
        foreach ($defaults as $fieldId => $optionId) {
            $rows[] = [
                'priority_id' => $priorityId,
                'activity_field_id' => (int) $fieldId,
                'value' => (string) $optionId,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if (! empty($rows)) {
            DB::table('voter_activity_fields')->insert($rows);
        }
    }
}
