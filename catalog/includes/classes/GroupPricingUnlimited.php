<?php
// PRO-Webs, Inc. GPL-2.0
if (!defined('IS_ADMIN_FLAG')) {
    exit;
}

final class GroupPricingUnlimited
{
    public static function mode(): string
    {
        return defined('MODULE_ORDER_TOTAL_GPU_STATUS') ? MODULE_ORDER_TOTAL_GPU_STATUS : 'Off';
    }

    public static function price(int $id): ?float
    {
        global $db;
        static $cache = [];
        $customer = (int)($_SESSION['customer_id'] ?? 0);
        if ($customer <= 0 || $id <= 0 || Customer::isWholesaleCustomer()) {
            return null;
        }
        if (array_key_exists($id, $cache[$customer] ?? [])) {
            return $cache[$customer][$id];
        }

        // A sale lookup calls zen_get_products_base_price again. Let that nested
        // call use the native price so SaleMaker always sees the regular base.
        $cache[$customer][$id] = null;
        $row = $db->Execute("SELECT gpu.products_price
            FROM " . DB_PREFIX . "gpu_prices gpu
            JOIN " . TABLE_GROUP_PRICING . " g ON g.group_id = gpu.group_id
            JOIN " . TABLE_CUSTOMERS . " c ON c.customers_group_pricing = g.group_id
            JOIN " . TABLE_PRODUCTS . " p ON p.products_id = gpu.products_id
            WHERE c.customers_id = $customer AND gpu.products_id = $id
              AND g.group_id > 0 AND gpu.products_price >= 0
              AND gpu.products_price < p.products_price
              AND p.product_is_free = 0 AND p.product_is_call = 0
              AND p.products_priced_by_attribute = 0 AND p.products_discount_type = 0
              AND COALESCE(p.products_model, '') NOT LIKE 'GIFT%'");
        if ($row->EOF || zen_get_products_special_price($id) !== false) {
            return null;
        }
        return $cache[$customer][$id] = (float)$row->fields['products_price'];
    }
}
