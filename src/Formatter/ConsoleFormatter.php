<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Formatter;

use MethorZ\Profiler\Concern\NormalizesMetricValues;
use MethorZ\Profiler\Exception\ProfilingException;
use Stringable;

use function get_debug_type;
use function implode;
use function is_scalar;
use function preg_replace;
use function sprintf;
use function str_repeat;

/**
 * Format metrics for console output with human-readable structure.
 *
 * Operation, phase and count names and warnings are printed without control
 * characters, so a name taken from user input cannot inject terminal escape
 * sequences or additional lines.
 */
final class ConsoleFormatter implements FormatterInterface
{
    use NormalizesMetricValues;

    private bool $showPercentages = true;
    private int $indentSize = 2;

    public function __construct(
        bool $showPercentages = true,
        int $indentSize = 2,
    ) {
        $this->showPercentages = $showPercentages;
        $this->indentSize = $indentSize;
    }

    /**
     * @throws ProfilingException When a metric value has an unexpected type
     */
    public function format(array $metrics): string
    {
        $lines = [];

        // Operation name
        if (isset($metrics['operation'])) {
            $lines[] = sprintf('Operation: %s', $this->text($metrics['operation']));
        }

        // Total duration
        if (isset($metrics['total'])) {
            $lines[] = sprintf('Total: %.2fms', $this->toNumber($metrics['total'], 'total') * 1000);
        }

        $phases = $this->toArray($metrics['phases'] ?? [], 'phases');

        // Phases
        if ($phases !== []) {
            $lines[] = 'Phases:';
            $total = $this->toNumber($metrics['total'] ?? 1.0, 'total');

            foreach ($phases as $phase => $rawDuration) {
                $duration = $this->toNumber($rawDuration ?? 0.0, sprintf('phases.%s', $phase));
                // A zero or negative total has no meaningful share
                $percentage = $total > 0 ? ($duration / $total) * 100 : 0.0;
                $durationMs = $duration * 1000;

                if ($this->showPercentages) {
                    $lines[] = sprintf(
                        '%s%s: %8.2fms (%5.1f%%)',
                        $this->indent(),
                        $this->text($phase),
                        $durationMs,
                        $percentage,
                    );
                } else {
                    $lines[] = sprintf(
                        '%s%s: %.2fms',
                        $this->indent(),
                        $this->text($phase),
                        $durationMs,
                    );
                }
            }
        }

        // Memory
        $memory = $this->toArray($metrics['memory'] ?? [], 'memory');
        $parts = [];

        if (isset($memory['current_mb'])) {
            $parts[] = sprintf('%.1fMB', $this->toNumber($memory['current_mb'], 'memory.current_mb'));
        }

        if (isset($memory['peak_mb'])) {
            $parts[] = sprintf('peak: %.1fMB', $this->toNumber($memory['peak_mb'], 'memory.peak_mb'));
        }

        if (isset($memory['delta_mb'])) {
            $delta = $this->toNumber($memory['delta_mb'], 'memory.delta_mb');
            $parts[] = sprintf('Δ%s%.1fMB', $delta >= 0 ? '+' : '', $delta);
        }

        if ($parts !== []) {
            $lines[] = sprintf('Memory: %s', implode(', ', $parts));
        }

        // Counts
        $counts = $this->toArray($metrics['counts'] ?? [], 'counts');

        if ($counts !== []) {
            $parts = [];

            foreach ($counts as $name => $value) {
                $parts[] = sprintf('%s: %d', $this->text($name), $this->toNumber($value, sprintf('counts.%s', $name)));
            }

            $lines[] = sprintf('Counts: %s', implode(', ', $parts));
        }

        // Warnings
        $warnings = $this->toArray($this->toArray($metrics['context'] ?? [], 'context')['warnings'] ?? [], 'context.warnings');

        if ($warnings !== []) {
            $lines[] = 'Warnings:';
            foreach ($warnings as $warning) {
                $lines[] = sprintf('%s⚠️  %s', $this->indent(), $this->text($warning));
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Convert a value to printable text without control characters.
     */
    private function text(mixed $value): string
    {
        $text = is_scalar($value) || $value instanceof Stringable ? (string) $value : get_debug_type($value);

        // \p{Cc} covers C0, DEL and C1 controls; the pattern needs valid UTF-8,
        // so for other input only the ASCII controls are removed.
        return preg_replace('/\p{Cc}/u', '', $text)
            ?? preg_replace('/[\x00-\x1F\x7F]/', '', $text)
            ?? '';
    }

    private function indent(): string
    {
        return str_repeat(' ', $this->indentSize);
    }
}
