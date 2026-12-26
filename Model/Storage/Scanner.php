<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Storage;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Exception\LocalizedException;

/** Scan the exact immutable bytes with a deployment-controlled local clamd daemon. */
class Scanner
{
    private const SOCKET_PATH = 'kramkit_attachments/clamd_socket';

    public function __construct(private readonly DeploymentConfig $deployment)
    {
    }

    public function required(): bool
    {
        return $this->deployment->get(self::SOCKET_PATH) !== null;
    }

    public function scan(string $bytes): string
    {
        $path = $this->deployment->get(self::SOCKET_PATH);
        if ($path === null) {
            return 'unscanned';
        }
        if (!is_string($path) || !str_starts_with($path, '/') || str_contains($path, "\0")) {
            throw new LocalizedException(__('Check the local document scanner configuration.'));
        }
        $stream = NativeOperation::run(static fn() => stream_socket_client('unix://' . $path, $errno, $error, 3));
        if (!$stream) {
            throw new LocalizedException(__('The document scanner is unavailable. Try again after service recovery.'));
        }
        try {
            stream_set_timeout($stream, 12);
            $this->write($stream, "zINSTREAM\0");
            for ($offset = 0; $offset < strlen($bytes); $offset += 65536) {
                $chunk = substr($bytes, $offset, 65536);
                $this->write($stream, pack('N', strlen($chunk)) . $chunk);
            }
            $this->write($stream, pack('N', 0));
            $reply = '';
            while (strlen($reply) < 4096) {
                $part = NativeOperation::run(static fn() => fread($stream, 4096 - strlen($reply)));
                if ($part === false || $part === '') {
                    break;
                }
                $reply .= $part;
                if (str_ends_with($reply, "\0")) {
                    return $this->verdict(substr($reply, 0, -1));
                }
            }
            throw new LocalizedException(__('The scanner response was incomplete. Try again after service recovery.'));
        } finally {
            fclose($stream);
        }
    }

    public function verdict(string $reply): string
    {
        if ($reply === 'stream: OK') {
            return 'clean';
        }
        if (preg_match('/^stream: ([^\x00-\x1F\x7F]+) FOUND$/D', $reply, $match) === 1) {
            if (str_starts_with($match[1], 'Heuristics.Limits.Exceeded')) {
                throw new LocalizedException(
                    __('The scanner reached a configured scan limit. Check its settings and try again.')
                );
            }
            return 'quarantined';
        }
        throw new LocalizedException(__('The scanner did not return a valid verdict. Check the service and try again.'));
    }

    private function write($stream, string $bytes): void
    {
        while ($bytes !== '') {
            $sent = NativeOperation::run(static fn() => fwrite($stream, $bytes));
            if (!$sent) {
                throw new LocalizedException(__('The scanner did not accept the entire document.'));
            }
            $bytes = substr($bytes, $sent);
        }
    }
}
