<?php
if (!defined('IS_ADMIN_FLAG')) {
    exit;
}
require_once dirname(__DIR__) . '/GroupPricingUnlimited.php';

class zcObserverGroupPricingUnlimited extends base
{
    public function __construct()
    {
        if (GroupPricingUnlimited::mode() === 'Product') {
            $this->attach($this, [
                'ZEN_GET_PRODUCTS_BASE_PRICE',
                'NOTIFY_CART_CALCULATE_PRODUCT_PRICE',
                'NOTIFY_CART_GET_PRODUCTS_NEXT',
            ]);
        }
    }

    public function update(&$caller, $event, $uprid, &$value, &$handled = null)
    {
        // The base-price hook omits its caller's purpose. Keep the shared
        // sort index and SaleMaker's price-range lookup on the catalog price.
        if ($event === 'ZEN_GET_PRODUCTS_BASE_PRICE') {
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8) as $frame) {
                if (in_array($frame['function'], ['zen_update_products_price_sorter', 'zen_get_products_special_price'], true)) {
                    return;
                }
            }
        }
        $price = GroupPricingUnlimited::price(zen_get_prid($uprid));
        if ($price === null) {
            return;
        }
        if ($event === 'ZEN_GET_PRODUCTS_BASE_PRICE') {
            if (!$handled) {
                $value = $price;
                $handled = true;
            }
        } else {
            $value['products_price'] = min((float)$value['products_price'], $price);
        }
    }
}
