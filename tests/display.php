<?php
define('CUSTOMERS_APPROVAL','0'); define('CUSTOMERS_APPROVAL_AUTHORIZATION','0'); define('STORE_STATUS','0');
// Exercise core storefront discount helpers with mixed quantities enabled.
define('PRODUCTS_OPTIONS_TYPE_SELECT', 0);
define('PRODUCTS_OPTIONS_TYPE_RADIO', 2);
define('TEXT_HEADER_DISCOUNT_PRICES_PERCENTAGE', 'Prices');
define('TEXT_FOOTER_DISCOUNT_QUANTITIES', 'Options');
function zen_has_product_attributes($id) { return true; }
function zen_get_attribute_details_by_id($id) { return (object)['EOF'=>false, 'fields'=>['options_id'=>1]]; }
function zen_get_option_details($id) { return (object)['EOF'=>false, 'fields'=>['products_options_type'=>0]]; }
function zen_get_attribute_details($id, $option, $value) {
    return (object)['EOF'=>false, 'fields'=>$GLOBALS['choices'][$option]];
}
function choice($id, $raw, $included, $discounted, $sign='+') {
    return ['options_id'=>$id,'products_attributes_id'=>$id+14,'price_prefix'=>$sign,
        'options_values_price'=>$raw,'options_values_price_w'=>'0','attributes_discounted'=>$discounted,
        'attributes_price_base_included'=>$included];
}
$_SESSION['cart'] = new class {
    public array $contents = [];
    public int $weight = 0;
    public int $units = 0;
    function in_cart_mixed_discount_quantity($id) { return $this->units; }
};
$_SESSION['customer_id'] = 209;
$_SESSION['guest'] = true;
assert(GroupPricingUnlimited::quote(209) === null);
unset($_SESSION['guest']);
if (getenv('GPU_OPC')) {
    require getenv('GPU_OPC');
    $opc = (new ReflectionClass(OnePageCheckout::class))->newInstanceWithoutConstructor();
    require dirname(getenv('GPU_OPC')) . '/observers/class.checkout_one_observer.php';
    $_SESSION['opc'] = $opc;
    $observer = (new ReflectionClass(checkout_one_observer::class))->newInstanceWithoutConstructor();
    $observer->attach($observer, ['NOTIFY_ZEN_IN_GUEST_CHECKOUT']);
    $active = new ReflectionProperty($opc, 'guestIsActive');
    if (PHP_VERSION_ID < 80100) $active->setAccessible(true);
    $active->setValue($opc, true);
    assert(GroupPricingUnlimited::quote(209) === null);
    $active->setValue($opc, false);
}
$case = getenv('GPU_DISPLAY');
[$choices,$one,$three] = match ($case) {
    'amount' => [[1=>choice(1,0,1,1)],71,70],
    'excluded' => [[1=>choice(1,40,0,1)],100,107],
    'special' => [[1=>choice(1,40,0,1)],80,72],
    'minus' => [[1=>choice(1,20,1,1,'-')],20,51],
    'sale' => [[1=>choice(1,10,1,1),2=>choice(2,15,1,0)],94,94],
};
require $argv[1] . '/includes/classes/order_total.php';
$totals = (new ReflectionClass(order_total::class))->newInstanceWithoutConstructor();
$totals->modules = ['ot_gpu.php'];
$installed = new ReflectionProperty($totals, 'module_order_total_installed');
if (PHP_VERSION_ID < 80100) $installed->setAccessible(true);
$installed->setValue($totals, true);
$products_id_current = 209;
$cartKey = '209:choices';
foreach ([0,3,1,4] as $units) {
    $_SESSION['cart']->units = $units;
    $_SESSION['cart']->contents[$cartKey] = ['qty'=>max(1,$units),'attributes'=>array_keys($choices) === [1] ? [1=>1] : [1=>1,2=>2]];
    $expected = $units >= 3 ? $three : $one;
    if ($argv[2] === 'Product') {
        $shown = strip_tags(zen_get_products_display_price(209));
        assert(str_contains($shown, number_format($expected,2)), "$case $units page $shown expected $expected");
        $show_price = 999;
        $quantityDiscounts = [['discounted_price'=>999, 'show_qty'=>'3+']];
        $events->notify('NOTIFY_MAIN_TEMPLATE_VARS_EXTRA_PRODUCT_INFO');
        assert($show_price == $one && $quantityDiscounts[0]['discounted_price'] == $three, "$case table $show_price / " . $quantityDiscounts[0]['discounted_price']);
        foreach (array_filter(explode(PATH_SEPARATOR, getenv('GPU_TEMPLATES') ?: '')) as $tpl) {
            $zc_hidden_discounts_on=false;
            $columnCount=$products_discount_type=$products_tax_class_id=1;
            $disc_cnt=0;
            $discount_col_cnt=5;
            $show_qty='1-2';
            ob_start();
            require $tpl;
            $html=ob_get_clean();
            assert(str_contains($html, '1-2<br>'.number_format($one,2)));
            assert(str_contains($html, '3+<br>'.number_format($three,2)));
        }
    }
    $q = GroupPricingUnlimited::lineQuote($cartKey, max(1,$units));
    $line = zen_get_product_details(209)->fields;
    $events->notify('NOTIFY_CART_CALCULATE_PRODUCT_PRICE',$cartKey,$line);
    $paid = (float)$line['products_price'];
    foreach ($choices as $a) {
        $events->notify('NOTIFY_CART_CALCULATE_ATTRIBUTE_PRICE',$cartKey,$a);
        $minus = $a['price_prefix']==='-';
        $amount = $a['options_values_price'];
        if ($a['attributes_discounted']) {
            $base = $minus ? 0 : 100;
            $amount = zen_get_discount_calc(209,$a['products_attributes_id'],$base+$amount,max(1,$units))-$base;
        }
        $paid += $minus ? -$amount : $amount;
    }
    $qty = max(1,$units);
    $order = (object)['products'=>[['id'=>$cartKey,'qty'=>$qty,'price'=>$line['products_price'],'final_price'=>$paid]],
        'info'=>['currency'=>'USD','currency_value'=>1,'subtotal'=>$paid*$qty,'total'=>$paid*$qty,'tax'=>0,'tax_groups'=>[]]];
    $ot_gpu = new ot_gpu();
    $ot_gpu->title = "Remise d'équipe";
    $ot_gpu->sort_order = 180;
    $initial = $order->info;
    assert(abs($totals->pre_confirmation_check(true) - $expected*$qty) < 0.0001);
    assert($initial === $order->info);
    $out = $totals->process();
    if (getenv('GPU_SAVE')) saveFixtureOrder($order->info, $out, $expected*$qty);
    $paid = $order->info['total'] / $qty;
    if (isset($opc)) {
        $active->setValue($opc, true);
        assert(GroupPricingUnlimited::lineQuote($cartKey, $qty) === null);
        $order->info = $initial;
        $ot_gpu = new ot_gpu();
        assert($totals->process() === [] && $order->info === $initial);
        $active->setValue($opc, false);
    }
    assert(abs($paid-$expected)<0.0001, "$case $units paid $paid expected $expected");
}
echo "$case $argv[2] passed\n";
