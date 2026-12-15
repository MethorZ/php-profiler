<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Tests\Unit\Formatter;

use MethorZ\Profiler\Exception\ProfilingException;
use MethorZ\Profiler\Formatter\ConsoleFormatter;
use PHPUnit\Framework\TestCase;

final class ConsoleFormatterTest extends TestCase
{
    public function testFormatBasicMetrics(): void
    {
        $formatter = new ConsoleFormatter();
        $metrics = [
            'operation' => 'test_operation',
            'total' => 0.125,
        ];

        $output = $formatter->format($metrics);

        $this->assertStringContainsString('Operation: test_operation', $output);
        $this->assertStringContainsString('Total: 125.00ms', $output);
    }

    public function testFormatWithPhases(): void
    {
        $formatter = new ConsoleFormatter();
        $metrics = [
            'operation' => 'test_operation',
            'total' => 0.100,
            'phases' => [
                'prep' => 0.010,
                'exec' => 0.080,
                'hydrate' => 0.010,
            ],
        ];

        $output = $formatter->format($metrics);

        $this->assertStringContainsString('Phases:', $output);
        $this->assertStringContainsString('prep:', $output);
        $this->assertStringContainsString('exec:', $output);
        $this->assertStringContainsString('hydrate:', $output);
    }

    public function testFormatWithPercentages(): void
    {
        $formatter = new ConsoleFormatter(showPercentages: true);
        $metrics = [
            'total' => 0.100,
            'phases' => ['prep' => 0.010, 'exec' => 0.090],
        ];

        $output = $formatter->format($metrics);

        $this->assertStringContainsString('10.0%', $output);
        $this->assertStringContainsString('90.0%', $output);
    }

    public function testFormatWithoutPercentages(): void
    {
        $formatter = new ConsoleFormatter(showPercentages: false);
        $metrics = [
            'total' => 0.100,
            'phases' => ['prep' => 0.010],
        ];

        $output = $formatter->format($metrics);

        $this->assertStringNotContainsString('%', $output);
    }

    public function testFormatWithMemory(): void
    {
        $formatter = new ConsoleFormatter();
        $metrics = [
            'total' => 0.100,
            'memory' => [
                'current_mb' => 45.5,
                'peak_mb' => 48.2,
                'delta_mb' => 2.7,
            ],
        ];

        $output = $formatter->format($metrics);

        $this->assertStringContainsString('Memory:', $output);
        $this->assertStringContainsString('45.5MB', $output);
        $this->assertStringContainsString('peak: 48.2MB', $output);
        $this->assertStringContainsString('Δ+2.7MB', $output);
    }

    public function testFormatWithCounts(): void
    {
        $formatter = new ConsoleFormatter();
        $metrics = [
            'total' => 0.100,
            'counts' => [
                'rows' => 2340,
                'accounts' => 150,
            ],
        ];

        $output = $formatter->format($metrics);

        $this->assertStringContainsString('Counts:', $output);
        $this->assertStringContainsString('rows: 2340', $output);
        $this->assertStringContainsString('accounts: 150', $output);
    }

    public function testFormatWithWarnings(): void
    {
        $formatter = new ConsoleFormatter();
        $metrics = [
            'total' => 0.100,
            'context' => [
                'warnings' => [
                    'Slow operation: 1.25s',
                    'High memory usage: 512MB',
                ],
            ],
        ];

        $output = $formatter->format($metrics);

        $this->assertStringContainsString('Warnings:', $output);
        $this->assertStringContainsString('Slow operation: 1.25s', $output);
        $this->assertStringContainsString('High memory usage: 512MB', $output);
    }

    public function testFormatWithCustomIndent(): void
    {
        $formatter = new ConsoleFormatter(indentSize: 4);
        $metrics = [
            'total' => 0.100,
            'phases' => ['prep' => 0.010],
        ];

        $output = $formatter->format($metrics);

        // Should have 4 spaces of indentation
        $this->assertStringContainsString('    prep:', $output);
    }

    public function testFormatRejectsNonNumericPhaseDuration(): void
    {
        $formatter = new ConsoleFormatter();

        $this->expectException(ProfilingException::class);
        $this->expectExceptionMessage('Metric "phases.prep" must be numeric, array given');

        $formatter->format(['total' => 0.100, 'phases' => ['prep' => []]]);
    }

    public function testFormatTreatsNullPhaseDurationAsZero(): void
    {
        $formatter = new ConsoleFormatter();

        $output = $formatter->format(['total' => 0.100, 'phases' => ['prep' => null, 'exec' => 0.100]]);

        $this->assertStringContainsString('0.0%', $output);
        $this->assertStringContainsString('100.0%', $output);
    }

    public function testFormatHandlesZeroTotalWithPhases(): void
    {
        $output = (new ConsoleFormatter())->format(
            ['operation' => 'op', 'total' => 0.0, 'phases' => ['prep' => 0.0, 'exec' => 0.5]],
        );

        $this->assertStringContainsString('Total: 0.00ms', $output);
        $this->assertStringContainsString('prep:     0.00ms (  0.0%)', $output);
        $this->assertStringContainsString('exec:   500.00ms (  0.0%)', $output);
    }

    public function testFormatStripsControlCharactersFromNames(): void
    {
        $output = (new ConsoleFormatter())->format([
            'operation' => "op\e[31m\x07\nInjected: line",
            'total' => 0.1,
            'phases' => ["ph\x1b]0;title\x07ase" => 0.1],
            'counts' => ["ro\rws\x7F" => 3],
            'context' => ['warnings' => ["warn\e[2Jing"]],
        ]);

        $this->assertSame(0, preg_match('/[\x00-\x09\x0B-\x1F\x7F]/', $output));
        $this->assertStringContainsString('Operation: op[31mInjected: line', $output);
        $this->assertStringContainsString('ph]0;titlease:', $output);
        $this->assertStringContainsString('Counts: rows: 3', $output);
        $this->assertStringContainsString('warn[2Jing', $output);
    }

    public function testFormatStripsControlCharactersFromInvalidUtf8Names(): void
    {
        $output = (new ConsoleFormatter())->format(['operation' => "bad\xB1\e1"]);

        $this->assertSame("Operation: bad\xB11", $output);
    }

    public function testFormatKeepsUnicodeNames(): void
    {
        $output = (new ConsoleFormatter())->format(['operation' => 'Übersicht ✓']);

        $this->assertSame('Operation: Übersicht ✓', $output);
    }

    public function testFormatRejectsNonArrayPhases(): void
    {
        $this->expectException(ProfilingException::class);
        $this->expectExceptionMessage('Metric "phases" must be an array, string given');

        (new ConsoleFormatter())->format(['total' => 0.1, 'phases' => 'slow']);
    }
}
