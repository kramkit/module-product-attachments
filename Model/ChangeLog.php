<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model;

use Magento\Framework\App\ResourceConnection;

class ChangeLog
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function record(int $attachmentId, string $action, int $version, ?int $actorId = null, array $details = []): void
    {
        $this->resource->getConnection()->insert($this->resource->getTableName('kramkit_attachment_change'), [
            'attachment_id' => $attachmentId,
            'action' => $action,
            'actor_id' => $actorId,
            'lock_version' => $version,
            'details' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    public function recent(int $id): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from($this->resource->getTableName('kramkit_attachment_change'))
            ->where('attachment_id = ?', $id)->order('change_id DESC')->limit(100));
    }
}
