<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Formatter;

use JsonException;
use MethorZ\Profiler\Exception\ProfilingException;

use function is_array;
use function is_float;
use function is_finite;
use function json_encode;

use const JSON_INVALID_UTF8_SUBSTITUTE;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Format metrics as JSON for export and analysis.
 *
 * JSON cannot represent every PHP value, so the output is defined as follows:
 * - NAN and infinite floats are written as null.
 * - Invalid UTF-8 in strings is replaced by U+FFFD.
 * - Anything else that cannot be encoded (resources, excessive nesting) throws a
 *   ProfilingException.
 */
final class JsonFormatter implements FormatterInterface
{
    private bool $prettyPrint = true;

    public function __construct(bool $prettyPrint = true)
    {
        $this->prettyPrint = $prettyPrint;
    }

    /**
     * @throws ProfilingException When a value cannot be encoded as JSON
     */
    public function format(array $metrics): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

        if ($this->prettyPrint) {
            $flags |= JSON_PRETTY_PRINT;
        }

        try {
            return json_encode($this->replaceNonFiniteFloats($metrics), $flags);
        } catch (JsonException $e) {
            throw ProfilingException::encodingFailed($e->getMessage(), $e);
        }
    }

    private function replaceNonFiniteFloats(mixed $value): mixed
    {
        if (is_float($value)) {
            return is_finite($value) ? $value : null;
        }

        if (!is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->replaceNonFiniteFloats($item);
        }

        return $value;
    }
}
