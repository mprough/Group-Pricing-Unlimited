<?php
// Same helpers and notifier as check.php. Different options can share a product ID.
function zen_get_attribute_details($id, $option, $value) {
    return (object)['EOF'=>false,'fields'=>['products_attributes_id'=>15,'price_prefix'=>'+',
        'attributes_discounted'=>'1','options_values_price'=>$value]];
}
$_SESSION['customer_id'] = 206;
$_SESSION['cart'] = new class {
    public array $contents = [];
    public function in_cart_mixed_discount_quantity($id) { return 0; }
};
foreach ([[206,0,1,80,71],[206,40,1,112,103],[207,10,1,80,78.27],
          [207,40,1,101.82,100.09],[208,40,1,80,80],[209,40,3,126,126],[210,40,3,72,72]] as [$id,$raw,$qty,$native,$target]) {
    $key = "$id:$raw";
    $_SESSION['cart']->contents[$key] = ['qty'=>$qty,'attributes'=>[1=>$raw]];
    $regular = zen_get_discount_calc($id,15,100+$raw,$qty);
    assert(round($regular,2)==$native, "$key native $regular expected $native");
    foreach (['NOTIFY_CART_CALCULATE_PRODUCT_PRICE'=>'NOTIFY_CART_CALCULATE_ATTRIBUTE_PRICE',
        'NOTIFY_CART_GET_PRODUCTS_NEXT'=>'NOTIFY_CART_ATTRIBUTES_PRICE_NEXT'] as $event=>$optionEvent) {
        $line = zen_get_product_details($id)->fields;
        $events->notify($event,$key,$line);
        $a = zen_get_attribute_details($id,1,$raw)->fields;
        $events->notify($optionEvent,$key,$a);
        $net = $line['products_price'] + ($a['attributes_discounted'] === '1' ? $regular - 100 : $a['options_values_price']);
        $quote = GroupPricingUnlimited::lineQuote($key,$qty);
        if ($argv[2] === 'Checkout' && $quote) {
            $net -= GroupPricingUnlimited::savings(['final_price'=>$net,'qty'=>$qty,'price'=>100],$quote)/$qty;
        }
        $expected = $argv[2] === 'Off' ? $native : $target;
        assert(round($net,2)==$expected, "$event $key got $net expected $expected");
    }
}
echo "PBA $argv[2] passed\n";
