<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Storage;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Throwable;

/** Private, non-web storage for immutable attachment revisions. */
class PrivateStorage
{
    private const DIRECTORY = 'kramkit_product_attachments';

    public function __construct(
        private readonly DirectoryList $directories,
        private readonly UploadValidator $validator
    ) {
    }

    /** @return array{storage_key: string, file_name: string, file_size: int, mime_type: string, sha256: string} */
    public function store(array $upload): array
    {
        $source = $upload['tmp_name'] ?? null;
        $size = $upload['size'] ?? null;
        $name = $upload['name'] ?? null;
        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($source) || !is_uploaded_file($source)
            || !is_int($size) || $size < 1 || $size > UploadValidator::MAX_BYTES || !is_string($name)
        ) {
            throw new LocalizedException(__('Choose a file up to 10 MB and check the server upload limit.'));
        }
        $bytes = NativeOperation::run(static fn() => file_get_contents($source, false, null, 0, UploadValidator::MAX_BYTES + 1));
        if ($bytes === false || strlen($bytes) !== $size) {
            throw new LocalizedException(__('The upload could not be read. Choose the file again.'));
        }
        $metadata = $this->validator->validate($bytes, $name);
        $directory = $this->directory(true);
        $key = bin2hex(random_bytes(32));
        $path = $directory . DIRECTORY_SEPARATOR . $key;
        $stream = NativeOperation::run(static fn() => fopen($path, 'x+b'));
        if ($stream === false) {
            throw new LocalizedException(__('The attachment could not be stored.'));
        }
        try {
            if (!NativeOperation::run(static fn() => chmod($path, 0600))) {
                throw new LocalizedException(__('The attachment could not be stored.'));
            }
            $written = 0;
            while ($written < $size) {
                $count = NativeOperation::run(static fn() => fwrite($stream, substr($bytes, $written, min(65536, $size - $written))));
                if ($count === false || $count === 0) {
                    throw new LocalizedException(__('The attachment could not be stored.'));
                }
                $written += $count;
            }
            if (!NativeOperation::run(static fn() => fflush($stream))) {
                throw new LocalizedException(__('The attachment could not be stored.'));
            }
            if (!NativeOperation::run(static fn() => fclose($stream))) {
                throw new LocalizedException(__('The attachment could not be stored.'));
            }
        } catch (Throwable $error) {
            if (is_resource($stream)) {
                NativeOperation::run(static fn() => fclose($stream));
            }
            if (!NativeOperation::run(static fn() => unlink($path))) {
                throw new LocalizedException(__('The incomplete attachment could not be removed.'));
            }
            throw $error;
        }
        return ['storage_key' => $key] + $metadata;
    }

    public function read(array $revision): string
    {
        $key = $revision['storage_key'] ?? null;
        $size = $revision['file_size'] ?? null;
        $hash = $revision['sha256'] ?? null;
        if (!is_string($key) || !$this->validKey($key)
            || !(is_int($size) || (is_string($size) && ctype_digit($size)))
            || (int)$size < 1 || (int)$size > UploadValidator::MAX_BYTES
            || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)
        ) {
            throw new LocalizedException(__('The attachment is unavailable or has changed.'));
        }
        $path = $this->directory(false) . DIRECTORY_SEPARATOR . $key;
        clearstatcache(true, $path);
        $stat = NativeOperation::run(static fn() => lstat($path));
        if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['size'] !== (int)$size) {
            throw new LocalizedException(__('The attachment is unavailable or has changed.'));
        }
        $stream = NativeOperation::run(static fn() => fopen($path, 'rb'));
        if ($stream === false) {
            throw new LocalizedException(__('The attachment is unavailable or has changed.'));
        }
        try {
            $opened = NativeOperation::run(static fn() => fstat($stream));
            if ($opened === false || $opened['dev'] !== $stat['dev'] || $opened['ino'] !== $stat['ino']
                || ($opened['mode'] & 0170000) !== 0100000
            ) {
                throw new LocalizedException(__('The attachment is unavailable or has changed.'));
            }
            $bytes = NativeOperation::run(static fn() => stream_get_contents($stream, UploadValidator::MAX_BYTES + 1));
        } finally {
            $closed = NativeOperation::run(static fn() => fclose($stream));
        }
        if (!$closed || $bytes === false || strlen($bytes) !== (int)$size || !hash_equals($hash, hash('sha256', $bytes))) {
            throw new LocalizedException(__('The attachment is unavailable or has changed.'));
        }
        return $bytes;
    }

    /** Remove only a newly stored file whose database transaction failed. */
    public function discard(string $storageKey): void
    {
        if (!$this->validKey($storageKey)) {
            throw new LocalizedException(__('The attachment is unavailable or has changed.'));
        }
        $path = $this->directory(false) . DIRECTORY_SEPARATOR . $storageKey;
        clearstatcache(true, $path);
        $stat = NativeOperation::run(static fn() => lstat($path));
        if ($stat === false) {
            return;
        }
        if (($stat['mode'] & 0170000) !== 0100000 || !NativeOperation::run(static fn() => unlink($path))) {
            throw new LocalizedException(__('The attachment could not be removed.'));
        }
    }

    private function validKey(string $key): bool
    {
        return preg_match('/^[a-f0-9]{64}$/D', $key) === 1;
    }

    private function directory(bool $create): string
    {
        $root = realpath($this->directories->getPath(DirectoryList::VAR_DIR));
        if ($root === false || !is_dir($root)) {
            throw new LocalizedException(__('Private attachment storage is unavailable.'));
        }
        $path = $root . DIRECTORY_SEPARATOR . self::DIRECTORY;
        clearstatcache(true, $path);
        if ($create && !is_dir($path)) {
            NativeOperation::run(static fn() => mkdir($path, 0700));
        }
        $stat = NativeOperation::run(static fn() => lstat($path));
        if ($stat === false || ($stat['mode'] & 0170000) !== 0040000 || ($stat['mode'] & 0077) !== 0
            || realpath($path) !== $path
        ) {
            throw new LocalizedException(__('Private attachment storage is unavailable.'));
        }
        return $path;
    }
}
