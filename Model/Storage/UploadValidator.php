<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Storage;

use Magento\Framework\Exception\LocalizedException;

/** Validates the actual bytes independently of the browser-provided MIME type. */
class UploadValidator
{
    public const MAX_BYTES = 10485760;
    private const MAX_IMAGE_PIXELS = 8000000;
    private const TYPES = [
        'pdf' => 'application/pdf',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
    ];

    /** @return array{file_name: string, file_size: int, mime_type: string, sha256: string} */
    public function validate(string $bytes, string $name): array
    {
        $name = basename(str_replace('\\', '/', $name));
        if ($name === '' || strlen($name) > 255 || !mb_check_encoding($name, 'UTF-8')
            || preg_match('/\p{C}/u', $name) !== 0 || trim($name, " .") !== $name
        ) {
            throw new LocalizedException(__('Choose a file with a valid name.'));
        }
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = self::TYPES[$extension] ?? null;
        if ($mime === null || strlen($bytes) < 1 || strlen($bytes) > self::MAX_BYTES) {
            throw new LocalizedException(__('Choose a PDF, PNG or JPEG file up to 10 MB.'));
        }
        $detected = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($detected !== $mime || !$this->validStructure($bytes, $mime)) {
            throw new LocalizedException(__('The file contents do not match a supported, valid file type.'));
        }
        return [
            'file_name' => $name,
            'file_size' => strlen($bytes),
            'mime_type' => $mime,
            'sha256' => hash('sha256', $bytes),
        ];
    }

    private function validStructure(string $bytes, string $mime): bool
    {
        if ($mime === 'application/pdf') {
            return $this->validPdf($bytes);
        }
        $image = NativeOperation::run(static fn() => getimagesizefromstring($bytes));
        if (!$image || $image[0] < 1 || $image[1] < 1 || $image[0] * $image[1] > self::MAX_IMAGE_PIXELS
            || $image[2] !== ($mime === 'image/png' ? IMAGETYPE_PNG : IMAGETYPE_JPEG)
        ) {
            return false;
        }
        if ($mime === 'image/png' ? !$this->validPng($bytes)
            : (!str_starts_with($bytes, "\xFF\xD8") || !str_ends_with($bytes, "\xFF\xD9"))
        ) {
            return false;
        }
        return NativeOperation::run(static fn() => imagecreatefromstring($bytes)) !== false;
    }

    private function validPng(string $bytes): bool
    {
        if (!str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return false;
        }
        $length = strlen($bytes);
        $offset = 8;
        $hasData = false;
        while ($offset + 12 <= $length) {
            $size = unpack('N', substr($bytes, $offset, 4))[1];
            if ($size > $length - $offset - 12) {
                return false;
            }
            $type = substr($bytes, $offset + 4, 4);
            $chunk = substr($bytes, $offset + 4, $size + 4);
            $crc = substr($bytes, $offset + 8 + $size, 4);
            if (!hash_equals(hash('crc32b', $chunk, true), $crc)
                || ($offset === 8 && ($type !== 'IHDR' || $size !== 13))
                || in_array($type, ['acTL', 'fcTL', 'fdAT'], true)
            ) {
                return false;
            }
            $hasData = $hasData || $type === 'IDAT';
            $offset += $size + 12;
            if ($type === 'IEND') {
                return $size === 0 && $hasData && $offset === $length;
            }
        }
        return false;
    }

    private function validPdf(string $bytes): bool
    {
        if (!preg_match('/^%PDF-(?:1\.[0-7]|2\.0)[\r\n]/', $bytes)
            || !preg_match('/\bstartxref\s+([0-9]{1,10})\s+%%EOF\s*\z/', $bytes, $match)
        ) {
            return false;
        }
        $offset = (int)$match[1];
        if ($offset < 1 || $offset >= strlen($bytes) || substr($bytes, $offset, 4) !== 'xref') {
            return false;
        }
        // Decode PDF name escapes before screening for interactive or embedded content.
        $decoded = preg_replace_callback('/#([0-9a-f]{2})/i', static fn(array $m): string => chr(hexdec($m[1])), $bytes);
        return $decoded !== null && preg_match(
            '~/(?:A|AA|AcroForm|Action|Annots|Collection|EF|EmbeddedFiles?|Encrypt|Filespec|ImportData|'
            . 'JavaScript|JS|Launch|Movie|ObjStm|OpenAction|RichMedia|Sound|SubmitForm|XFA)\b~i',
            $decoded
        ) === 0;
    }
}
