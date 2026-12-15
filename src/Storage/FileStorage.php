<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Storage;

use DirectoryIterator;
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
use function ord;
use function preg_replace_callback;
use function realpath;
use function rename;
use function sprintf;
use function str_ends_with;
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
 *
 * A key maps to the file name of the same text when it only contains letters, digits,
 * "_" and "-". Every other byte is written as "%" and two uppercase hex digits, so
 * different keys never share a file. Case-insensitive file systems still treat keys
 * that differ only in letter case as one.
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

        $decoded = json_decode($json, true);

        if (!is_array($decoded)) {
            throw new RuntimeException(sprintf('Invalid JSON in metrics file: %s', $filePath));
        }

        /** @var array<string, mixed> $metrics */
        $metrics = $decoded;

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
            $this->removeFile($filePath);
        }

        // Remove from cache
        unset($this->cache[$key]);
    }

    public function clear(): void
    {
        // Entries may be cached for files that survive a failed removal: read them from disk again
        $this->cache = [];

        foreach (new DirectoryIterator($this->storagePath) as $entry) {
            // Metric files only; never follow a symlink or descend into a directory
            if (!str_ends_with($entry->getFilename(), '.json') || (!$entry->isLink() && !$entry->isFile())) {
                continue;
            }

            $this->removeFile($entry->getPathname());
        }
    }

    private function getFilePath(string $key): string
    {
        // Injective: "%" is encoded too, so the encoded name decodes to exactly one key
        $safeKey = preg_replace_callback(
            '/[^a-zA-Z0-9_-]/',
            static fn(array $match): string => sprintf('%%%02X', ord($match[0])),
            $key,
        );

        return sprintf('%s/%s.json', $this->storagePath, $safeKey);
    }

    private function removeFile(string $filePath): void
    {
        if (!@unlink($filePath)) {
            throw new RuntimeException(sprintf('Failed to remove metrics file: %s', $filePath));
        }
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
