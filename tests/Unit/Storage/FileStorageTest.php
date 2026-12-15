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

    /**
     * @return list<string>
     */
    private function entries(string $path): array
    {
        return array_values(array_diff(scandir($path) ?: [], ['.', '..']));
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

    public function testKeysDifferingOnlyInSpecialCharactersDoNotCollide(): void
    {
        $storage = new FileStorage($this->path);
        $keys = ['a.b', 'a_b', 'a/b', 'a b', 'a%b', 'a%2Eb'];

        foreach ($keys as $index => $key) {
            $storage->store($key, ['index' => $index]);
        }

        $reader = new FileStorage($this->path);

        foreach ($keys as $index => $key) {
            $this->assertSame(['index' => $index], $reader->retrieve($key), $key);
        }

        $this->assertCount(count($keys), glob($this->path . '/*.json') ?: []);
    }

    public function testKeysWithPlainCharactersKeepTheirFileName(): void
    {
        (new FileStorage($this->path))->store('Test_op-1', ['total' => 0.5]);

        $this->assertFileExists($this->path . '/Test_op-1.json');
    }

    public function testTraversalKeysStayInsideStorageDirectory(): void
    {
        $storage = new FileStorage($this->path);

        $storage->store('../../escape', ['total' => 0.5]);

        $this->assertSame(['%2E%2E%2F%2E%2E%2Fescape.json'], $this->entries($this->path));
        $this->assertSame(['total' => 0.5], $storage->retrieve('../../escape'));
    }

    public function testClearRemovesAllMetricFilesIncludingSpecialNames(): void
    {
        $storage = new FileStorage($this->path);
        $storage->store('plain', ['total' => 1.0]);
        $storage->store('', ['total' => 2.0]);
        $storage->store('a.b', ['total' => 3.0]);
        symlink($this->root . '/missing', $this->path . '/dangling.json');
        file_put_contents($this->path . '/notes.txt', 'keep');

        $storage->clear();

        $this->assertSame(['notes.txt'], $this->entries($this->path));
        $this->assertFalse($storage->has('plain'));
        $this->assertNull($storage->retrieve('plain'));
    }

    public function testClearWorksWhenPathContainsGlobCharacters(): void
    {
        $path = $this->root . '/[metrics]*?';
        $storage = new FileStorage($path);
        $storage->store('key', ['total' => 0.5]);

        $storage->clear();

        $this->assertSame([], $this->entries($path));
    }

    public function testClearDoesNotFollowSymlinks(): void
    {
        $storage = new FileStorage($this->path);
        $outside = $this->linkOutsideFile('key');

        $storage->clear();

        $this->assertFalse(is_link($this->path . '/key.json'));
        $this->assertSame('{"secret":1}', file_get_contents($outside));
    }

    public function testDeleteThrowsWhenFileCannotBeRemoved(): void
    {
        $storage = new FileStorage($this->path);
        mkdir($this->path . '/key.json');
        file_put_contents($this->path . '/key.json/child', 'x');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to remove metrics file');

        $storage->delete('key');
    }
}
