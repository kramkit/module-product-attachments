<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Import;

use Magento\Framework\Exception\LocalizedException;

class CsvReader
{
    public const MAX_RULES = 20;
    private const MAX_ROWS = 100;
    private const MAX_BYTES = 8 * 1024 * 1024;
    private const HEADER = ['external_id', 'attachment_id', 'lock_version', 'skus', 'excluded_skus', 'rules'];
    private const FIELD = '(?:[^",\r\n]*+|"(?:[^"]++|"")*+")';

    public function read(string $path): array
    {
        if (!is_file($path) || !is_readable($path) || filesize($path) > self::MAX_BYTES) {
            throw new LocalizedException(__('Choose a readable CSV file of at most 8 MiB.'));
        }
        $stream = fopen($path, 'rb');
        if (!$stream) {
            throw new LocalizedException(__('The CSV file could not be opened.'));
        }
        try {
            $header = fgets($stream, 262145);
            if ($header === false || $this->split(preg_replace('/^\xEF\xBB\xBF/', '', $header)) !== self::HEADER) {
                throw new LocalizedException(__('Use the columns external_id,attachment_id,lock_version,skus,excluded_skus,rules in that order.'));
            }
            return $this->entries($stream);
        } finally {
            fclose($stream);
        }
    }

    private function entries($stream): array
    {
        $rows = [];
        $errors = [];
        $seenIds = [];
        $seenKeys = [];
        for ($number = 2; ($line = fgets($stream, 262145)) !== false; ++$number) {
            if ($number > self::MAX_ROWS + 1 || strlen($line) >= 262144) {
                throw new LocalizedException(__('Use at most %1 rows with less than 256 KiB per row.', self::MAX_ROWS));
            }
            if (trim($line) === '') {
                continue;
            }
            try {
                $row = $this->parse($this->split($line));
                $id = $row['attachment_id'];
                $key = $row['external_id'];
                if (isset($seenIds[$id]) || isset($seenKeys[$key])) {
                    throw new LocalizedException(__('Each external ID and document ID can appear only once in a file.'));
                }
                $seenIds[$id] = $seenKeys[$key] = true;
                $rows[$number] = $row;
            } catch (LocalizedException $error) {
                $errors[$number] = $error->getMessage();
            }
        }
        if (!$rows && !$errors) {
            throw new LocalizedException(__('Add at least one assignment row.'));
        }
        return ['rows' => $rows, 'errors' => $errors];
    }

    private function split(string $line): array
    {
        $line = rtrim($line, "\r\n");
        $record = '~\A' . self::FIELD . '(?:,' . self::FIELD . '){5}\z~D';
        if (!preg_match($record, $line)) {
            return [];
        }
        return str_getcsv($line, ',', '"', '');
    }

    private function parse(array $fields): array
    {
        if (count($fields) !== count(self::HEADER)) {
            throw new LocalizedException(__('Expected six CSV fields with valid quoting on one line.'));
        }
        [$key, $id, $version, $skus, $excluded, $rules] = $fields;
        if (!preg_match('/\A[a-z0-9][a-z0-9._:-]{0,79}\z/', $key)) {
            throw new LocalizedException(__('Use 1 to 80 lowercase ASCII letters, digits or . _ : - for the external ID.'));
        }
        return [
            'external_id' => $key,
            'attachment_id' => $this->integer($id, 1),
            'lock_version' => $this->integer($version, 1),
            'skus' => $this->list($skus, 'skus'),
            'excluded_skus' => $this->list($excluded, 'excluded_skus'),
            'rules' => $this->rules($this->list($rules, 'rules')),
        ];
    }

    private function list(string $value, string $field): array
    {
        $items = json_decode($value, false, 4);
        if (!is_array($items)) {
            throw new LocalizedException(__('The %1 field must be a JSON list. Use [] for an empty list.', $field));
        }
        return $items;
    }

    private function rules(array $rules): array
    {
        if (count($rules) > self::MAX_RULES) {
            throw new LocalizedException(__('Use at most %1 rules per document.', self::MAX_RULES));
        }
        $normalized = [];
        foreach ($rules as $rule) {
            $data = $rule instanceof \stdClass ? get_object_vars($rule) : [];
            if (array_diff(array_keys($data), ['category_id', 'attribute_code', 'option_id'])) {
                throw new LocalizedException(__('Use category_id, attribute_code and option_id as rule fields.'));
            }
            $data += ['category_id' => 0, 'attribute_code' => ''];
            $category = $this->integer($data['category_id'], 0);
            $code = $data['attribute_code'];
            if (!is_string($code) || ($code !== '' && !preg_match('/\A[a-z][a-z0-9_]{0,254}\z/', $code))
                || ($category === 0 && $code === '')
                || (array_key_exists('option_id', $data) !== ($code !== ''))
            ) {
                throw new LocalizedException(__('Each rule needs a category ID, an attribute code with an option ID, or both.'));
            }
            $normalized[] = [
                'category_id' => $category,
                'attribute_code' => $code,
                'option_id' => $this->integer(($data + ['option_id' => 0])['option_id'], 0),
            ];
        }
        return $normalized;
    }

    private function integer(mixed $value, int $minimum): int
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/\A[0-9]{1,10}\z/', (string)$value)
            || (int)$value < $minimum || (int)$value > 4294967295
        ) {
            throw new LocalizedException(__('Use a whole number from %1 to 4294967295 for IDs and the document version.', $minimum));
        }
        return (int)$value;
    }
}
