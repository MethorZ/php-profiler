<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Analysis;

use MethorZ\Profiler\Concern\NormalizesMetricValues;

use function count;

/**
 * Compare two sets of metrics to analyze performance changes.
 *
 * Useful for measuring optimization impact or detecting regressions.
 *
 * @phpstan-type DurationChange array{before: int|float, after: int|float, absolute_change: int|float, percentage_change: int|float, improved: bool, regressed: bool}
 * @phpstan-type MemoryChange array{before_mb: float, after_mb: float, absolute_change_mb: float, percentage_change: int|float, improved: bool}
 * @phpstan-type PhaseChange array{before: int|float, after: int|float, absolute_change: int|float, percentage_change: int|float, improved: bool}
 * @phpstan-type CountChange array{before: int|float, after: int|float, change: int|float}
 * @phpstan-type Summary array{status: string, messages: list<string>, overall_change_percent: int|float}
 */
final class MetricsComparator
{
    use NormalizesMetricValues;

    private float $regressionThreshold = 0.1; // 10% slower is regression

    public function setRegressionThreshold(float $threshold): self
    {
        $this->regressionThreshold = $threshold;
        return $this;
    }

    /**
     * Compare two metric sets and return analysis.
     *
     * @param array<string, mixed> $before Baseline metrics
     * @param array<string, mixed> $after Current metrics
     *
     * @return array{
     *     duration: DurationChange,
     *     memory: MemoryChange,
     *     phases: array<array-key, PhaseChange>,
     *     counts: array<array-key, CountChange>,
     *     summary: Summary,
     * }
     */
    public function compare(array $before, array $after): array
    {
        $duration = $this->compareDuration($before, $after);
        $memory = $this->compareMemory($before, $after);
        $phases = $this->comparePhases($before, $after);

        return [
            'duration' => $duration,
            'memory' => $memory,
            'phases' => $phases,
            'counts' => $this->compareCounts($before, $after),
            'summary' => $this->generateSummary($duration, $memory, $phases),
        ];
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return DurationChange
     */
    private function compareDuration(array $before, array $after): array
    {
        $beforeTotal = $this->toNumber($before['total'] ?? 0.0, 'total');
        $afterTotal = $this->toNumber($after['total'] ?? 0.0, 'total');

        $absolute = $afterTotal - $beforeTotal;
        $percentage = $beforeTotal > 0 ? ($absolute / $beforeTotal) * 100 : 0.0;

        return [
            'before' => $beforeTotal,
            'after' => $afterTotal,
            'absolute_change' => $absolute,
            'percentage_change' => $percentage,
            'improved' => $absolute < 0,
            'regressed' => $percentage > ($this->regressionThreshold * 100),
        ];
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return MemoryChange
     */
    private function compareMemory(array $before, array $after): array
    {
        $beforeMemory = $this->toNumber(
            $this->toArray($before['memory'] ?? [], 'memory')['current'] ?? 0,
            'memory.current',
        );
        $afterMemory = $this->toNumber(
            $this->toArray($after['memory'] ?? [], 'memory')['current'] ?? 0,
            'memory.current',
        );

        $absolute = $afterMemory - $beforeMemory;
        $percentage = $beforeMemory > 0 ? ($absolute / $beforeMemory) * 100 : 0.0;

        return [
            'before_mb' => round($beforeMemory / 1024 / 1024, 2),
            'after_mb' => round($afterMemory / 1024 / 1024, 2),
            'absolute_change_mb' => round($absolute / 1024 / 1024, 2),
            'percentage_change' => $percentage,
            'improved' => $absolute < 0,
        ];
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return array<array-key, PhaseChange>
     */
    private function comparePhases(array $before, array $after): array
    {
        $beforePhases = $this->toArray($before['phases'] ?? [], 'phases');
        $afterPhases = $this->toArray($after['phases'] ?? [], 'phases');

        $allPhases = array_unique(array_merge(array_keys($beforePhases), array_keys($afterPhases)));
        $comparison = [];

        foreach ($allPhases as $phase) {
            $beforeDuration = $this->toNumber($beforePhases[$phase] ?? 0.0, 'phases.' . $phase);
            $afterDuration = $this->toNumber($afterPhases[$phase] ?? 0.0, 'phases.' . $phase);

            $absolute = $afterDuration - $beforeDuration;
            $percentage = $beforeDuration > 0 ? ($absolute / $beforeDuration) * 100 : 0.0;

            $comparison[$phase] = [
                'before' => $beforeDuration,
                'after' => $afterDuration,
                'absolute_change' => $absolute,
                'percentage_change' => $percentage,
                'improved' => $absolute < 0,
            ];
        }

        return $comparison;
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return array<array-key, CountChange>
     */
    private function compareCounts(array $before, array $after): array
    {
        $beforeCounts = $this->toArray($before['counts'] ?? [], 'counts');
        $afterCounts = $this->toArray($after['counts'] ?? [], 'counts');

        $allCounts = array_unique(array_merge(array_keys($beforeCounts), array_keys($afterCounts)));
        $comparison = [];

        foreach ($allCounts as $name) {
            $beforeValue = $this->toNumber($beforeCounts[$name] ?? 0, 'counts.' . $name);
            $afterValue = $this->toNumber($afterCounts[$name] ?? 0, 'counts.' . $name);

            $comparison[$name] = [
                'before' => $beforeValue,
                'after' => $afterValue,
                'change' => $afterValue - $beforeValue,
            ];
        }

        return $comparison;
    }

    /**
     * @param DurationChange $duration
     * @param MemoryChange $memory
     * @param array<array-key, PhaseChange> $phases
     *
     * @return Summary
     */
    private function generateSummary(array $duration, array $memory, array $phases): array
    {
        $messages = [];
        $status = 'unchanged';

        // Duration summary
        if ($duration['regressed']) {
            $status = 'regressed';
            $messages[] = sprintf(
                'Performance regression: %.1f%% slower (%.2fs → %.2fs)',
                $duration['percentage_change'],
                $duration['before'],
                $duration['after'],
            );
        } elseif ($duration['improved']) {
            $status = 'improved';
            $messages[] = sprintf(
                'Performance improvement: %.1f%% faster (%.2fs → %.2fs)',
                abs($duration['percentage_change']),
                $duration['before'],
                $duration['after'],
            );
        }

        // Memory summary
        if (abs($memory['percentage_change']) > 10) {
            $verb = $memory['improved'] ? 'reduced' : 'increased';
            $messages[] = sprintf(
                'Memory %s: %.1f%% (%.1fMB → %.1fMB)',
                $verb,
                abs($memory['percentage_change']),
                $memory['before_mb'],
                $memory['after_mb'],
            );
        }

        // Phase highlights
        $significantPhases = array_filter(
            $phases,
            static fn(array $phase): bool => abs($phase['percentage_change']) > 20,
        );

        if (count($significantPhases) > 0) {
            $messages[] = sprintf('%d phases changed significantly', count($significantPhases));
        }

        return [
            'status' => $status,
            'messages' => $messages,
            'overall_change_percent' => $duration['percentage_change'],
        ];
    }
}
