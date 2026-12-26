<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Import;

use KramKit\ProductAttachments\Model\Assignment\AssignmentEditor;
use KramKit\ProductAttachments\Model\Assignment\AssignmentPreview;
use KramKit\ProductAttachments\Model\Assignment\CatalogSkus;
use KramKit\ProductAttachments\Model\Assignment\RuleMatcher;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

class AssignmentSync
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CsvReader $reader,
        private readonly AssignmentEditor $editor,
        private readonly AssignmentPreview $preview,
        private readonly CatalogSkus $catalog,
        private readonly RuleMatcher $matcher
    ) {
    }

    public function sync(string $path, bool $apply): array
    {
        $csv = $this->reader->read($path);
        $db = $this->resource->getConnection();
        $db->beginTransaction();
        try {
            $errors = $csv['errors'];
            $rows = [];
            $changes = [];
            $versions = $this->editor->versions(array_column($csv['rows'], 'attachment_id'), $apply);
            foreach ($csv['rows'] as $number => $row) {
                $id = $row['attachment_id'];
                try {
                    if (!isset($versions[$id])) {
                        throw new LocalizedException(__('Document ID %1 does not exist.', $id));
                    }
                    $before = $this->editor->state($id, $apply);
                    $after = $this->resolve($row, $before);
                    $changed = $before !== $after;
                    if ($changed) {
                        $this->editor->verifyVersion((int)$versions[$id], $row['lock_version']);
                        $changes[$id] = [$before, $after];
                    }
                    $rows[$number] = [
                        'attachment_id' => $id,
                        'external_id' => $row['external_id'],
                        'lock_version' => (int)$versions[$id],
                        'change_required' => $changed,
                    ];
                    if (!$apply) {
                        $rows[$number]['assignment_preview'] = $this->preview->describe($after);
                    }
                } catch (LocalizedException $error) {
                    $errors[$number] = $error->getMessage();
                }
            }
            $runId = null;
            if ($apply && !$errors && $changes) {
                $runId = $this->editor->runId();
                foreach ($changes as $id => [$before, $after]) {
                    $this->editor->change($id, (int)$versions[$id], $before, $after, $runId, 'assignment_sync');
                }
            }
            $db->commit();
            ksort($errors);
            return [
                'rows' => $rows,
                'errors' => $errors,
                'run_id' => $runId,
                'changed' => $runId === null ? 0 : count($changes),
            ];
        } catch (\Throwable $error) {
            if ($db->getTransactionLevel() > 0) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    public function rollback(string $sourceRunId, bool $apply): array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $sourceRunId)) {
            throw new LocalizedException(__('Use the 32-character run ID from the result of the original change.'));
        }
        $db = $this->resource->getConnection();
        $db->beginTransaction();
        try {
            $changes = $this->editor->priorChanges($sourceRunId);
            if (!$changes) {
                throw new LocalizedException(__('This assignment change could not be found.'));
            }
            $versions = $this->editor->versions(array_column($changes, 'attachment_id'), $apply);
            $ready = [];
            foreach ($changes as $change) {
                $id = (int)$change['attachment_id'];
                $version = (int)$change['lock_version'];
                $before = json_decode($change['before_state'], true, 8, JSON_THROW_ON_ERROR);
                $after = json_decode($change['after_state'], true, 8, JSON_THROW_ON_ERROR);
                if ((int)($versions[$id] ?? 0) !== $version || $this->editor->state($id, $apply) !== $after) {
                    throw new LocalizedException(__('Document %1 changed since this run. No assignments were rolled back.', $id));
                }
                $this->editor->verifyVersion($version, $version);
                $this->verifyRestoreProducts($before);
                $this->verifyKey($before['external_id'], $id);
                $ready[$id] = [$version, $after, $before];
            }
            $runId = null;
            if ($apply) {
                $runId = $this->editor->runId();
                foreach ($ready as $id => [$version, $after, $before]) {
                    $this->editor->change($id, $version, $after, $before, $runId, 'assignment_rollback');
                }
            }
            $db->commit();
            return [
                'source_run_id' => $sourceRunId,
                'run_id' => $runId,
                'attachments' => array_keys($ready),
                'changed' => $apply ? count($ready) : 0,
            ];
        } catch (\Throwable $error) {
            if ($db->getTransactionLevel() > 0) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    private function resolve(array $row, array $before): array
    {
        $key = $row['external_id'];
        if ($before['external_id'] !== '' && $before['external_id'] !== $key) {
            throw new LocalizedException(__('This document is already bound to another external ID.'));
        }
        $this->verifyKey($key, $row['attachment_id']);
        $rules = [];
        foreach ($row['rules'] as $rule) {
            $condition = $this->matcher->resolve($rule['category_id'], $rule['attribute_code'], $rule['option_id']);
            $rules[implode(':', $condition)] = $condition;
        }
        usort($rules, static fn(array $left, array $right): int => array_values($left) <=> array_values($right));
        $state = [
            'external_id' => $key,
            'skus' => $this->catalog->resolve($row['skus']),
            'excluded_skus' => $this->catalog->resolve($row['excluded_skus']),
            'rules' => $rules,
        ];
        $this->editor->verifyState($state);
        return $state;
    }

    private function verifyKey(string $key, int $id): void
    {
        $owner = $key === '' ? 0 : $this->editor->keyOwner($key);
        if ($owner !== 0 && $owner !== $id) {
            throw new LocalizedException(__('The external ID is already assigned to another document.'));
        }
    }

    private function verifyRestoreProducts(array $before): void
    {
        $ids = array_unique(array_merge($before['skus'], $before['excluded_skus']));
        if (!$ids) {
            return;
        }
        $db = $this->resource->getConnection();
        $found = $db->fetchCol($db->select()->from(
            $this->resource->getTableName('catalog_product_entity'),
            ['entity_id']
        )->where('entity_id IN (?)', $ids));
        if (array_diff($ids, $found)) {
            throw new LocalizedException(__('A product in the previous assignment has been deleted. No assignments were rolled back.'));
        }
    }
}
