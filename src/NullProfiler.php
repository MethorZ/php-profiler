<?php

declare(strict_types=1);

namespace MethorZ\Profiler;

/**
 * Null object pattern for disabled profiler.
 *
 * All operations are no-ops to ensure zero overhead when profiling is disabled.
 *
 * @internal
 */
final class NullProfiler extends OperationProfiler
{
    /**
     * @param string $_operation Operation name (unused in null profiler)
     */
    public function __construct(string $_operation)
    {
        // Don't call parent constructor (no initialization)
    }

    public function checkpoint(string $_name): void
    {
        // No-op
    }

    public function addCount(string $_name, int $_value): void
    {
        // No-op
    }

    public function incrementCount(string $_name, int $_increment = 1): void
    {
        // No-op
    }

    public function addContext(string $_key, mixed $_value): void
    {
        // No-op
    }

    public function end(): array
    {
        return [];
    }

    public function elapsed(): float
    {
        return 0.0;
    }

    public function currentMemory(): int
    {
        return 0;
    }
}
