<?php
// Same helpers and notifier as check.php. Different options can share a product ID.
function zen_get_attribute_details($id, $option, $value) {
    return (object)['EOF'=>false,'fields'=>['products_attributes_id'=>15,'price_prefix'=>getenv('GPU_MINUS') ? '-' : '+',
        'attributes_discounted'=>'1','options_values_price'=>$value]];
}
$_SESSION['customer_id'] = 206;
$_SESSION['cart'] = new class {
    public array $contents = [];
    public function in_cart_mixed_discount_quantity($id) { return 0; }
};
if (getenv('GPU_PRICE')) {
    $minus = getenv('GPU_MINUS');
    $raw = $minus ? 20 : 40;
    foreach ([1,2,3,4] as $qty) {
        $key = "209:$raw";
        $_SESSION['cart']->contents[$key] = ['qty'=>$qty,'attributes'=>[1=>$raw]];
        $discount = zen_get_discount_calc(209,15,$minus ? $raw : 100+$raw,$qty);
        $native = $minus ? 100-$discount : $discount;
        $group = max(0, getenv('GPU_PRICE') + ($minus ? -20 : ($qty>=3 && !getenv('GPU_FORCE') && getenv('GPU_TYPE')==1 && getenv('GPU_PROMO')!=='special'
            ? 36 : (getenv('GPU_PROMO') ? 32 : 40))));
        $expected = $argv[2]==='Off' ? $native : (getenv('GPU_FORCE') ? $group : min($native,$group));
        if ($minus && $argv[2] === 'Product' && in_array($qty, [1, 3], true)) {
            $products_id_current = 209;
            $show_price = 80;
            $quantityDiscounts = [['discounted_price'=>72]];
            $events->notify('NOTIFY_MAIN_TEMPLATE_VARS_EXTRA_PRODUCT_INFO');
            $shown = $qty === 1 ? $show_price : $quantityDiscounts[0]['discounted_price'];
            assert(abs($shown - $expected) < 0.0001, "display qty=$qty got $shown expected $expected");
        }
        foreach (['NOTIFY_CART_CALCULATE_PRODUCT_PRICE'=>'NOTIFY_CART_CALCULATE_ATTRIBUTE_PRICE',
                  'NOTIFY_CART_GET_PRODUCTS_NEXT'=>'NOTIFY_CART_ATTRIBUTES_PRICE_NEXT'] as $event=>$attr) {
            $line = zen_get_product_details(209)->fields;
            $events->notify($event,$key,$line);
            $a = zen_get_attribute_details(209,1,$raw)->fields;
            $events->notify($attr,$key,$a);
            $net = $line['products_price'] + ($a['attributes_discounted']==='1' ? $native-100 : ($minus?-1:1)*$a['options_values_price']);
            $quote = GroupPricingUnlimited::lineQuote($key,$qty);
            if ($argv[2]==='Checkout' && $quote) {
                $net -= GroupPricingUnlimited::savings(['final_price'=>$net,'qty'=>$qty,'price'=>100],$quote)/$qty;
            }
            assert(abs($net-$expected)<0.0001, "$event qty=$qty native=$native paid=$net expected=$expected");
        }
    }
    exit;
}
foreach ([[206,0,1,80,71],[206,40,1,112,103],[207,10,1,80,78.27],
          [207,40,1,101.82,100.09],[208,40,1,80,80],[209,40,3,126,126],[210,40,3,72,72],
          [211,40,1,140,111],[211,40,2,140,111],[211,40,3,130,111],[211,40,4,130,111],
          [212,40,1,140,111],[212,40,3,120,111],[213,40,3,126,107],
          [214,40,1,80,72.86],[214,40,2,80,72.86],[214,40,3,72,72],
          [215,0,1,50,50],[216,0,3,90,90]] as [$id,$raw,$qty,$native,$target]) {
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

foreach ([[211,140,130,111,111], [212,140,120,111,111], [213,140,126,111,107],
          [214,80,72,72.86,72], [216,100,90,95,90]] as [$products_id_current,$first,$tier,$one,$three]) {
    $show_price=$first;
    $quantityDiscounts=[['discounted_price'=>$tier]];
    $events->notify('NOTIFY_MAIN_TEMPLATE_VARS_EXTRA_PRODUCT_INFO');
    assert(round($show_price,2)==($argv[2]==='Product' ? $one : $first));
    assert(round($quantityDiscounts[0]['discounted_price'],2)==($argv[2]==='Product' ? $three : $tier));
}
foreach ([215,208] as $id) {
    $handled=false;
    $second=$third=$fourth='';
    $events->notify('NOTIFY_ZEN_GET_PRODUCTS_DISPLAY_PRICE_SPECIAL',['products_id'=>$id,'products_tax_class_id'=>1],$handled,$second,$third,$fourth);
    assert(!$handled,'lower native special must remain visible');
}

if ($argv[2] === 'Checkout') {
    // Fractional option discounts must leave the same rounded merchandise total.
    $order = (object)[
        'products'=>[['id'=>'207:40','qty'=>2,'price'=>100,'final_price'=>101.8182]],
        'info'=>['currency'=>'USD','currency_value'=>1,'subtotal'=>203.6364,'total'=>203.6364,'tax'=>0,'tax_groups'=>[]],
    ];
    $_SESSION['cart']->contents['207:40']['qty'] = 2;
    $module = new ot_gpu();
    $module->process();
    assert(round($order->info['total'],2) === 200.18);
}
