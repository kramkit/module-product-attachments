<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Controller\Document;

use KramKit\ProductAttachments\Model\Storage\UploadValidator;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;

class PrivateResponse
{
    public function __construct(
        private readonly RawFactory $rawFactory,
        private readonly Http $response,
        private readonly Request $request
    ) {
    }

    public function getId(string $parameter, bool $optional = false): int
    {
        $value = $this->request->getParam($parameter);
        if ($optional && $value === null) {
            return 0;
        }
        if ((!is_string($value) && !is_int($value)) || !preg_match('/\A[1-9][0-9]*\z/', (string) $value)) {
            throw new NoSuchEntityException();
        }

        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id === false) {
            throw new NoSuchEntityException();
        }

        return $id;
    }

    public function applyHeaders(ResultInterface $result): void
    {
        // Preserve the endpoint's cache policy when Magento checks its vary cookie before sending.
        $this->response->setMetadata('NotCacheable', true);
        $result->setHeader('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0', true);
        $result->setHeader('Pragma', 'no-cache', true);
        $result->setHeader('Expires', 'Thu, 01 Jan 1970 00:00:00 GMT', true);
        $result->setHeader('X-Content-Type-Options', 'nosniff', true);
    }

    public function raw(string $content, string $contentType): Raw
    {
        $result = $this->rawFactory->create();
        $this->applyHeaders($result);
        return $result->setHeader('Content-Type', $contentType, true)->setContents($content);
    }

    public function notFound(): Raw
    {
        // Magento strips successful HEAD bodies. An error result must omit its own body.
        $body = $this->request->isHead() ? '' : (string) __('Document not found.');
        return $this->raw($body, 'text/plain; charset=UTF-8')->setHttpResponseCode(404);
    }

    public function download(array $download): Raw
    {
        $length = strlen($download['content']);
        if ($length === 0 || $length > UploadValidator::MAX_BYTES) {
            return $this->notFound();
        }

        $mimeType = preg_match('~\A[a-zA-Z0-9.+-]+/[a-zA-Z0-9.+-]+\z~', $download['mime_type'])
            ? $download['mime_type']
            : 'application/octet-stream';
        // Magento uses the rendered length for HEAD and removes the body before sending it.
        $result = $this->raw($download['content'], $mimeType);
        if (!$this->request->isHead()) {
            $result->setHeader('Content-Length', (string) $length, true);
        }

        return $result->setHeader('Content-Disposition', $this->contentDisposition($download['file_name']), true);
    }

    private function contentDisposition(string $name): string
    {
        $name = str_replace(['/', '\\'], '_', $name);
        $name = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $name), ' .');
        $name = $name !== '' && mb_check_encoding($name, 'UTF-8') ? $name : 'document';
        $fallback = trim(preg_replace('/[^A-Za-z0-9._ -]+/u', '_', $name), ' .');

        return sprintf('attachment; filename="%s"; filename*=UTF-8\'\'%s', $fallback, rawurlencode($name));
    }
}
