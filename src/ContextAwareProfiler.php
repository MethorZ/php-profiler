<?php

declare(strict_types=1);

namespace MethorZ\Profiler;

use function getenv;
use function strtolower;
use function trim;

use const PHP_SAPI;

/**
 * Context-aware profiler that automatically adjusts behavior based on environment.
 *
 * Provides smart defaults:
 * - Production web: disabled
 * - Production CLI: sampled (10%)
 * - Development: full profiling
 * - Testing: full profiling
 *
 * Fails closed: an environment name that is not recognised as development or
 * testing (for example "prod", "live" or "staging") gets the production policy.
 * Recognised names (case-insensitive): "development", "dev", "local" and
 * "testing", "test".
 */
final class ContextAwareProfiler
{
    private bool $forceEnabled = false;
    private ?float $forceSamplingRate = null;
    private ?PerformanceMonitor $monitor = null;
    private ?SamplingProfiler $samplingProfiler = null;

    /**
     * Create profiler with auto-detected context.
     */
    public static function create(): self
    {
        return new self();
    }

    /**
     * Force profiling to be enabled regardless of environment.
     */
    public function forceEnable(bool $enabled = true): self
    {
        $this->forceEnabled = $enabled;
        return $this;
    }

    /**
     * Force a specific sampling rate.
     */
    public function forceSamplingRate(float $rate): self
    {
        $this->forceSamplingRate = $rate;
        return $this;
    }

    /**
     * Set performance monitor for threshold checking.
     */
    public function setMonitor(PerformanceMonitor $monitor): self
    {
        $this->monitor = $monitor;
        return $this;
    }

    /**
     * Start profiling with context-aware configuration.
     */
    public function start(string $operation): OperationProfiler
    {
        $config = $this->getConfiguration();

        // The global enabled flag stays untouched: it belongs to the application
        if (!$config['enabled']) {
            return new NullProfiler($operation);
        }

        // Use sampling if configured
        if ($config['sampling_rate'] < 1.0) {
            if ($this->samplingProfiler === null) {
                $this->samplingProfiler = new SamplingProfiler($config['sampling_rate']);

                if ($this->monitor !== null) {
                    $this->samplingProfiler->setMonitor($this->monitor);
                }
            }

            return $this->samplingProfiler->start($operation);
        }

        // Full profiling
        return OperationProfiler::start($operation, $this->monitor);
    }

    /**
     * Get configuration based on current context.
     *
     * @return array{enabled: bool, sampling_rate: float, reason: string}
     */
    public function getConfiguration(): array
    {
        // Force overrides
        if ($this->forceEnabled) {
            return [
                'enabled' => true,
                'sampling_rate' => $this->forceSamplingRate ?? 1.0,
                'reason' => 'Forced enabled',
            ];
        }

        $env = $this->detectEnvironment();

        return match (true) {
            $env === 'development' => [
                'enabled' => true,
                'sampling_rate' => 1.0,
                'reason' => 'Development environment',
            ],
            $env === 'testing' => [
                'enabled' => true,
                'sampling_rate' => 1.0,
                'reason' => 'Testing environment',
            ],
            $this->isCLI() => [
                'enabled' => true,
                'sampling_rate' => $this->forceSamplingRate ?? 0.1, // 10% sampling
                'reason' => 'Production CLI with sampling',
            ],
            default => [
                'enabled' => false,
                'sampling_rate' => 0.0,
                'reason' => 'Production web (disabled)',
            ],
        };
    }

    /**
     * Detect the profiling policy of the current environment.
     *
     * Reads APP_ENV, ENVIRONMENT or ENV. Returns "development" or "testing" for the
     * recognised names and "production" for everything else, including an unset
     * variable and unknown names such as "prod", "live" or "staging".
     *
     * @return 'development'|'testing'|'production'
     */
    private function detectEnvironment(): string
    {
        $env = getenv('APP_ENV')
            ?: getenv('ENVIRONMENT')
            ?: getenv('ENV')
            ?: '';

        return match (strtolower(trim($env))) {
            'development', 'dev', 'local' => 'development',
            'testing', 'test' => 'testing',
            default => 'production',
        };
    }

    /**
     * Check if currently in production environment.
     *
     * Environment names that are not recognised count as production.
     */
    public function isProduction(): bool
    {
        return $this->detectEnvironment() === 'production';
    }

    /**
     * Check if currently in CLI mode.
     */
    public function isCLI(): bool
    {
        return PHP_SAPI === 'cli';
    }
}
