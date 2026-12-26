<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Order;

use KramKit\ProductAttachments\Model\Order\Entitlements;
use KramKit\ProductAttachments\Model\Order\GuestToken;
use KramKit\ProductAttachments\Model\Order\OrderDocuments;
use KramKit\ProductAttachments\Model\PurchaseDocuments;
use KramKit\ProductAttachments\Model\Storage\PrivateStorage;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Config\Share;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class OrderDocumentsTest extends TestCase
{
    public function testAccountOwnershipAndCurrentGroupAreCheckedBeforeHistoricalFile(): void
    {
        $entitlements = $this->createMock(Entitlements::class);
        $entitlements->expects(self::exactly(4))->method('eligible')->with(77, 3, null)
            ->willReturn([$this->row(false)]);
        $documents = $this->createMock(PurchaseDocuments::class);
        $documents->expects(self::exactly(2))->method('fileRow')->with(8, 9, 3, 6)->willReturnOnConsecutiveCalls([
            'file_name' => 'reviewed.pdf',
            'mime_type' => 'application/pdf',
        ], null);
        $customers = $this->createMock(CustomerRepositoryInterface::class);
        $customers->expects(self::exactly(3))->method('getById')->with(13)->willReturnOnConsecutiveCalls(
            $this->createConfiguredStub(CustomerInterface::class, ['getGroupId' => 6, 'getWebsiteId' => 2]),
            $this->createConfiguredStub(CustomerInterface::class, ['getGroupId' => 6, 'getWebsiteId' => 1]),
            $this->createConfiguredStub(CustomerInterface::class, ['getGroupId' => 6, 'getWebsiteId' => 1])
        );
        $sharing = $this->createConfiguredStub(Share::class, ['isWebsiteScope' => true]);
        $stores = $this->createMock(StoreManagerInterface::class);
        $stores->expects(self::exactly(3))->method('getStore')->with(3)
            ->willReturn($this->createConfiguredStub(StoreInterface::class, ['getWebsiteId' => 1]));
        $service = new OrderDocuments(
            $entitlements,
            $documents,
            $this->createStub(PrivateStorage::class),
            $customers,
            $sharing,
            $stores,
            $this->createStub(GuestToken::class),
            new NullLogger()
        );
        self::assertSame([], $service->forAccount(77, 3, 14));
        self::assertSame([], $service->forAccount(77, 3, 13));
        self::assertSame([['entitlement_id' => 7, 'title' => 'Manual']], $service->forAccount(77, 3, 13));
        self::assertSame([], $service->forAccount(77, 3, 13));
    }

    public function testGuestDownloadRechecksEligibilityTokenAndWithdrawal(): void
    {
        $entitlements = $this->createMock(Entitlements::class);
        $guest = $this->row(true);
        $entitlements->expects(self::exactly(5))->method('eligible')->with(77, 3, 7)
            ->willReturnOnConsecutiveCalls([$guest], [], [$this->row(false)], [$guest], [$guest]);
        $entitlements->expects(self::once())->method('countDownload')->with(9);
        $file = ['file_name' => 'reviewed.pdf', 'mime_type' => 'application/pdf'];
        $documents = $this->createMock(PurchaseDocuments::class);
        $documents->expects(self::exactly(3))->method('fileRow')->with(8, 9, 3, 0)
            ->willReturnOnConsecutiveCalls($file, $file, null);
        $storage = $this->createMock(PrivateStorage::class);
        $storage->expects(self::exactly(2))->method('read')->with($file)->willReturn('%PDF');
        $tokens = $this->createMock(GuestToken::class);
        $tokens->expects(self::exactly(3))->method('permits')->with('guest-token', 77, 3, 'buyer@example.test')
            ->willReturn(true);
        $service = new OrderDocuments(
            $entitlements,
            $documents,
            $storage,
            $this->createStub(CustomerRepositoryInterface::class),
            $this->createStub(Share::class),
            $this->createStub(StoreManagerInterface::class),
            $tokens,
            new NullLogger()
        );
        self::assertSame('%PDF', $service->download(77, 3, 7, null, 'guest-token', false)['content']);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $service->download(77, 3, 7, null, 'guest-token', true);
                self::fail('The guest download should have been denied.');
            } catch (NoSuchEntityException) {
                self::assertTrue(true);
            }
        }
        self::assertSame('%PDF', $service->download(77, 3, 7, null, 'guest-token', true)['content']);
        $this->expectException(NoSuchEntityException::class);
        $service->download(77, 3, 7, null, 'guest-token', true);
    }

    private function row(bool $guest): array
    {
        return [
            'entitlement_id' => 7,
            'attachment_id' => 8,
            'revision_id' => 9,
            'title' => 'Manual',
            'customer_id' => $guest ? null : 13,
            'customer_is_guest' => $guest ? 1 : 0,
            'customer_email' => 'buyer@example.test',
        ];
    }
}
