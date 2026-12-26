<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model;

use Magento\Framework\Exception\LocalizedException;

class AttachmentInput
{
    private const TYPES = ['manual', 'specification', 'certificate', 'warranty', 'other'];

    public function __construct(private readonly Publication $publication)
    {
    }

    public function normalize(array $data): array
    {
        $id = $this->number($data['attachment_id'] ?? null, 4294967295);
        $lock = $this->number($data['lock_version'] ?? null, 4294967295);
        if (($id === 0) !== ($lock === 0)) {
            throw new LocalizedException(__('Reload the document before saving changes.'));
        }
        $title = $this->text($data['title'] ?? null, 200);
        if ($title === '') {
            throw new LocalizedException(__('Enter a document title.'));
        }
        $type = $data['document_type'] ?? null;
        if (!in_array($type, self::TYPES, true)) {
            throw new LocalizedException(__('Choose a valid document type.'));
        }
        $from = $this->date($data['valid_from'] ?? '');
        $until = $this->date($data['valid_until'] ?? '');
        if ($from !== null && $until !== null && $from > $until) {
            throw new LocalizedException(__('The end date cannot be earlier than the start date.'));
        }
        $lines = $this->text($data['skus'] ?? null, 35000);
        $skus = array_values(array_unique(array_filter(
            array_map('trim', preg_split('/\r\n?|\n/', $lines)),
            static fn(string $sku): bool => $sku !== ''
        )));
        if ((!$id && !$skus) || count($skus) > 500 || ($skus && max(array_map('mb_strlen', $skus)) > 64)) {
            throw new LocalizedException(__('Enter 1 to 500 product SKUs, one per line, with up to 64 characters each.'));
        }
        $mode = $data['access_mode'] ?? 'catalog';
        if (!in_array($mode, ['catalog', 'purchase'], true)) {
            throw new LocalizedException(__('Choose a valid document audience.'));
        }
        $fileStore = $this->number($data['file_store_id'] ?? 0, 65535);
        $localTitle = $this->text($data['local_title'] ?? '', 200);
        $localDescription = $this->text($data['local_description'] ?? '', 2000);
        if ($fileStore > 0 && $localTitle === '') {
            throw new LocalizedException(__('A localized file requires a translated title.'));
        }
        if (!$fileStore && ($localTitle !== '' || $localDescription !== '')) {
            throw new LocalizedException(__('Choose the store view for the translated text and file.'));
        }
        return [
            'file' => [
                'file_store_id' => $fileStore,
                'local_title' => $fileStore ? $localTitle : null,
                'local_description' => $fileStore ? $localDescription : null,
            ],
            'id' => $id,
            'lock' => $lock,
            'skus' => $skus,
            'stores' => $this->publication->ids($data['store_ids'] ?? null, 1),
            'groups' => $this->publication->ids($data['group_ids'] ?? null, 0),
            'fields' => [
                'access_mode' => $mode,
                'require_translation' => $this->number($data['require_translation'] ?? 0, 1),
                'title' => $title,
                'description' => $this->text($data['description'] ?? '', 2000),
                'document_type' => $type,
                'is_active' => $this->number($data['is_active'] ?? null, 1),
                'sort_order' => $this->number($data['sort_order'] ?? 0, 65535),
                'valid_from' => $from,
                'valid_until' => $until,
            ],
        ];
    }

    private function text(mixed $value, int $limit): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $limit
            || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value)
        ) {
            throw new LocalizedException(__('Use valid text with no more than %1 characters.', $limit));
        }
        return trim($value);
    }

    private function number(mixed $value, int $maximum): int
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^\d{1,10}$/D', (string)$value)
            || (int)$value > $maximum
        ) {
            throw new LocalizedException(__('Enter a whole number from 0 to %1.', $maximum));
        }
        return (int)$value;
    }

    private function date(mixed $value): ?string
    {
        if ($value === '' || $value === null) {
            return null;
        }
        if (!is_string($value) || !preg_match('/^([1-9]\d{3})-(\d{2})-(\d{2})$/D', $value, $parts)
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])
        ) {
            throw new LocalizedException(__('Use a valid calendar date in YYYY-MM-DD format.'));
        }
        return $value;
    }
}
