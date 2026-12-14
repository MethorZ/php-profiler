<?php

declare(strict_types=1);

namespace MethorZ\Profiler\Tests\Unit\Storage;

use MethorZ\Profiler\Storage\FileStorage;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FileStorageTest extends TestCase
{
    private string $root;
    private string $path;
    private int $umask;

    protected function setUp(): void
    {
        $this->umask = umask(0022);
        $this->root = sys_get_temp_dir() . '/profiler-' . bin2hex(random_bytes(8));
        $this->path = $this->root . '/metrics';
        mkdir($this->root, 0700);
    }

    protected function tearDown(): void
    {
        umask($this->umask);
        $this->remove($this->root);
    }

    public function testStoreAndRetrieve(): void
    {
        (new FileStorage($this->path))->store('key', ['total' => 0.5]);

        $this->assertSame(['total' => 0.5], (new FileStorage($this->path))->retrieve('key'));
    }

    public function testCreatesDirectoriesForOwnerOnly(): void
    {
        new FileStorage($this->path . '/nested');

        $this->assertSame(0700, $this->mode($this->path));
        $this->assertSame(0700, $this->mode($this->path . '/nested'));
    }

    public function testCreatesFilesForOwnerOnly(): void
    {
        (new FileStorage($this->path))->store('key', ['total' => 0.5]);

        $this->assertSame(0600, $this->mode($this->path . '/key.json'));
    }

    public function testStoreReplacesExistingFileWithoutLeftovers(): void
    {
        $storage = new FileStorage($this->path);
        file_put_contents($this->path . '/key.json', '{}');
        chmod($this->path . '/key.json', 0644);
        link($this->path . '/key.json', $this->root . '/old-inode');

        $storage->store('key', ['total' => 0.5]);

        $this->assertSame(0600, $this->mode($this->path . '/key.json'));
        $this->assertSame('{}', file_get_contents($this->root . '/old-inode'), 'File was rewritten in place');
        $this->assertSame(['.', '..', 'key.json'], scandir($this->path));
    }

    public function testStoreRefusesSymlinkedTarget(): void
    {
        $storage = new FileStorage($this->path);
        $outside = $this->linkOutsideFile('key');

        try {
            $storage->store('key', ['total' => 0.5]);
            $this->fail('Expected the symlinked target to be refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('symlink', $e->getMessage());
        }

        $this->assertSame('{"secret":1}', file_get_contents($outside));
    }

    public function testRetrieveRefusesSymlinkedTarget(): void
    {
        $storage = new FileStorage($this->path);
        $this->linkOutsideFile('key');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('symlink');

        $storage->retrieve('key');
    }

    public function testHasIgnoresSymlinkedTarget(): void
    {
        $storage = new FileStorage($this->path);
        $this->linkOutsideFile('key');

        $this->assertFalse($storage->has('key'));
    }

    public function testDeleteRemovesDanglingSymlink(): void
    {
        $storage = new FileStorage($this->path);
        symlink($this->root . '/missing', $this->path . '/key.json');

        $storage->delete('key');

        $this->assertFalse(is_link($this->path . '/key.json'));
    }

    public function testFailedWriteThrowsAndRemovesTemporaryFile(): void
    {
        $storage = new FileStorage($this->path);
        mkdir($this->path . '/key.json');

        try {
            $storage->store('key', ['total' => 0.5]);
            $this->fail('Expected the write to fail');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Failed to write', $e->getMessage());
        }

        $this->assertSame(['.', '..', 'key.json'], scandir($this->path));
    }

    private function linkOutsideFile(string $key): string
    {
        $outside = $this->root . '/outside';
        file_put_contents($outside, '{"secret":1}');
        symlink($outside, $this->path . '/' . $key . '.json');

        return $outside;
    }

    private function mode(string $path): int
    {
        clearstatcache();

        return (int) fileperms($path) & 0777;
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }

        foreach (array_diff((array) scandir($path), ['.', '..']) as $entry) {
            $this->remove($path . '/' . $entry);
        }

        rmdir($path);
    }
}
