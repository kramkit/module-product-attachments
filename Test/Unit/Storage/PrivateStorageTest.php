<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Storage;

use KramKit\ProductAttachments\Model\Storage\PrivateStorage;
use KramKit\ProductAttachments\Model\Storage\UploadValidator;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class PrivateStorageTest extends TestCase
{
    private string $root;
    private string $directory;
    private PrivateStorage $storage;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/attachment-test-' . bin2hex(random_bytes(12));
        self::assertTrue(mkdir($this->root, 0700));
        $this->directory = $this->root . '/kramkit_product_attachments';
        self::assertTrue(mkdir($this->directory, 0700));
        $paths = new DirectoryList($this->root, [DirectoryList::VAR_DIR => [DirectoryList::PATH => $this->root]]);
        $this->storage = new PrivateStorage($paths, new UploadValidator());
    }

    protected function tearDown(): void
    {
        foreach (array_diff(scandir($this->directory), ['.', '..']) as $name) {
            unlink($this->directory . '/' . $name);
        }
        rmdir($this->directory);
        rmdir($this->root);
    }

    public function testReadsAndDiscardsVerifiedRevision(): void
    {
        $key = bin2hex(random_bytes(32));
        $bytes = 'stored bytes';
        file_put_contents($this->directory . '/' . $key, $bytes);
        $revision = ['storage_key' => $key, 'file_size' => (string)strlen($bytes), 'sha256' => hash('sha256', $bytes)];
        self::assertSame($bytes, $this->storage->read($revision));
        $this->storage->discard($key);
        self::assertFileDoesNotExist($this->directory . '/' . $key);
        $this->storage->discard($key);
    }

    public function testRejectsLocalFilePretendingToBeHttpUpload(): void
    {
        $this->expectException(LocalizedException::class);
        $this->storage->store(['error' => UPLOAD_ERR_OK, 'tmp_name' => __FILE__, 'size' => filesize(__FILE__), 'name' => 'file.pdf']);
    }

    public function testRejectsTamperingAndTraversal(): void
    {
        $key = bin2hex(random_bytes(32));
        file_put_contents($this->directory . '/' . $key, 'abc');
        $revision = ['storage_key' => $key, 'file_size' => 3, 'sha256' => hash('sha256', 'abc')];
        foreach ([
            array_replace($revision, ['file_size' => 2]),
            array_replace($revision, ['file_size' => UploadValidator::MAX_BYTES + 1]),
            array_replace($revision, ['sha256' => hash('sha256', 'xyz')]),
            array_replace($revision, ['storage_key' => '../outside']),
        ] as $invalid) {
            try {
                $this->storage->read($invalid);
                self::fail('Invalid revision was accepted.');
            } catch (LocalizedException $error) {
                self::assertNotEmpty($error->getMessage());
            }
        }
    }

    public function testRejectsSymlinks(): void
    {
        $key = bin2hex(random_bytes(32));
        $outside = $this->root . '/outside';
        file_put_contents($outside, 'abc');
        symlink($outside, $this->directory . '/' . $key);
        try {
            $this->storage->read(['storage_key' => $key, 'file_size' => 3, 'sha256' => hash('sha256', 'abc')]);
            self::fail('A symbolic link was accepted.');
        } catch (LocalizedException $error) {
            self::assertNotEmpty($error->getMessage());
        } finally {
            unlink($outside);
        }
    }

    public function testRejectsInvalidDiscardKey(): void
    {
        $this->expectException(LocalizedException::class);
        $this->storage->discard('../outside');
    }

    public function testRechecksPermissionsAfterAnotherProcessChangesThem(): void
    {
        if (DIRECTORY_SEPARATOR !== '/' || !function_exists('proc_open')) {
            self::markTestSkipped('Changing permissions outside PHP stat cache requires proc_open.');
        }
        $key = bin2hex(random_bytes(32));
        $bytes = 'stored bytes';
        file_put_contents($this->directory . '/' . $key, $bytes);
        $revision = ['storage_key' => $key, 'file_size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
        self::assertSame($bytes, $this->storage->read($revision));
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Private attachment storage is unavailable.');
        $directory = realpath($this->directory);
        self::assertNotFalse($directory);
        $handle = fopen($directory, 'r');
        self::assertIsResource($handle);
        self::assertTrue(flock($handle, LOCK_EX));
        $process = new Process([
            PHP_BINARY,
            '-r',
            '$dir = fopen($argv[1], "r"); flock($dir, LOCK_SH); exit(chmod($argv[1], 0755) ? 0 : 1);',
            $directory,
        ]);
        try {
            $process->start();
            $cached = lstat($directory);
            flock($handle, LOCK_UN);
            // Reading the open handle observes the new mode without invalidating the path cache.
            $until = microtime(true) + 5;
            while ((fstat($handle)['mode'] & 0777) === 0700 && microtime(true) < $until) {
                usleep(1000);
            }
            self::assertSame(0700, $cached['mode'] & 0777);
            self::assertSame(0755, fstat($handle)['mode'] & 0777);
            $this->storage->read($revision);
        } finally {
            fclose($handle);
            self::assertSame(0, $process->wait());
        }
    }
}
