<?php
// PRO-Webs, Inc. GPL-2.0
if (!defined('IS_ADMIN_FLAG')) {
    exit;
}

final class GroupPricingUnlimited
{
    public const SETTINGS = [
        'STATUS' => ['Pricing mode', 'Off', ['Off', 'Product', 'Checkout'], 'Choose when group pricing applies.'],
        'SORT_ORDER' => ['Sort order', '180', [], 'After subtotal and before coupons, group discount and tax.'],
        'SPECIAL' => ['Specials', 'Lowest price', ['Group price', 'Special price', 'Lowest price'], 'When an active special applies.'],
        'SALE' => ['SaleMaker', 'Lowest price', ['Group price', 'Sale price', 'Lowest price'], 'When SaleMaker determines the promotional price.'],
        'QUANTITY' => ['Quantity discounts', 'Lowest price', ['Group price', 'Quantity price', 'Lowest price', 'Apply quantity discount to group price'], 'Applies once a quantity break is reached. Fixed tiers set an absolute price.'],
        'ATTRIBUTES' => ['Priced by attributes', 'Exclude', ['Exclude', 'Apply group pricing to base price'], 'Change the product base only.'],
        'SURCHARGES' => ['Attribute surcharges', 'Preserve', ['Preserve', 'Discount proportionally'], 'Scale positive option charges by the group to regular price ratio.'],
        'COUPONS' => ['Coupons', 'Allow', ['Allow', 'Exclude group-priced products'], 'Restrict native discount coupons to other products.'],
        'STACK' => ['Standard group discount', 'Prevent stacking', ['Allow stacking', 'Prevent stacking'], 'Control additional native Group Discount on group-priced lines.'],
        'FALLBACK' => ['Fallback pricing', 'Regular store pricing', ['Regular store pricing', 'Group percentage'], 'Use the customer group percentage only when no fixed price exists.'],
    ];

    public static function option(string $key): string
    {
        $name = 'MODULE_ORDER_TOTAL_GPU_' . $key;
        return defined($name) ? constant($name) : self::SETTINGS[$key][1];
    }

    public static function mode(): string
    {
        return self::option('STATUS');
    }

    public static function quantity($uprid): float
    {
        return (float)($_SESSION['cart']->contents[$uprid]['qty'] ?? 1);
    }

    // Null means that Zen Cart owns the entire line, including coupon eligibility.
    public static function quote(int $id, float $qty = 1, bool $mix = true): ?array
    {
        global $db;
        static $rows = [], $quotes = [];
        $customer = (int)($_SESSION['customer_id'] ?? 0);
        if (!$customer || !$id || self::mode() === 'Off' || Customer::isWholesaleCustomer()) {
            return null;
        }
        $key = "$customer:$id";
        if (!array_key_exists($key, $rows)) {
            $result = $db->Execute("SELECT gpu.products_price AS fixed_price, g.group_percentage,
                    p.products_price, p.products_discount_type, p.products_priced_by_attribute
                FROM " . TABLE_CUSTOMERS . " c
                JOIN " . TABLE_GROUP_PRICING . " g ON c.customers_group_pricing = g.group_id
                JOIN " . TABLE_PRODUCTS . " p ON p.products_id = $id
                LEFT JOIN " . DB_PREFIX . "gpu_prices gpu ON gpu.group_id = g.group_id AND gpu.products_id = p.products_id
                WHERE c.customers_id = $customer AND g.group_id > 0 AND p.products_price > 0
                  AND p.product_is_free = 0 AND p.product_is_call = 0
                  AND COALESCE(p.products_model, '') NOT LIKE 'GIFT%'");
            $rows[$key] = $result->EOF ? null : $result->fields;
        }
        $row = $rows[$key];
        if (!$row || ($row['products_priced_by_attribute'] && self::option('ATTRIBUTES') === 'Exclude')) {
            return null;
        }
        if ($mix && $row['products_discount_type'] && isset($_SESSION['cart'])) {
            $qty = max($qty, $_SESSION['cart']->in_cart_mixed_discount_quantity($id));
        }
        $key .= ":$qty";
        if (array_key_exists($key, $quotes)) {
            return $quotes[$key];
        }
        $quotes[$key] = null;
        $retail = (float)$row['products_price'];
        $price = $row['fixed_price'];
        if ($price === null && self::option('FALLBACK') === 'Group percentage') {
            $pct = (float)$row['group_percentage'];
            if ($pct > 0 && $pct <= 100) {
                $price = round($retail * (1 - $pct / 100), 4);
            }
        }
        if ($price === null || $price < 0 || $price >= $retail) {
            return null;
        }
        $price = (float)$price;
        $tier = null;
        if ($row['products_discount_type'] && !$row['products_priced_by_attribute']) {
            $result = $db->Execute("SELECT discount_price FROM " . TABLE_PRODUCTS_DISCOUNT_QUANTITY .
                " WHERE products_id = $id AND discount_qty <= " . (float)$qty . " ORDER BY discount_qty DESC", 1);
            if (!$result->EOF) {
                $tier = (float)$result->fields['discount_price'];
            }
        }
        if ($tier !== null) {
            $policy = self::option('QUANTITY');
            if ($policy === 'Quantity price') {
                return null;
            }
            $native = (float)zen_get_products_discount_price_qty($id, $qty);
            if ($policy === 'Apply quantity discount to group price') {
                $price = match ((int)$row['products_discount_type']) {
                    1 => $price * (1 - $tier / 100),
                    2 => $tier,
                    3 => $price - $tier,
                    default => $price,
                };
                $price = max(0, round($price, 4));
            }
        } else {
            $native = zen_get_products_special_price($id);
            if ($native !== false) {
                $special = zen_get_products_special_price($id, true);
                $policy = self::option($special !== false && (float)$special === (float)$native ? 'SPECIAL' : 'SALE');
                if (in_array($policy, ['Special price', 'Sale price'], true)) {
                    return null;
                }
            } else {
                $native = $retail;
                $policy = 'Group price';
            }
        }
        if (($policy === 'Lowest price' && $native <= $price) || $price >= $retail) {
            return null;
        }
        return $quotes[$key] = ['price' => $price, 'retail' => $retail,
            'replacePromotion' => $native < $price,
            'ratio' => self::option('SURCHARGES') === 'Preserve' ? 1 : min(1, $price / $retail)];
    }

    public static function savings(array $item, array $quote): float
    {
        $extra = max(0, $item['final_price'] - $item['price']);
        $difference = $item['price'] - $quote['price'] + $extra * (1 - $quote['ratio']);
        return max(0, min($difference, $item['final_price'])) * $item['qty'];
    }
}
