<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Order;

use KramKit\ProductAttachments\Model\PurchaseDocuments;
use KramKit\ProductAttachments\Model\Storage\PrivateStorage;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\Config\Share;
use Magento\Customer\Model\Group;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class OrderDocuments
{
    public function __construct(
        private readonly Entitlements $entitlements,
        private readonly PurchaseDocuments $documents,
        private readonly PrivateStorage $storage,
        private readonly CustomerRepositoryInterface $customers,
        private readonly Share $sharing,
        private readonly StoreManagerInterface $stores,
        private readonly GuestToken $guestToken,
        private readonly LoggerInterface $logger
    ) {
    }

    public function forAccount(int $orderId, int $storeId, int $customerId): array
    {
        return $this->listDocuments($this->authorized($orderId, $storeId, $customerId, null));
    }

    public function forGuest(int $orderId, int $storeId, string $token): array
    {
        return $this->listDocuments($this->authorized($orderId, $storeId, null, $token));
    }

    public function download(
        int $orderId,
        int $storeId,
        int $entitlementId,
        ?int $customerId,
        ?string $token,
        bool $count
    ): array {
        $row = $this->authorized($orderId, $storeId, $customerId, $token, $entitlementId)[0] ?? null;
        if ($row === null) {
            throw new NoSuchEntityException();
        }

        try {
            $content = $this->storage->read($row['file']);
        } catch (LocalizedException) {
            $this->logger->warning('Order document revision failed the storage check.', [
                'revision_id' => (int) $row['revision_id'],
            ]);
            throw new NoSuchEntityException();
        }

        if ($count) {
            $this->entitlements->countDownload((int) $row['revision_id']);
        }
        return ['content' => $content, 'file_name' => $row['file']['file_name'], 'mime_type' => $row['file']['mime_type']];
    }

    /** Resolve only eligible documents for the address in Magento's native email transport. */
    public function emailAccess(int $orderId, int $storeId, string $recipient): ?array
    {
        $rows = $this->entitlements->eligible($orderId, $storeId);
        $order = $rows[0] ?? null;
        if ($order === null || $recipient === '' || $order['customer_email'] !== $recipient) {
            return null;
        }

        $guest = $this->isGuest($order);
        $group = $guest ? Group::NOT_LOGGED_IN_ID : $this->accountGroup($order, (int) $order['customer_id'], $storeId);
        if ($group === null || !$this->permitted($rows, $storeId, $group)) {
            return null;
        }

        $token = $guest ? $this->guestToken->issue($orderId, $storeId, $recipient) : null;
        return $guest && $token === null ? null : ['guest' => $guest, 'token' => $token];
    }

    private function authorized(
        int $orderId,
        int $storeId,
        ?int $customerId,
        ?string $token,
        ?int $entitlementId = null
    ): array {
        if ($orderId <= 0 || $storeId <= 0 || ($customerId === null && $token === null)) {
            return [];
        }

        $rows = $this->entitlements->eligible($orderId, $storeId, $entitlementId);
        $order = $rows[0] ?? null;
        if ($order === null) {
            return [];
        }
        if ($token !== null) {
            if (!$this->isGuest($order)
                || !$this->guestToken->permits($token, $orderId, $storeId, (string) $order['customer_email'])
            ) {
                return [];
            }
            $group = Group::NOT_LOGGED_IN_ID;
        } else {
            $group = $this->accountGroup($order, (int) $customerId, $storeId);
        }

        return $group === null ? [] : $this->permitted($rows, $storeId, $group);
    }

    private function isGuest(array $order): bool
    {
        return (int) $order['customer_is_guest'] === 1 && $order['customer_id'] === null;
    }

    private function accountGroup(array $order, int $customerId, int $storeId): ?int
    {
        if ($customerId <= 0 || (int) $order['customer_id'] !== $customerId
            || $order['customer_is_guest'] === null || (int) $order['customer_is_guest'] !== 0
        ) {
            return null;
        }

        try {
            $customer = $this->customers->getById($customerId);
            if ($this->sharing->isWebsiteScope()) {
                $website = (int) $this->stores->getStore($storeId)->getWebsiteId();
                if ($website <= 0 || (int) $customer->getWebsiteId() !== $website) {
                    return null;
                }
            }
            $group = (int) $customer->getGroupId();
            return $group > Group::NOT_LOGGED_IN_ID ? $group : null;
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    private function permitted(array $rows, int $storeId, int $group): array
    {
        $files = [];
        $result = [];
        foreach ($rows as $row) {
            $attachment = (int) $row['attachment_id'];
            $revision = (int) $row['revision_id'];
            $key = $attachment . ':' . $revision;
            if (!array_key_exists($key, $files)) {
                $files[$key] = $this->documents->fileRow($attachment, $revision, $storeId, $group);
            }
            if ($files[$key] !== null) {
                $result[] = $row + ['file' => $files[$key]];
            }
        }
        return $result;
    }

    private function listDocuments(array $rows): array
    {
        $documents = [];
        foreach ($rows as $row) {
            $documents[$row['revision_id']] ??= [
                'entitlement_id' => (int) $row['entitlement_id'],
                'title' => $row['title'],
            ];
        }
        return array_values($documents);
    }
}
