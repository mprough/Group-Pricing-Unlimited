<?php
if (!defined('IS_ADMIN_FLAG')) {
    exit;
}
require_once dirname(__DIR__) . '/GroupPricingUnlimited.php';

class zcObserverGroupPricingUnlimited extends base
{
    private array $before = [];
    private array $original = [];
    private array $couponInvalid = [];

    public function __construct()
    {
        if (GroupPricingUnlimited::mode() === 'Off') {
            return;
        }
        $events = [
            'NOTIFY_ORDER_TOTAL_PROCESS_STARTS', 'NOTIFY_ORDER_TOTAL_PROCESS_NEXT',
            'NOTIFY_ORDER_TOTAL_PRE_CONFIRMATION_CHECK_STARTS', 'NOTIFY_ORDER_TOTAL_PRE_CONFIRMATION_CHECK_NEXT',
        ];
        if (GroupPricingUnlimited::option('COUPONS') !== 'Allow') {
            $events[] = 'NOTIFY_COUPON_ADDITIONAL_CHECKS';
        }
        if (GroupPricingUnlimited::mode() === 'Checkout') {
            $events[] = 'NOTIFY_OT_COUPON_PRODUCT_VALIDITY';
            $events[] = 'NOTIFY_OT_COUPON_ORDER_TOTAL_FINISHED';
        }
        $events = array_merge($events, [
                'ZEN_GET_PRODUCTS_BASE_PRICE', 'NOTIFY_MAIN_TEMPLATE_VARS_EXTRA_PRODUCT_INFO',
                'NOTIFY_ZEN_GET_PRODUCTS_DISPLAY_PRICE_NORMAL',
                'NOTIFY_ZEN_GET_PRODUCTS_DISPLAY_PRICE_SPECIAL',
                'NOTIFY_ZEN_GET_PRODUCTS_DISPLAY_PRICE_SALE',
                'NOTIFY_CART_CALCULATE_PRODUCT_PRICE', 'NOTIFY_CART_GET_PRODUCTS_NEXT',
                'NOTIFIER_CART_GET_PRODUCTS_END', 'NOTIFY_CART_CALCULATE_ATTRIBUTE_PRICE',
                'NOTIFY_CART_ATTRIBUTES_PRICE_NEXT', 'NOTIFY_ATTRIBUTES_MODULE_START_OPTIONS_LOOP',
        ]);
        $this->attach($this, $events);
    }

