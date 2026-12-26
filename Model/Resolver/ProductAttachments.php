<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model\Resolver;

use KramKit\ProductAttachments\Model\StorefrontDocuments;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlAuthorizationException;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Model\Query\ContextInterface;

class ProductAttachments implements ResolverInterface
{
    private const MAX_PRODUCTS = 100;

    public function __construct(private readonly StorefrontDocuments $documents)
    {
    }

    public function resolve(
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ): array {
        $ids = $args['product_ids'] ?? [];
        if (!$ids || count($ids) > self::MAX_PRODUCTS) {
            throw new GraphQlInputException(__('Provide between 1 and %1 product IDs.', self::MAX_PRODUCTS));
        }
        foreach ($ids as $id) {
            if (!is_int($id) || $id <= 0) {
                throw new GraphQlInputException(__('Product IDs must be positive integers.'));
            }
        }

        if (!$context instanceof ContextInterface) {
            throw new GraphQlAuthorizationException(__('The current request is not authorized.'));
        }
        $customerId = null;
        if ($context->getUserType() === UserContextInterface::USER_TYPE_CUSTOMER) {
            $customerId = $context->getUserId();
            if ($customerId === null
                || $customerId <= 0
                || $context->getExtensionAttributes()->getIsCustomer() !== true
            ) {
                throw new GraphQlAuthorizationException(__('The current customer is not authorized.'));
            }
        }

        $productIds = array_values(array_unique($ids));
        $documentsByProduct = $this->documents->forProducts($productIds, $customerId);
        $result = [];
        foreach ($productIds as $id) {
            $result[] = [
                'product_id' => $id,
                'documents' => $documentsByProduct[$id] ?? [],
            ];
        }

        return $result;
    }
}
