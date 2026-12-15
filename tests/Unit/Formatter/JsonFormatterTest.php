<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Tests\Unit\Formatter;

use MethorZ\Profiler\Formatter\JsonFormatter;
use MethorZ\Profiler\Exception\ProfilingException;
use PHPUnit\Framework\TestCase;

use function fclose;
use function fopen;
use function json_decode;

use const INF;
use const NAN;

final class JsonFormatterTest extends TestCase
{
    public function testFormatReturnsValidJson(): void
    {
        $formatter = new JsonFormatter();
        $metrics = [
            'operation' => 'test_operation',
            'total' => 0.125,
        ];

        $output = $formatter->format($metrics);
        $decoded = json_decode($output, true);

        $this->assertIsArray($decoded);
        $this->assertEquals('test_operation', $decoded['operation']);
        $this->assertEquals(0.125, $decoded['total']);
    }

    public function testFormatWithPrettyPrint(): void
    {
        $formatter = new JsonFormatter(prettyPrint: true);
        $metrics = ['operation' => 'test', 'total' => 0.1];

        $output = $formatter->format($metrics);

        $this->assertStringContainsString("\n", $output);
        $this->assertStringContainsString('    ', $output);
    }

    public function testFormatWithoutPrettyPrint(): void
    {
        $formatter = new JsonFormatter(prettyPrint: false);
        $metrics = ['operation' => 'test', 'total' => 0.1];

        $output = $formatter->format($metrics);

        $this->assertStringNotContainsString("\n", $output);
    }

    public function testFormatPreservesStructure(): void
    {
        $formatter = new JsonFormatter();
        $metrics = [
            'operation' => 'test_operation',
            'total' => 0.125,
            'phases' => ['prep' => 0.010, 'exec' => 0.100],
            'memory' => ['current' => 1024000, 'peak' => 2048000],
            'counts' => ['rows' => 100],
        ];

        $output = $formatter->format($metrics);
        $decoded = json_decode($output, true);

        $this->assertEquals($metrics, $decoded);
    }

    public function testFormatHandlesUnicode(): void
    {
        $formatter = new JsonFormatter();
        $metrics = [
            'operation' => 'test_üöä',
            'total' => 0.1,
        ];

        $output = $formatter->format($metrics);

        $this->assertStringContainsString('test_üöä', $output);
    }

    public function testFormatReplacesNonFiniteFloatsWithNull(): void
    {
        $output = (new JsonFormatter(prettyPrint: false))->format(
            ['total' => NAN, 'phases' => ['a' => INF, 'b' => -INF, 'c' => 0.5]],
        );

        $this->assertSame('{"total":null,"phases":{"a":null,"b":null,"c":0.5}}', $output);
    }

    public function testFormatSubstitutesInvalidUtf8(): void
    {
        $output = (new JsonFormatter(prettyPrint: false))->format(['operation' => "bad\xB1\x31"]);

        $this->assertSame(['operation' => "bad\u{FFFD}1"], json_decode($output, true));
    }

    public function testFormatThrowsProfilingExceptionForUnencodableValue(): void
    {
        $resource = fopen('php://memory', 'rb');
        $this->assertIsResource($resource);

        try {
            $this->expectException(ProfilingException::class);
            $this->expectExceptionMessage('Failed to encode metrics as JSON');

            (new JsonFormatter())->format(['handle' => $resource]);
        } finally {
            fclose($resource);
        }
    }
}
