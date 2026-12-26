<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Test\Unit\Storefront;

use KramKit\ProductAttachments\Model\Resolver\ProductAttachments;
use KramKit\ProductAttachments\Model\StorefrontDocuments;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlAuthorizationException;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\GraphQl\Model\Query\ContextExtensionInterface;
use Magento\GraphQl\Model\Query\ContextInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GraphQlAttachmentsTest extends TestCase
{
    use MockCreationTrait;

    #[DataProvider('identities')]
    public function testUsesOneBatchAndTheRequestIdentity(int $type, ?int $expectedCustomerId): void
    {
        $rows = [['title' => 'Données techniques']];
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->once())->method('forProducts')
            ->with([17, 29, 41], $expectedCustomerId)->willReturn([17 => $rows, 29 => []]);

        $result = $this->resolve(new ProductAttachments($documents), $type, 42, [17, 29, 17, 41]);

        self::assertSame([
            ['product_id' => 17, 'documents' => $rows],
            ['product_id' => 29, 'documents' => []],
            ['product_id' => 41, 'documents' => []],
        ], $result);
    }

    public static function identities(): array
    {
        return [
            'customer' => [UserContextInterface::USER_TYPE_CUSTOMER, 42],
            'guest' => [UserContextInterface::USER_TYPE_GUEST, null],
            'admin token' => [UserContextInterface::USER_TYPE_ADMIN, null],
        ];
    }

    #[DataProvider('invalidIds')]
    public function testRejectsInvalidInputBeforeQuerying(array $ids): void
    {
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->never())->method('forProducts');

        $this->expectException(GraphQlInputException::class);
        $this->resolve(new ProductAttachments($documents), UserContextInterface::USER_TYPE_GUEST, null, $ids);
    }

    public static function invalidIds(): array
    {
        return [
            'empty' => [[]],
            'zero' => [[0]],
            'negative' => [[17, -29]],
            'over batch limit' => [range(1, 101)],
        ];
    }

    public function testRejectsAnInvalidCustomerIdentity(): void
    {
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->never())->method('forProducts');

        $this->expectException(GraphQlAuthorizationException::class);
        $this->resolve(new ProductAttachments($documents), UserContextInterface::USER_TYPE_CUSTOMER, null, [17]);
    }

    public function testRejectsACustomerTokenOutsideItsWebsiteScope(): void
    {
        $documents = $this->createMock(StorefrontDocuments::class);
        $documents->expects($this->never())->method('forProducts');

        $this->expectException(GraphQlAuthorizationException::class);
        $this->resolve(new ProductAttachments($documents), UserContextInterface::USER_TYPE_CUSTOMER, 42, [17], false);
    }

    private function resolve(
        ProductAttachments $resolver,
        int $type,
        ?int $id,
        array $ids,
        bool $isCustomer = true
    ): array {
        $context = $this->createStub(ContextInterface::class);
        $context->method('getUserType')->willReturn($type);
        $context->method('getUserId')->willReturn($id);
        if ($type === UserContextInterface::USER_TYPE_CUSTOMER && $id !== null) {
            $extensions = method_exists(ContextExtensionInterface::class, 'getIsCustomer')
                ? $this->createMock(ContextExtensionInterface::class)
                : $this->createPartialMockWithReflection(ContextExtensionInterface::class, ['getIsCustomer']);
            $extensions->expects($this->once())->method('getIsCustomer')->willReturn($isCustomer);
            $context->method('getExtensionAttributes')->willReturn($extensions);
        }
        return $resolver->resolve(
            $this->createStub(Field::class),
            $context,
            (new \ReflectionClass(ResolveInfo::class))->newInstanceWithoutConstructor(),
            null,
            ['product_ids' => $ids]
        );
    }
}
