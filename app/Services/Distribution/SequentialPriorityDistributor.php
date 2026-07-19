<?php

namespace App\Services\Distribution;

final class SequentialPriorityDistributor
{
    /**
     * @param  array<int>  $voterIds
     * @param  array<int>  $fallbackActivityIds
     * @param  array<int, int>  $activityCounts
     * @param  array<int, int|null>  $activityCaps
     * @param  array<int, array<int, array{id: int, activity_id: int, priority: int, fallback?: bool}>>  $prioritiesByVoter
     * @return array{
     *     assignments: array<int, array{voter_id: int, priority_id: int|null, activity_id: int, fallback: bool}>,
     *     failed_voter_ids: array<int>,
     *     activity_counts: array<int, int>
     * }
     */
    public function distribute(
        array $voterIds,
        bool $usePriorities,
        array $fallbackActivityIds,
        array $activityCounts,
        array $activityCaps,
        array $prioritiesByVoter
    ): array
    {
        shuffle($voterIds);

        $assignments = [];
        $failedVoterIds = [];

        foreach ($voterIds as $voterId) {
            $voterId = (int) $voterId;
            $selectedPriorityId = null;
            $selectedActivityId = null;
            $usesFallback = false;

            if ($usePriorities) {
                foreach ($prioritiesByVoter[$voterId] ?? [] as $priority) {
                    if ($priority['fallback'] ?? false) {
                        continue;
                    }

                    $activityId = (int) ($priority['activity_id'] ?? 0);
                    if ($activityId && $this->canAssignActivity($activityId, $activityCounts, $activityCaps)) {
                        $selectedPriorityId = (int) $priority['id'];
                        $selectedActivityId = $activityId;
                        break;
                    }
                }
            }

            if ($selectedActivityId === null) {
                $shuffledFallbackActivityIds = $fallbackActivityIds;
                shuffle($shuffledFallbackActivityIds);

                foreach ($shuffledFallbackActivityIds as $fallbackActivityId) {
                    $fallbackActivityId = (int) $fallbackActivityId;
                    if (! $this->canAssignActivity($fallbackActivityId, $activityCounts, $activityCaps)) {
                        continue;
                    }

                    $selectedActivityId = $fallbackActivityId;
                    $usesFallback = true;
                    break;
                }
            }

            if ($selectedActivityId === null) {
                $failedVoterIds[] = $voterId;
                continue;
            }

            $activityCounts[$selectedActivityId] = ($activityCounts[$selectedActivityId] ?? 0) + 1;
            $assignments[] = [
                'voter_id' => $voterId,
                'priority_id' => $selectedPriorityId,
                'activity_id' => $selectedActivityId,
                'fallback' => $usesFallback,
            ];
        }

        return [
            'assignments' => $assignments,
            'failed_voter_ids' => $failedVoterIds,
            'activity_counts' => $activityCounts,
        ];
    }

    /**
     * @param  array<int, int>  $activityCounts
     * @param  array<int, int|null>  $activityCaps
     */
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
}
