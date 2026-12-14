<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Storage;

use RuntimeException;

use function chmod;
use function dirname;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function is_link;
use function json_decode;
use function json_encode;
use function mkdir;
use function realpath;
use function rename;
use function sprintf;
use function strlen;
use function tempnam;
use function unlink;

use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * File-based storage for profiling metrics.
 *
 * Stores metrics as JSON files in a directory.
 * Useful for local development and debugging.
 *
 * Created directories are accessible to the owner only (0700), metric files are
 * readable by the owner only (0600) and symlinked metric files are refused.
 */
final class FileStorage implements StorageInterface
{
    private string $storagePath;

    /**
     * In-memory cache to avoid repeated file reads.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $cache = [];

    public function __construct(string $storagePath)
    {
        $this->storagePath = rtrim($storagePath, '/');
        $this->ensureDirectoryExists();
    }

    public function store(string $key, array $metrics): void
    {
        $filePath = $this->getFilePath($key);
        $this->refuseSymlink($filePath);
        $json = json_encode($metrics, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            throw new RuntimeException('Failed to encode metrics to JSON');
        }

        $this->writeAtomically($filePath, $json);

        // Update cache
        $this->cache[$key] = $metrics;
    }

    public function retrieve(string $key): ?array
    {
        // Check cache first
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $filePath = $this->getFilePath($key);
        $this->refuseSymlink($filePath);

        if (!file_exists($filePath)) {
            return null;
        }

        $json = file_get_contents($filePath);

        if ($json === false) {
            throw new RuntimeException(sprintf('Failed to read metrics from file: %s', $filePath));
        }

        $metrics = json_decode($json, true);

        if (!is_array($metrics)) {
            throw new RuntimeException(sprintf('Invalid JSON in metrics file: %s', $filePath));
        }

        // Cache for future reads
        $this->cache[$key] = $metrics;

        return $metrics;
    }

    public function retrieveMultiple(array $keys): array
    {
        $result = [];

        foreach ($keys as $key) {
            $metrics = $this->retrieve($key);
            if ($metrics !== null) {
                $result[$key] = $metrics;
            }
        }

        return $result;
    }

    public function has(string $key): bool
    {
        $filePath = $this->getFilePath($key);

        return !is_link($filePath) && file_exists($filePath);
    }

    public function delete(string $key): void
    {
        $filePath = $this->getFilePath($key);

        // unlink() removes a symlink itself, never its target
        if (is_link($filePath) || file_exists($filePath)) {
            unlink($filePath);
        }

        // Remove from cache
        unset($this->cache[$key]);
    }

    public function clear(): void
    {
        $files = glob($this->storagePath . '/*.json');

        if ($files === false) {
            return;
        }

        foreach ($files as $file) {
            unlink($file);
        }

        // Clear cache
        $this->cache = [];
    }

    private function getFilePath(string $key): string
    {
        // Sanitize key for filesystem
        $safeKey = preg_replace('/[^a-zA-Z0-9_-]/', '_', $key);
        return sprintf('%s/%s.json', $this->storagePath, $safeKey);
    }

    private function refuseSymlink(string $filePath): void
    {
        if (is_link($filePath)) {
            throw new RuntimeException(sprintf('Refusing to use symlinked metrics file: %s', $filePath));
        }
    }

    /**
     * Write to a temporary file in the storage directory, then rename it over the target.
     */
    private function writeAtomically(string $filePath, string $contents): void
    {
        $failure = sprintf('Failed to write metrics to file: %s', $filePath);

        // tempnam() falls back to the system temp directory (with a notice) if the
        // storage directory is not writable; that case is rejected below.
        $tempPath = @tempnam($this->storagePath, 'tmp-');

        if ($tempPath === false) {
            throw new RuntimeException($failure);
        }

        try {
            if (
                dirname($tempPath) !== realpath($this->storagePath)
                || !chmod($tempPath, 0600)
                || file_put_contents($tempPath, $contents) !== strlen($contents)
                || !@rename($tempPath, $filePath)
            ) {
                throw new RuntimeException($failure);
            }
        } finally {
            if (file_exists($tempPath)) {
                unlink($tempPath);
            }
        }
    }

    private function ensureDirectoryExists(): void
    {
        if (!is_dir($this->storagePath)) {
            // chmod() makes the mode independent of the umask
            if (!mkdir($this->storagePath, 0700, true) || !chmod($this->storagePath, 0700)) {
                throw new RuntimeException(sprintf('Failed to create storage directory: %s', $this->storagePath));
            }
        }
    }
}
