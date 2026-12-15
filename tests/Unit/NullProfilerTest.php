<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Tests\Unit;

use MethorZ\Profiler\NullProfiler;
use MethorZ\Profiler\OperationProfiler;
use PHPUnit\Framework\TestCase;

final class NullProfilerTest extends TestCase
{
    public function testAllOperationsAreNoOps(): void
    {
        $profiler = new NullProfiler('test_operation');

        $profiler->checkpoint('phase');
        $profiler->addCount('rows', 3);
        $profiler->incrementCount('rows');
        $profiler->addContext('key', 'value');

        $this->assertInstanceOf(OperationProfiler::class, $profiler);
        $this->assertSame(0.0, $profiler->elapsed());
        $this->assertSame(0, $profiler->currentMemory());
        $this->assertSame([], $profiler->end());
    }
}
