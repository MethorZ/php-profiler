<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Database;

/**
 * Interface for database query analysis and explanation.
 *
 * Implementations can provide EXPLAIN output for slow queries
 * to help identify performance issues.
 */
interface QueryExplainer
{
    /**
     * Explain a query and return analysis data: the EXPLAIN rows, or an `error` entry.
     *
     * @return array<array-key, mixed>
     */
    public function explain(string $query): array;

    /**
     * Check if query needs optimization based on EXPLAIN output.
     *
     * @param array<array-key, mixed> $explainData
     */
    public function needsOptimization(array $explainData): bool;

    /**
     * Get suggestions for query optimization.
     *
     * @param array<array-key, mixed> $explainData
     *
     * @return array<int, string>
     */
    public function getSuggestions(array $explainData): array;
}
