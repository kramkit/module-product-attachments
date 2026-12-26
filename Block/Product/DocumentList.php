<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Block\Product;

use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\Template;

class DocumentList extends Template
{
    public function __construct(
        Template\Context $context,
        private readonly ResolverInterface $localeResolver,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getDocuments(): array
    {
        return $this->getData('documents') ?? [];
    }

    public function getDownloadUrl(int $attachmentId, int $revisionId): string
    {
        $parameters = [
            'product_id' => (int) $this->getData('product_id'),
            'attachment_id' => $attachmentId,
            'revision_id' => $revisionId,
            '_scope_to_url' => true,
            '_nosid' => true,
        ];
        $variantId = (int) $this->getData('variant_id');
        if ($variantId > 0) {
            $parameters['variant_id'] = $variantId;
        }

        return $this->getUrl('kkattachments/document/download', $parameters);
    }

    public function getProductUrl(): string
    {
        return $this->getUrl('catalog/product/view', [
            'id' => (int) $this->getData('product_id'),
            '_scope_to_url' => true,
            '_nosid' => true,
        ]);
    }

    public function getDocumentTypeLabel(string $type): Phrase
    {
        return match ($type) {
            'manual' => __('Manual'),
            'specification' => __('Specification'),
            'certificate' => __('Certificate'),
            'warranty' => __('Warranty'),
            default => __('Document'),
        };
    }

    public function getFileSizeLabel(int $bytes): Phrase
    {
        if ($bytes < 1024) {
            return __('%1 B', $bytes);
        }

        $formatter = new \NumberFormatter($this->localeResolver->getLocale(), \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 1);
        if ($bytes >= 1024 * 1024) {
            return __('%1 MiB', $formatter->format($bytes / (1024 * 1024)));
        }

        return __('%1 KiB', $formatter->format($bytes / 1024));
    }

    public function getValidUntilLabel(string $date): Phrase
    {
        $day = new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
        return __('Valid through %1', $this->formatDate($day, \IntlDateFormatter::MEDIUM, false, 'UTC'));
    }
}
