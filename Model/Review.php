<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model;

use KramKit\ProductAttachments\Model\Storage\PrivateStorage;
use KramKit\ProductAttachments\Model\Storage\Scanner;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

class Review
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly DocumentQuery $query,
        private readonly PrivateStorage $storage,
        private readonly Scanner $scanner,
        private readonly ChangeLog $changes
    ) {
    }

    /** Return only reviewable revisions without recording a shopper download. */
    public function inspect(int $id, int $revision, int $version): array
    {
        $db = $this->resource->getConnection();
        $file = $db->fetchRow($this->query->historical($id, $revision));
        if (!$file || (int)$file['lock_version'] !== $version
            || !in_array($file['review_state'], ['pending', 'approved'], true)
            || !in_array($file['scan_state'], $this->scanner->required() ? ['clean'] : ['clean', 'unscanned'], true)
        ) {
            throw new LocalizedException(__('Reload the revision and check its review and scan status.'));
        }
        return [
            'content' => $this->storage->read($file),
            'file_name' => $file['file_name'],
            'mime_type' => $file['mime_type'],
        ];
    }

    public function decide(int $id, int $revision, int $version, int $actor, string $decision): string
    {
        $db = $this->resource->getConnection();
        $file = $db->fetchRow($this->query->historical($id, $revision));
        if (!$file || $actor < 1 || !in_array($decision, ['approve', 'withdraw', 'rescan'], true)) {
            throw new NoSuchEntityException(__('The document or action is unavailable.'));
        }
        if ((int)$file['lock_version'] !== $version) {
            throw new LocalizedException(__('This document changed. Reload it and review the latest data.'));
        }
        if (in_array($file['review_state'], ['quarantined', 'withdrawn'], true)) {
            throw new LocalizedException(__('Upload a new revision to replace a withdrawn or quarantined file.'));
        }
        if ($decision === 'approve' && $file['review_state'] !== 'pending') {
            throw new LocalizedException(__('Only pending revisions can be approved.'));
        }
        if ($decision === 'rescan' && !$this->scanner->required()) {
            throw new LocalizedException(__('Configure the local scanner before rescanning.'));
        }
        $scan = $decision === 'withdraw' ? $file['scan_state'] : $this->scanner->scan($this->storage->read($file));
        $state = match ($decision) {
            'withdraw' => 'withdrawn',
            'approve' => 'approved',
            default => $file['review_state'],
        };
        if ($scan === 'quarantined') {
            // A metadata edit made while scanning cannot invalidate a detection on immutable bytes.
            $this->quarantine($file, $actor, $decision);
            return 'quarantined';
        }
        $table = $this->resource->getTableName('kramkit_attachment_revision');
        $main = $this->resource->getTableName('kramkit_attachment');
        $db->beginTransaction();
        try {
            $locked = $db->fetchOne($db->select()->from($main, ['lock_version'])->where('attachment_id = ?', $id)->forUpdate());
            if (!$locked || (int)$locked !== $version) {
                throw new LocalizedException(__('This document changed. Reload it and review the latest data.'));
            }
            $values = ['review_state' => $state, 'scan_state' => $scan];
            if ($state === 'approved' && $decision === 'approve') {
                $db->update($table, ['is_current' => 0], [
                    'attachment_id = ?' => $id, 'file_store_id = ?' => (int)$file['file_store_id'], 'is_current = ?' => 1
                ]);
                $values['is_current'] = 1;
            }
            $db->update($table, $values, ['revision_id = ?' => $revision, 'review_state != ?' => 'quarantined']);
            if ($db->fetchOne($db->select()->from($table, ['review_state'])->where('revision_id = ?', $revision)
                ->forUpdate()) !== $state) {
                throw new LocalizedException(__('The revision has been quarantined.'));
            }
            $db->update($main, ['lock_version' => $version + 1, 'updated_at' => gmdate('Y-m-d H:i:s')], ['attachment_id = ?' => $id]);
            $this->changes->record($id, $decision, $version + 1, $actor, [
                'revision' => (int)$file['revision_number'], 'state' => $state, 'scan' => $scan,
            ]);
            $db->commit();
            return $state;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    private function quarantine(array $file, int $actor, string $decision): void
    {
        $db = $this->resource->getConnection();
        $main = $this->resource->getTableName('kramkit_attachment');
        $revisions = $this->resource->getTableName('kramkit_attachment_revision');
        $matching = $db->select()->from($revisions, ['attachment_id'])->where('sha256 = ?', $file['sha256']);
        $db->beginTransaction();
        try {
            // Take the document locks in the same order as bulk assignment changes.
            $versions = $db->fetchPairs($db->select()->from($main, ['attachment_id', 'lock_version'])
                ->where('attachment_id IN (' . $matching . ')')->order('attachment_id ASC')->forUpdate());
            $db->update($revisions, ['review_state' => 'quarantined', 'scan_state' => 'quarantined'], [
                'sha256 = ?' => $file['sha256'],
            ]);
            $time = gmdate('Y-m-d H:i:s');
            foreach ($versions as $id => $version) {
                $next = (int)$version + 1;
                $db->update($main, ['lock_version' => $next, 'updated_at' => $time], ['attachment_id = ?' => $id]);
                $this->changes->record((int)$id, (int)$id === (int)$file['attachment_id'] ? $decision : 'quarantine', $next, $actor, [
                    'source_revision_id' => (int)$file['revision_id'],
                    'state' => 'quarantined',
                    'scan' => 'quarantined',
                ]);
            }
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
