<?php
if (!defined('IS_ADMIN_FLAG')) {
    exit;
}
if (!class_exists('GroupPricingUnlimited', false)) {
    require_once dirname(__DIR__) . '/GroupPricingUnlimited.php';
}

class zcObserverGroupPricingUnlimited extends base
{
    private array $before = [];
    private array $original = [];
    private array $couponInvalid = [];
    private array $excluded = [];
    private float $couponNet = 0;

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
        $events[] = 'NOTIFY_OT_COUPON_PRODUCT_VALIDITY';
        $events[] = 'NOTIFY_OT_COUPON_ORDER_TOTAL_FINISHED';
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
                    if (zen_get_prid($key) === $id && GroupPricingUnlimited::lineQuote($key, $line['qty'])) {
                        $second = false;
                        return;
                    }
                }
                return;

            case 'NOTIFY_OT_COUPON_PRODUCT_VALIDITY':
                $this->couponInvalid[$data['i'] - 1] = !$data['is_product_valid'];
                return;

            case 'NOTIFY_OT_COUPON_ORDER_TOTAL_FINISHED':
                $this->excluded = $this->couponInvalid;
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
                $quote = $this->cartQuote($data);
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
                $quote = $display ? $this->storefrontQuote($id) : $this->cartQuote($data);
                if (isset($value['products_attributes_id'], $quote['charges'][$value['products_attributes_id']])) {
                    $value['options_values_price'] = $quote['charges'][$value['products_attributes_id']];
                    $value['attributes_discounted'] = '0';
                    return;
                }
                if ($quote && $value['price_prefix'] !== '-' && $value['options_values_price'] > 0) {
                    $keepDiscount = !empty($quote['attributeOnly'])
                        || ($quote['ratio'] === 1 && $quote['basePolicy'] === 'Lowest price');
                    if ($keepDiscount && (int)$value['attributes_discounted'] === 1) {
                        // A winning quantity quote changes only the base. Leave the cart's
                        // option amount and discount flag intact for its native calculation.
                        if (!$display && !empty($quote['tierApplied'])) {
                            return;
                        }
                        // Use the same special or SaleMaker amount as Zen Cart before applying the surcharge ratio.
                        $value['options_values_price'] = !empty($quote['byOption'])
                            ? $value['options_values_price'] * $quote['optionFactor']
                            : zen_get_discount_calc($id, $value['products_attributes_id'],
                                $value['options_values_price'], $display ? 1 : GroupPricingUnlimited::quantity($data));
                    }
                    $value['attributes_discounted'] = '0';
                    $value['options_values_price'] = round($value['options_values_price'] * $quote['ratio'], 4);
                }
                return;

            case 'ZEN_GET_PRODUCTS_BASE_PRICE':
                // Never write a customer price to the shared sort index or
                // use it as the reference for a native promotion.
                foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10) as $frame) {
                    if (basename($frame['file'] ?? '') === 'products_quantity_discounts.php' ||
                        in_array($frame['function'], ['zen_get_discount_calc', 'zen_get_products_sale_discount_type', 'zen_update_products_price_sorter', 'zen_get_products_special_price',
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

    private function cartQuote($key): ?array
    {
        $qty = GroupPricingUnlimited::quantity($key);
        $quote = GroupPricingUnlimited::lineQuote($key, $qty);
        if (empty($quote['byOption'])) {
            return $quote ? $this->storefrontQuote(zen_get_prid($key), $qty) : null;
        }
        if (GroupPricingUnlimited::mode() === 'Product') {
            return $quote;
        }
        // For an explicit higher group price, set the target in the cart.
        // Otherwise keep native prices and deduct the difference at checkout.
        return $quote['replacePromotion'] ? $quote : null;
    }

    private function storefrontQuote(int $id, float $qty = 1, bool $mix = true): ?array
    {
        $quote = GroupPricingUnlimited::quote($id, $qty, $mix);
        if (!empty($quote['byOption'])) {
            // Use the same starting combination for product, table and cart.
            if (GroupPricingUnlimited::mode() === 'Product') {
                $options = $this->includedOptions($id);
                if ($options && isset(reset($options)['products_attributes_id'])) {
                    $units = $mix && isset($_SESSION['cart']) ? max($qty, $_SESSION['cart']->in_cart_mixed_discount_quantity($id)) : $qty;
                    [$native, $group] = GroupPricingUnlimited::optionLines($id, $units, $quote, $options);
                    if ($mix && $native >= 0 && $native <= $group && $quote['basePolicy'] === 'Lowest price'
                        && abs($native - $quote['native']) < 0.00001 && !$quote['tierApplied']
                        && !in_array('-', array_column($options, 'price_prefix'), true)) {
                        return null;
                    }
                    $quote['displayAmount'] = $quote['basePolicy'] === 'Lowest price' && $native >= 0
                        ? min($native, $group) : $group;
                    return $quote;
                }
            }
            $amount = $this->displayBase($id, $quote);
            if ($quote['basePolicy'] === 'Lowest price' && $quote['native'] <= $amount) {
                return null;
            }
            $quote['replacePromotion'] = $quote['native'] < $amount;
        }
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
            $show_price = $this->displayBase($id, $first);
        }
        $tiers = $db->Execute("SELECT discount_qty FROM " . TABLE_PRODUCTS_DISCOUNT_QUANTITY .
            " WHERE products_id = $id AND discount_qty != 0 ORDER BY discount_qty");
        $index = 0;
        foreach ($tiers as $tier) {
            $qty = (float)$tier['discount_qty'];
            $quote = $this->storefrontQuote($id, $qty, false);
            if ($quote && isset($quantityDiscounts[$index])) {
                $quantityDiscounts[$index]['discounted_price'] = $this->displayBase($id, $quote);
            }
            $index++;
        }
    }

    private function includedOptions(int $id): array
    {
        global $db;
        static $includedOptions = [];
        if (!isset($includedOptions[$id])) {
            $includedOptions[$id] = [];
            $rows = $db->Execute("SELECT products_attributes_id, options_id, price_prefix, options_values_price, attributes_discounted, attributes_price_base_included
                FROM " . TABLE_PRODUCTS_ATTRIBUTES . " WHERE products_id = $id
                AND attributes_display_only != 1
                ORDER BY options_id, CAST(CONCAT(price_prefix, options_values_price) AS DECIMAL(15,4)), products_attributes_id");
            foreach ($rows as $row) {
                if (isset($row['attributes_price_base_included']) && !$row['attributes_price_base_included']) {
                    // Do not assume that optional checkboxes, text or uploads are selected.
                    $type = (int)zen_get_attributes_type($row['products_attributes_id']);
                    if (!in_array($type, [(int)PRODUCTS_OPTIONS_TYPE_SELECT, (int)PRODUCTS_OPTIONS_TYPE_RADIO], true)) {
                        continue;
                    }
                }
                $includedOptions[$id][$row['options_id']] ??= $row;
            }
        }
        return $includedOptions[$id];
    }

    private function displayBase(int $id, array $quote): float
    {
        if (!empty($quote['attributeOnly'])) {
            $special = zen_get_products_special_price($id);
            $starting = $special === false ? zen_get_products_retail_price($id) : (float)$special;
            return round($starting * $quote['ratio'], 4);
        }
        if (!empty($quote['byOption'])) {
            if (isset($quote['displayAmount'])) {
                return $quote['displayAmount'];
            }
            $amount = $quote['price'];
            foreach ($this->includedOptions($id) as $option) {
                $raw = (float)$option['options_values_price'];
                $factor = !empty($option['attributes_discounted']) ? $quote['optionFactor'] : 1;
                $amount += $option['price_prefix'] === '-' ? -$raw : round($raw * $factor * $quote['ratio'], 4);
            }
            return max(0, round($amount, 4));
        }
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
                $quote = GroupPricingUnlimited::lineQuote($item['id'], $item['qty']);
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
        $class = $data['class'] ?? '';
        if ($class === '') {
            $this->couponNet = 0;
            $this->excluded = $this->couponInvalid = [];
        } elseif ($class === 'ot_coupon' && !empty($data['ot_output']) && $this->before) {
            // Only merchandise savings belong in the line allocation. Shipping
            // and tax changes have their own fields in Zen Cart.
            $this->couponNet = max(0, ($this->before['total'] - $order->info['total'])
                - ($this->before['tax'] - $order->info['tax'])
                - (($this->before['shipping_cost'] ?? 0) - ($order->info['shipping_cost'] ?? 0)));
        }
        // NEXT fires before the module output is consumed, including on
        // untaxed 2.1 orders that skip the native deduction override.
        if ($class === 'ot_group_pricing' && !empty($ot_group_pricing->output) && $this->before) {
            $protected = $eligible = $couponBase = 0;
            $taxBases = $lines = [];
            foreach ($order->products as $i => $item) {
                if (str_starts_with($item['model'] ?? '', 'GIFT')) {
                    continue;
                }
                $id = zen_get_prid($item['id']);
                $quote = GroupPricingUnlimited::lineQuote($item['id'], $item['qty']);
                $amount = $item['qty'] * $item['final_price'] + ($item['onetime_charges'] ?? 0);
                if ($quote && !empty($ot_gpu->output)) {
                    $amount -= GroupPricingUnlimited::savings($item, $quote);
                }
                $protect = $quote ? GroupPricingUnlimited::option('STACK') === 'Prevent stacking'
                    : GroupPricingUnlimited::protectTier($id, $item['qty']);
                $valid = !($this->excluded[$i] ?? ($quote && GroupPricingUnlimited::option('COUPONS') !== 'Allow'));
                $lines[] = [$amount, $protect, $valid, $item['tax_groups'] ?? []];
                if ($valid) {
                    $couponBase += $amount;
                }
            }
            $rateOff = $couponBase > 0 ? min(1, $this->couponNet / $couponBase) : 0;
            foreach ($lines as [$amount, $protect, $valid, $rates]) {
                if ($valid) {
                    $amount *= 1 - $rateOff;
                }
                if ($protect) {
                    $protected += $amount;
                } else {
                    $eligible += $amount;
                }
                foreach ($rates as $label => $rate) {
                    $taxBases[$label][(int)$protect] = ($taxBases[$label][(int)$protect] ?? 0) + $amount;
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
