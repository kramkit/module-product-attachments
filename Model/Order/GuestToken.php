<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Order;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Stdlib\DateTime\DateTime;

class GuestToken
{
    private const TTL = 1800;

    public function __construct(
        private readonly DeploymentConfig $config,
        private readonly DateTime $clock
    ) {
    }

    public function issue(int $orderId, int $storeId, string $recipient): ?string
    {
        $expires = (int) $this->clock->gmtTimestamp() + self::TTL;
        $signature = $this->signature($orderId, $storeId, $recipient, $expires);
        return $signature === null ? null : $expires . '.' . $signature;
    }

    public function permits(string $token, int $orderId, int $storeId, string $recipient): bool
    {
        if (!preg_match('/\A([1-9][0-9]{8,10})\.([a-f0-9]{64})\z/', $token, $parts)) {
            return false;
        }
        $expires = (int) $parts[1];
        $now = (int) $this->clock->gmtTimestamp();
        if ($expires <= $now || $expires > $now + self::TTL) {
            return false;
        }
        $signature = $this->signature($orderId, $storeId, $recipient, $expires);
        return $signature !== null && hash_equals($signature, $parts[2]);
    }

    private function signature(int $orderId, int $storeId, string $recipient, int $expires): ?string
    {
        $keys = preg_split('/\s+/', trim((string) $this->config->get(Encryptor::PARAM_CRYPT_KEY)));
        $key = $keys[count($keys) - 1];
        if ($orderId <= 0 || $storeId <= 0 || $recipient === '' || strlen($key) < 32) {
            return null;
        }

        $signingKey = hash_hkdf('sha256', $key, 32, 'KramKit Product Attachments guest order link v1');
        $data = $orderId . ':' . $storeId . ':' . $expires . ':' . $recipient;
        return hash_hmac('sha256', $data, $signingKey);
    }
}
