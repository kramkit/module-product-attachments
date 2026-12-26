<?php
declare(strict_types=1);

namespace KramKit\ProductAttachments\Model;

use Magento\Framework\Exception\LocalizedException;

/** Store and group selections are independent. Only an explicit empty list means every scope. */
class Publication
{
    public function allows(array $row, int $storeId, int $groupId, string $utcDay): bool
    {
        if ((int)$row['is_active'] !== 1 || $storeId <= 0 || $groupId < 0
            || ($row['valid_from'] !== null && $utcDay < $row['valid_from'])
            || ($row['valid_until'] !== null && $utcDay > $row['valid_until'])
        ) {
            return false;
        }
        try {
            $stores = $this->decode($row['store_ids'], 1);
            $groups = $this->decode($row['group_ids'], 0);
        } catch (LocalizedException) {
            return false;
        }
        return (!$stores || in_array($storeId, $stores, true)) && (!$groups || in_array($groupId, $groups, true));
    }

    public function decode(string $json, int $minimum): array
    {
        // Associative JSON decoding would turn an invalid empty object into an unrestricted selection.
        return $this->ids(json_decode($json, false, 2), $minimum);
    }

    public function ids(mixed $values, int $minimum): array
    {
        if (!is_array($values) || !array_is_list($values) || count($values) > 1000) {
            throw new LocalizedException(__('Choose a valid list of store views and customer groups.'));
        }
        foreach ($values as $id) {
            if (!is_int($id) || $id < $minimum || $id > 4294967295) {
                throw new LocalizedException(__('A store view or customer group ID is invalid.'));
            }
        }
        return array_values(array_unique($values, SORT_NUMERIC));
    }
}
