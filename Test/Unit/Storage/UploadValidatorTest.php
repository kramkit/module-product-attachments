<?php

declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Storage;

use KramKit\ProductAttachments\Model\Storage\UploadValidator;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

class UploadValidatorTest extends TestCase
{
    public function testAcceptsSupportedFormatsAndPreservesUnicodeBasename(): void
    {
        $validator = new UploadValidator();
        foreach (['pdf' => $this->pdf(), 'PNG' => $this->image('png'), 'jpeg' => $this->image('jpeg'), 'jpg' => $this->image('jpeg')] as $extension => $bytes) {
            $name = 'Café 東京.' . $extension;
            $metadata = $validator->validate($bytes, 'C:\\fakepath\\' . $name);
            self::assertSame($name, $metadata['file_name']);
            self::assertSame(strlen($bytes), $metadata['file_size']);
            self::assertSame(hash('sha256', $bytes), $metadata['sha256']);
            self::assertSame(match (strtolower($extension)) {
                'pdf' => 'application/pdf',
                'png' => 'image/png',
                default => 'image/jpeg',
            }, $metadata['mime_type']);
        }
    }

    public function testRejectsSpoofedMalformedAndActiveContent(): void
    {
        $png = $this->image('png');
        $jpeg = $this->image('jpeg');
        $pdf = $this->pdf();
        $invalid = [
            ['', 'empty.pdf'],
            ['<svg xmlns="http://www.w3.org/2000/svg"/>', 'image.png'],
            ['<html>hello</html>', 'page.pdf'],
            [$png, 'image.jpg'],
            [$jpeg, 'image.png'],
            [$png . 'trailer', 'image.png'],
            [substr($png, 0, -4), 'image.png'],
            [substr_replace($png, 'X', 30, 1), 'image.png'],
            [substr($jpeg, 0, -2), 'image.jpg'],
            [$pdf . '<script>alert(1)</script>', 'document.pdf'],
            [str_replace('Catalog', 'OpenAction', $pdf), 'document.pdf'],
            [str_replace('Catalog', 'Java#53cript', $pdf), 'document.pdf'],
            [$pdf, 'document.html'],
            [$pdf, "document\n.pdf"],
            [$pdf, "bad\xFF.pdf"],
            [str_repeat('x', UploadValidator::MAX_BYTES + 1), 'large.pdf'],
        ];
        foreach ($invalid as [$bytes, $name]) {
            try {
                (new UploadValidator())->validate($bytes, $name);
                self::fail('Invalid input was accepted: ' . bin2hex($name));
            } catch (LocalizedException $error) {
                self::assertNotEmpty($error->getMessage());
            }
        }
    }

    private function image(string $format): string
    {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        try {
            $format === 'png' ? imagepng($image) : imagejpeg($image);
            return (string)ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private function pdf(): string
    {
        $pdf = "%PDF-1.4\n";
        $offset = strlen($pdf);
        $pdf .= "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $pages = strlen($pdf);
        $pdf .= "2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\n";
        $xref = strlen($pdf);
        return $pdf . "xref\n0 3\n0000000000 65535 f \n"
            . sprintf("%010d 00000 n \n%010d 00000 n \n", $offset, $pages)
            . "trailer\n<< /Size 3 /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }
}
