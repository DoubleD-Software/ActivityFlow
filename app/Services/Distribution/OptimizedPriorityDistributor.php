<?php

namespace App\Services\Distribution;

use SplPriorityQueue;

final class OptimizedPriorityDistributor
{
    /** @var array<int, array<int, array{to: int, reverse: int, capacity: int, cost: int}>> */
    private array $graph = [];

    /**
     * @param  array<int>  $voterIds
     * @param  array<int, array<int, array{id: int, activity_id: int, priority: int, fallback?: bool}>>  $prioritiesByVoter
     * @param  array<int, int|null>  $activityCaps
     * @param  array<int, int>  $activityCounts
     * @param  array<int>  $preferredVoterIds
     * @return array<int, array{priority_id: int, activity_id: int}>
     */
    public function distribute(
        array $voterIds,
        array $prioritiesByVoter,
        array $activityCaps,
        array $activityCounts,
        array $preferredVoterIds = []
    ): array
    {
        if (empty($voterIds)) {
            return [];
        }

        $remainingCapacity = [];
        foreach ($activityCaps as $activityId => $cap) {
            $activityId = (int) $activityId;
            $used = $activityCounts[$activityId] ?? 0;
            $remainingCapacity[$activityId] = $cap === null
                ? count($voterIds)
                : max(0, (int) $cap - $used);
        }

        $availableActivityIds = array_keys(array_filter(
            $remainingCapacity,
            fn (int $capacity): bool => $capacity > 0
        ));
        if (empty($availableActivityIds)) {
            return [];
        }

        shuffle($voterIds);
        shuffle($availableActivityIds);

        $source = 0;
        $nextNode = 1;
        $voterNodes = [];
        foreach ($voterIds as $voterId) {
            $voterNodes[(int) $voterId] = $nextNode++;
        }

        $activityNodes = [];
        foreach ($availableActivityIds as $activityId) {
            $activityNodes[(int) $activityId] = $nextNode++;
        }
        $sink = $nextNode;
        $this->graph = array_fill(0, $sink + 1, []);

        $preferredVoters = array_fill_keys(array_map('intval', $preferredVoterIds), true);
        $maximumRank = 0;
        foreach ($prioritiesByVoter as $priorities) {
            foreach ($priorities as $priority) {
                if ($priority['fallback'] ?? false) {
                    continue;
                }
                $maximumRank = max($maximumRank, (int) ($priority['priority'] ?? 0));
            }
        }
        $lateVoterCost = (count($voterIds) * ($maximumRank + 1)) + 1;

        foreach ($voterNodes as $voterId => $voterNode) {
            $this->addEdge(
                $source,
                $voterNode,
                1,
                isset($preferredVoters[$voterId]) ? 0 : $lateVoterCost
            );
        }
        foreach ($activityNodes as $activityId => $activityNode) {
            $this->addEdge($activityNode, $sink, $remainingCapacity[$activityId], 0);
        }

        $choiceEdges = [];
        foreach ($voterNodes as $voterId => $voterNode) {
            $seenActivityIds = [];
            foreach ($prioritiesByVoter[$voterId] ?? [] as $priority) {
                if ($priority['fallback'] ?? false) {
                    continue;
                }
                $activityId = (int) ($priority['activity_id'] ?? 0);
                if (! isset($activityNodes[$activityId]) || isset($seenActivityIds[$activityId])) {
                    continue;
                }
                $seenActivityIds[$activityId] = true;

                $edgeIndex = $this->addEdge(
                    $voterNode,
                    $activityNodes[$activityId],
                    1,
                    max(0, (int) ($priority['priority'] ?? 0))
                );
                $choiceEdges[] = [
                    'voter_id' => $voterId,
                    'priority_id' => (int) $priority['id'],
                    'activity_id' => $activityId,
                    'node' => $voterNode,
                    'edge' => $edgeIndex,
                ];
            }
        }

        $this->runMinCostMaximumFlow($source, $sink);

        $assignments = [];
        foreach ($choiceEdges as $choiceEdge) {
            if ($this->graph[$choiceEdge['node']][$choiceEdge['edge']]['capacity'] !== 0) {
                continue;
            }
            $assignments[$choiceEdge['voter_id']] = [
                'priority_id' => $choiceEdge['priority_id'],
                'activity_id' => $choiceEdge['activity_id'],
            ];
        }

        return $assignments;
    }

    private function addEdge(int $from, int $to, int $capacity, int $cost): int
    {
        $forwardIndex = count($this->graph[$from]);
        $reverseIndex = count($this->graph[$to]);

        $this->graph[$from][] = [
            'to' => $to,
            'reverse' => $reverseIndex,
            'capacity' => $capacity,
            'cost' => $cost,
        ];
        $this->graph[$to][] = [
            'to' => $from,
            'reverse' => $forwardIndex,
            'capacity' => 0,
            'cost' => -$cost,
        ];

        return $forwardIndex;
    }

    private function runMinCostMaximumFlow(int $source, int $sink): void
    {
        $nodeCount = count($this->graph);
        $potentials = array_fill(0, $nodeCount, 0);
        $infinity = PHP_INT_MAX;

        while (true) {
            $distances = array_fill(0, $nodeCount, $infinity);
            $previousNodes = array_fill(0, $nodeCount, -1);
            $previousEdges = array_fill(0, $nodeCount, -1);
            $distances[$source] = 0;

            $queue = new SplPriorityQueue;
            $queue->setExtractFlags(SplPriorityQueue::EXTR_BOTH);
            $queue->insert($source, 0);

            while (! $queue->isEmpty()) {
                $item = $queue->extract();
                $node = (int) $item['data'];
                $distance = -(int) $item['priority'];
                if ($distance !== $distances[$node]) {
                    continue;
                }

                foreach ($this->graph[$node] as $edgeIndex => $edge) {
                    if ($edge['capacity'] <= 0) {
                        continue;
                    }

                    $next = $edge['to'];
                    $nextDistance = $distance + $edge['cost'] + $potentials[$node] - $potentials[$next];
                    if ($nextDistance >= $distances[$next]) {
                        continue;
                    }

                    $distances[$next] = $nextDistance;
                    $previousNodes[$next] = $node;
                    $previousEdges[$next] = $edgeIndex;
                    $queue->insert($next, -$nextDistance);
                }
            }

            if ($distances[$sink] === $infinity) {
                return;
            }

            foreach ($distances as $node => $distance) {
                if ($distance !== $infinity) {
                    $potentials[$node] += $distance;
                }
            }

            $node = $sink;
            while ($node !== $source) {
                $previousNode = $previousNodes[$node];
                $edgeIndex = $previousEdges[$node];
                $reverseIndex = $this->graph[$previousNode][$edgeIndex]['reverse'];

                $this->graph[$previousNode][$edgeIndex]['capacity']--;
                $this->graph[$node][$reverseIndex]['capacity']++;
                $node = $previousNode;
            }
        }
    }
}
