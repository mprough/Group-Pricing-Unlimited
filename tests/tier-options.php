<?php
// Loaded by check.php with real Zen Cart pricing helpers and notification dispatch.
$_SESSION['customer_id'] = 205;
$_SESSION['cart'] = new class {
    public array $contents = [];
    public function in_cart_mixed_discount_quantity($id) { return 0; }
};
foreach ([2, 3, 4] as $units) {
    $_SESSION['cart']->contents['205:test'] = ['qty' => $units];
    $nativeBase = $units < 3 ? 80 : 72;
    $quote = GroupPricingUnlimited::quote(205, $units);
    foreach (['1' => 32, '0' => 40] as $flag => $optionAmount) {
        $ordinary = ($nativeBase + $optionAmount) * $units;
        $expected = ($argv[2] === 'Off') ? $ordinary : (71 + $optionAmount) * $units;
        foreach (['NOTIFY_CART_CALCULATE_ATTRIBUTE_PRICE', 'NOTIFY_CART_ATTRIBUTES_PRICE_NEXT'] as $event) {
            $attribute = ['products_id'=>205, 'products_attributes_id'=>15, 'attributes_discounted'=>(string)$flag,
                'price_prefix'=>'+', 'options_values_price'=>40];
            $events->notify($event, '205:test', $attribute);
            $extra = $attribute['options_values_price'];
            if ($attribute['attributes_discounted'] === '1') {
                $extra = zen_get_discount_calc(205, 15, $extra, $units);
            }
            assert(abs($extra - $optionAmount) < 0.0001, "$event at quantity $units");
            $line = ['products_price'=>$nativeBase, 'products_discount_type'=>'1', 'products_priced_by_attribute'=>'0'];
            $events->notify('NOTIFY_CART_CALCULATE_PRODUCT_PRICE', '205:test', $line);
            $net = ($line['products_price'] + $extra) * $units;
            if ($argv[2] === 'Checkout') {
                $net -= GroupPricingUnlimited::savings(['price'=>$nativeBase,'final_price'=>$nativeBase+$extra,'qty'=>$units], $quote);
            }
            assert(abs($net - $expected) < 0.0001 && $net <= $ordinary, "$event net $net expected $expected");
        }
    }
}