    public function update(&$caller, $event, $data, &$value = null, &$second = null, &$third = null, &$fourth = null)
    {
        global $currencies;
        switch ($event) {
            case 'NOTIFY_ORDER_TOTAL_PROCESS_STARTS':
            case 'NOTIFY_ORDER_TOTAL_PRE_CONFIRMATION_CHECK_STARTS':
            case 'NOTIFY_ORDER_TOTAL_PROCESS_NEXT':
            case 'NOTIFY_ORDER_TOTAL_PRE_CONFIRMATION_CHECK_NEXT':
                $this->trackTotals($data);
                return;

            case 'NOTIFY_COUPON_ADDITIONAL_CHECKS':
                $id = (int)$data['products_id'];
                foreach ($_SESSION['cart']->contents ?? [] as $key => $line) {
                    if (zen_get_prid($key) === $id && GroupPricingUnlimited::quote($id, $line['qty'])) {
                        $second = false;
                        return;
                    }
                }
                return;

            case 'NOTIFY_OT_COUPON_PRODUCT_VALIDITY':
                $this->couponInvalid[$data['i'] - 1] = !$data['is_product_valid'];
                return;

            case 'NOTIFY_OT_COUPON_ORDER_TOTAL_FINISHED':
                $this->correctCouponBase($value);
                return;

            case 'NOTIFY_MAIN_TEMPLATE_VARS_EXTRA_PRODUCT_INFO':
                $this->quantityTable();
                return;

            case 'NOTIFIER_CART_GET_PRODUCTS_END':
                foreach ($value as &$line) {
                    if (isset($this->original[$line['id']])) {
                        $line = array_replace($line, $this->original[$line['id']]);
                    }
                }
                $this->original = [];
                return;

            case 'NOTIFY_CART_CALCULATE_PRODUCT_PRICE':
            case 'NOTIFY_CART_GET_PRODUCTS_NEXT':
                $quote = $this->storefrontQuote(zen_get_prid($data), GroupPricingUnlimited::quantity($data));
                if ($quote) {
                    // The cart applies native promotions again after both events.
                    // Bypass those branches locally and restore public line metadata.
                    if ($event === 'NOTIFY_CART_GET_PRODUCTS_NEXT') {
                        $this->original[$data] = array_intersect_key($value, array_flip(['products_priced_by_attribute', 'products_discount_type']));
                    }
                    $value['products_price'] = $quote['price'];
                    $value['products_priced_by_attribute'] = '1';
                    $value['products_discount_type'] = '0';
                }
                return;

            case 'NOTIFY_ATTRIBUTES_MODULE_START_OPTIONS_LOOP':
            case 'NOTIFY_CART_CALCULATE_ATTRIBUTE_PRICE':
            case 'NOTIFY_CART_ATTRIBUTES_PRICE_NEXT':
                $display = $event === 'NOTIFY_ATTRIBUTES_MODULE_START_OPTIONS_LOOP';
                $id = $display ? (int)$value['products_id'] : zen_get_prid($data);
                $quote = $this->storefrontQuote($id, $display ? 1 : GroupPricingUnlimited::quantity($data));
                if ($quote && $value['price_prefix'] !== '-' && $value['options_values_price'] > 0) {
                    $value['attributes_discounted'] = '0';
                    $value['options_values_price'] = round($value['options_values_price'] * $quote['ratio'], 4);
                }
                return;

            case 'ZEN_GET_PRODUCTS_BASE_PRICE':
                // Never write a customer price to the shared sort index or
                // use it as the reference for a native promotion.
                foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10) as $frame) {
                    if (basename($frame['file'] ?? '') === 'products_quantity_discounts.php' ||
                        in_array($frame['function'], ['zen_update_products_price_sorter', 'zen_get_products_special_price',
                        'zen_get_products_discount_price_qty', 'zen_get_products_retail_price'], true)) {
                        return;
                    }
                }
                $quote = $this->storefrontQuote(zen_get_prid($data));
                if ($quote && !$second) {
                    $value = $this->displayBase((int)$data, $quote);
                    $second = true;
                }
                return;

            default:
                $id = (int)$data['products_id'];
                $quote = $this->storefrontQuote($id);
                if ($quote && !$value) {
                    $value = true;
                    $second = '';
                    if ($event !== 'NOTIFY_ZEN_GET_PRODUCTS_DISPLAY_PRICE_SALE') {
                        $third = '<span class="productBasePrice">' .
                            $currencies->display_price($this->displayBase($id, $quote), zen_get_tax_rate($data['products_tax_class_id'])) . '</span>';
                        $fourth = '';
                    }
                }
        }
    }

    private function storefrontQuote(int $id, float $qty = 1, bool $mix = true): ?array
    {
        $quote = GroupPricingUnlimited::quote($id, $qty, $mix);
        if (!$quote || GroupPricingUnlimited::mode() === 'Product') {
            return $quote;
        }
        // When a merchant explicitly overrides a lower promotion, remove it
        // before checkout. Never add a surcharge to an advertised cart price.
        if (!$quote['replacePromotion']) {
            return null;
        }
        $quote['price'] = $quote['retail'];
        $quote['ratio'] = 1;
        return $quote;
    }

    private function quantityTable(): void
    {
        global $products_id_current, $quantityDiscounts, $show_price, $db;
        if (empty($quantityDiscounts) || empty($products_id_current) || empty($_SESSION['customer_id'])) {
            return;
        }
        $id = (int)$products_id_current;
        $first = $this->storefrontQuote($id, 1, false);
        if ($first) {
            $show_price = $first['price'];
        }
        $tiers = $db->Execute("SELECT discount_qty FROM " . TABLE_PRODUCTS_DISCOUNT_QUANTITY .
            " WHERE products_id = $id AND discount_qty != 0 ORDER BY discount_qty");
        $index = 0;
        foreach ($tiers as $tier) {
            $qty = (float)$tier['discount_qty'];
            $quote = $this->storefrontQuote($id, $qty, false);
            if ($quote && isset($quantityDiscounts[$index])) {
                $quantityDiscounts[$index]['discounted_price'] = $quote['price'];
            }
            $index++;
        }
    }

    private function displayBase(int $id, array $quote): float
    {
        $included = zen_get_products_retail_price($id) - $quote['retail'];
        return $quote['price'] + $included * ($included > 0 ? $quote['ratio'] : 1);
    }

    private function correctCouponBase(array &$totals): void
    {
        global $order, $ot_gpu;
        // Native coupons subtract excluded lines at their original value.
        // Restore just the GPU saving already removed from the order total.
        if (!empty($ot_gpu->output)) {
            foreach ($order->products as $i => $item) {
                if (empty($this->couponInvalid[$i])) {
                    continue;
                }
                $quote = GroupPricingUnlimited::quote(zen_get_prid($item['id']), $item['qty']);
                if (!$quote) {
                    continue;
                }
                $saving = GroupPricingUnlimited::savings($item, $quote);
                $totals['orderTotal'] += $saving;
                foreach ($item['tax_groups'] ?? [] as $label => $rate) {
                    $tax = $saving * $rate / 100;
                    $totals['orderTaxGroups'][$label] = ($totals['orderTaxGroups'][$label] ?? 0) + $tax;
                    $totals['orderTax'] += $tax;
                    if (DISPLAY_PRICE_WITH_TAX === 'true') {
                        $totals['orderTotal'] += $tax;
                    }
                }
            }
        }
        $this->couponInvalid = [];
    }

    private function trackTotals(array $data): void
    {
        global $order, $ot_group_pricing, $ot_gpu, $currencies;
        // Both pre-confirmation and final processing fire NEXT before consuming
        // output. This also covers 2.1's early return on zero-tax orders.
        if (($data['class'] ?? '') === 'ot_group_pricing' && !empty($ot_group_pricing->output)
            && $this->before && GroupPricingUnlimited::option('STACK') === 'Prevent stacking') {
            $protected = $eligible = 0;
            $taxBases = [];
            foreach ($order->products as $item) {
                if (str_starts_with($item['model'] ?? '', 'GIFT')) {
                    continue;
                }
                $quote = GroupPricingUnlimited::quote(zen_get_prid($item['id']), $item['qty']);
                $amount = $item['qty'] * $item['final_price'] + ($item['onetime_charges'] ?? 0);
                if ($quote && !empty($ot_gpu->output)) {
                    $amount -= GroupPricingUnlimited::savings($item, $quote);
                }
                if ($quote) {
                    $protected += $amount;
                } else {
                    $eligible += $amount;
                }
                foreach ($item['tax_groups'] ?? [] as $label => $rate) {
                    $taxBases[$label][(int)(bool)$quote] = ($taxBases[$label][(int)(bool)$quote] ?? 0) + $amount;
                }
            }
            if ($protected > 0) {
                if ($ot_group_pricing->include_shipping === 'true') {
                    $eligible += $this->before['shipping_cost'] ?? 0;
                }
                $share = $eligible / ($eligible + $protected);
                $digits = $currencies->get_decimal_places(DEFAULT_CURRENCY);
                $info = &$order->info;
                $tax = 0;
                foreach ($this->before['tax_groups'] as $label => $original) {
                    $bases = $taxBases[$label] ?? [];
                    $fraction = array_sum($bases) > 0 ? ($bases[0] ?? 0) / array_sum($bases) : $share;
                    $delta = zen_round(($original - $info['tax_groups'][$label]) * $fraction, $digits);
                    $info['tax_groups'][$label] = $original - $delta;
                    $tax += $delta;
                }
                $info['tax'] = $this->before['tax'] - $tax;
                $net = zen_round($ot_group_pricing->deduction * $share, $digits);
                $ot_group_pricing->deduction = $net;
                $info['total'] = max(0, $this->before['total'] - $net - ($ot_group_pricing->calculate_tax === 'Standard' ? $tax : 0));
                $display = $net + (DISPLAY_PRICE_WITH_TAX === 'true' ? $tax : 0);
                $ot_group_pricing->output = $display > 0 ? [[
                    'title' => $ot_group_pricing->output[0]['title'],
                    'text' => '-' . $currencies->format($display), 'value' => $display,
                ]] : [];
            }
        }
        $this->before = $order->info;
    }
}
