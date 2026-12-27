<?php
// Run with php -d zend.assertions=1 tests/check.php /path/to/zen-cart Product
if (PHP_SAPI !== 'cli' || ini_get('zend.assertions') != 1) {
    exit(1);
}
define('IS_ADMIN_FLAG', !getenv('GPU_DISPLAY'));
if (getenv('GPU_FORCE')) define('MODULE_ORDER_TOTAL_GPU_QUANTITY', 'Group price');
define('MODULE_ORDER_TOTAL_GPU_STATUS', $argv[2]);
foreach (array_slice($argv, 3) as $arg) {
    [$name, $setting] = explode('=', $arg, 2);
    define('MODULE_ORDER_TOTAL_GPU_' . $name, $setting);
}
define('TABLE_PRODUCTS_DISCOUNT_QUANTITY', 'tiers');
if (!getenv('GPU_SAVE') || !getenv('GPU_DISPLAY')) {
    function zen_db_input($s) { return $s; }
    function zen_db_prepare_input($value) { return $value; }
}
define('DB_PREFIX', 'zc_');
define('TABLE_GROUP_PRICING', 'groups');
define('TABLE_CUSTOMERS', 'customers');
define('TABLE_PRODUCTS', 'products');
define('DISPLAY_PRICE_WITH_TAX', 'false');
define('DEFAULT_CURRENCY', 'USD');
define('SHOW_SALE_DISCOUNT_STATUS', '0');
function zen_get_tax_rate($id) { return 0; }
function zen_is_logged_in() { return true; }
function zen_in_guest_checkout() {
    $guest = !empty($_SESSION['guest']);
    if (isset($_SESSION['opc'])) {
        $GLOBALS['zco_notifier']->notify('NOTIFY_ZEN_IN_GUEST_CHECKOUT', null, $guest);
    }
    return $guest;
}
foreach (['traits/Singleton', 'EventDto', 'traits/ObserverManager', 'traits/NotifierManager', 'class.base'] as $file) {
    require "$argv[1]/includes/classes/$file.php";
}
if (getenv('GPU_SAVE') && getenv('GPU_DISPLAY')) require __DIR__ . '/save-order.php';
class Customer {
    static function isWholesaleCustomer() { return false; }
}
function zen_get_prid($id) { return (int)$id; }
function zen_round($n, $d) { return round($n, $d); }
define('TABLE_COUPON_RESTRICT', 'coupon_rules');
define('TABLE_COUPONS', 'coupons');
function zen_calculate_tax($amount, $tax) { return $amount * $tax / 100; }
function zen_get_tax_description($id) { return 'A'; }
require "$argv[1]/includes/classes/CouponValidation.php";
require "$argv[1]/includes/modules/order_total/ot_coupon.php";
define('TABLE_PRODUCTS_ATTRIBUTES', 'attributes');
function zen_get_products_category_id($id) { return 23; }
define('TABLE_SPECIALS', 'specials');
define('TABLE_SALEMAKER_SALES', 'sales');
require "$argv[1]/includes/functions/functions_prices.php";
function zen_get_product_details($id) {
    return (object)['EOF'=>false, 'fields'=>[
        'products_type'=>'1', 'product_is_call'=>'0', 'products_tax_class_id'=>1, 'products_price'=>match ((int)$id) {205,206,207,208,209,210,211,212,213,214,215,216=>'100.0000', 59=>'0.0000', 127=>'15.0000', default=>'10.0000'}, 'products_price_w'=>'0', 'products_model'=>'TEST',
        'products_discount_type'=>(match ((int)$id) {209=>getenv('GPU_TYPE') ?: '1',211=>'3',212=>'2',6,127,205,210,213,214,216=>'1',default=>'0'}), 'products_discount_type_from'=>(in_array($id,[205,210,213,214]) || ($id==209 && getenv('GPU_PROMO')==='special')) ? '1' : '0',
        'products_priced_by_attribute'=>in_array($id,[59,206,207,208,209,210,211,212,213,214,215,216]) ? '1' : '0', 'master_categories_id'=>($id == 7 || ($id==209 && getenv('GPU_PROMO')==='sale') ? 7 : 5), 'product_is_free'=>'0',
    ]];
}

$db = new class {
    function prepare_input($value) { return $value; }
    public $writes = [];
    function Execute($sql) {
        if (str_contains($sql, 'FROM coupon_rules')) {
            return new class { function RecordCount() { return 0; } };
        }
        if (str_contains($sql, 'FROM coupons')) {
            return (object)['EOF'=>false, 'fields'=>['coupon_is_valid_for_sales'=>1]];
        }
        if (str_contains($sql, 'FROM products')) {
            preg_match('/products_id = (\d+)/', $sql, $m);
            return (object)['fields'=>['products_id'=>$m[1]]];
        }
        if (str_starts_with($sql, 'select customers_group_pricing')) {
            return (object)['fields'=>['customers_group_pricing'=>1]];
        }
        if (str_starts_with($sql, 'select group_name')) {
            return (object)['fields'=>['group_name'=>'Test', 'group_percentage'=>10]];
        }
        if (str_contains($sql, 'FROM attributes')) {
            if (getenv('GPU_DISPLAY') && str_contains($sql, 'products_id = 209')) {
                $rows = $GLOBALS['choices'];
                return str_contains($sql, 'attributes_price_base_included=1')
                    ? array_filter($rows, fn($a) => $a['attributes_price_base_included']) : $rows;
            }
            if (preg_match('/products_id = (20[6-9]|21[0-6])/', $sql, $m)) {
                return [['products_attributes_id'=>15,'options_id'=>1,'attributes_discounted'=>'1','price_prefix'=>getenv('GPU_MINUS') ? '-' : '+','options_values_price'=>(getenv('GPU_MINUS') ? 20 : [207=>10,208=>40,211=>40,212=>40,213=>40,214=>40][$m[1]] ?? 0),'options_values_price_w'=>'0']];
            }
            return [['options_id'=>1, 'price_prefix'=>'', 'options_values_price'=>499,'options_values_price_w'=>'0']];
        }
        if (str_contains($sql, 'FROM specials')) {
            if (str_contains($sql, 'products_id = 215')) return (object)['EOF'=>false,'fields'=>['specials_new_products_price'=>'50.0000']];
            if ((getenv('GPU_PROMO')==='special' && str_contains($sql,'products_id = 209')) || preg_match('/products_id = (20[5-8]|210|214)/', $sql)) {
                return (object)['EOF'=>false, 'fields'=>['specials_new_products_price'=>'80.0000']];
            }
            if (str_contains($sql, 'products_id = 59')) {
                return (object)['EOF'=>false, 'fields'=>['specials_new_products_price'=>'300.0000']];
            }
            return (object)['EOF'=>!str_contains($sql, 'products_id = 3'), 'fields'=>['specials_new_products_price'=>'6.0000']];
        }
        if (str_starts_with($sql, 'SELECT * FROM sales')) {
            return [];
        }
        if (str_contains($sql, 'FROM sales')) {
            return (object)['EOF'=>!str_contains($sql, ',7,'), 'fields'=>[
                'sale_deduction_type'=>1, 'sale_deduction_value'=>getenv('GPU_PROMO')==='sale' ? 20 : 40, 'sale_specials_condition'=>0]];
        }
        if (str_contains($sql, 'FROM tiers')) {
            if (preg_match('/205|209|21[0-46]/', $sql)) {
                if (str_starts_with($sql, 'SELECT discount_qty')) return [['discount_qty'=>3]];
                if (str_contains($sql, "discount_qty != 0") && !str_contains($sql,"205")) return (object)["EOF"=>false];
                preg_match('/discount_qty <= (\d+)/', str_replace("'", '', $sql), $m);
                return (object)['EOF'=>(int)($m[1] ?? 0) < 3, 'fields'=>['discount_price'=>str_contains($sql,'212')?120:10, 'discount_price_w'=>'0']];
            }
            if (str_contains($sql, '127')) {
                preg_match('/discount_qty <= (\d+)/', str_replace("'", '', $sql), $m);
                $qty = (int)($m[1] ?? 0);
                return (object)['EOF'=>$qty < 3, 'fields'=>['discount_price'=>$qty >= 6 ? 7 : 5, 'discount_price_w'=>'0']];
            }
            if (str_starts_with($sql, 'SELECT discount_qty')) {
                return [['discount_qty'=>5]];
            }
            return (object)['EOF'=>!str_contains(str_replace("'", '', $sql), '<= 5'),
                'fields'=>['discount_price'=>20,'discount_price_w'=>'0']];
        }
        if (str_starts_with($sql, 'SELECT group_id')) {
            return [['group_id'=>1], ['group_id'=>2]];
        }
        if (!str_starts_with($sql, 'SELECT')) {
            $this->writes[] = $sql;
            return;
        }
        preg_match('/p.products_id = (\d+)/', $sql, $m);
        $id = (int)$m[1];
        if ($id >= 206 && $id <= 216) {
            return (object)['EOF'=>false,'fields'=>zen_get_product_details($id)->fields + ['fixed_price'=>match ($id) {209=>getenv('GPU_PRICE') ?: 90,214=>50,216=>95,default=>71},'group_percentage'=>0]];
        }
        if ($id === 205) {
            return (object)['EOF'=>false, 'fields'=>['products_price'=>100, 'fixed_price'=>71,
                'group_percentage'=>0, 'products_discount_type'=>'1', 'products_priced_by_attribute'=>'0']];
        }
        if (in_array($id, [59,127,100])) {
            return (object)['EOF'=>false, 'fields'=>[
                'products_price'=>match ($id) {59=>0, 127=>15, 100=>299.99},
                'fixed_price'=>match ($id) {59=>null, 127=>14, 100=>100},
                'group_percentage'=>10,'products_discount_type'=>$id === 127 ? '1' : '0',
                'products_priced_by_attribute'=>$id === 59 ? '1' : '0',
            ]];
        }
        return (object)['EOF'=>$id === 4, 'fields'=>[
            'products_price'=>10, 'fixed_price'=>match ($id) { 2=>0, 5=>null, default=>7.5 },
            'group_percentage'=>15, 'products_discount_type'=>$id === 6 ? '1' : '0',
            'products_priced_by_attribute'=>$id === 8 ? '1' : '0',
        ]];
    }
};
$currencies = new class {
    function get_decimal_places($code) { return 2; }
    function display_price($n, $tax) { return number_format($n, 2); }
    function format($n) { return number_format($n, 2); }
};
$zco_notifier = $events = new base();
$root = dirname(__DIR__) . '/zc_plugins/GroupPricingUnlimited/v2.0.9/catalog';
if (IS_ADMIN_FLAG) {
require "$root/../admin/includes/classes/observers/auto.gpu_admin.php";
new zcObserverGpuAdmin();
$_POST = ['gpu_price_1'=>'0', 'gpu_price_2'=>''];
$events->notify('NOTIFY_MODULES_UPDATE_PRODUCT_END', ['products_id'=>1]);
assert(count($db->writes) === 2 && str_starts_with($db->writes[1], 'DELETE'));
}
foreach (require "$root/includes/languages/english/modules/order_total/lang.ot_gpu.php" as $key=>$value) {
    define($key, $value);
}
require "$root/includes/classes/observers/auto.group_pricing_unlimited.php";
require "$root/includes/modules/order_total/ot_gpu.php";
new zcObserverGroupPricingUnlimited();
if (getenv('GPU_DISPLAY')) {
    require __DIR__ . '/display.php';
    exit;
}
if ($argc === 4 && str_starts_with($argv[3], 'ATTRIBUTES=')) {
    require __DIR__ . '/pba.php';
    exit;
}
assert(GroupPricingUnlimited::quote(1) === null);
$_SESSION['customer_id'] = 8;
if (GroupPricingUnlimited::option('FALLBACK') === 'Percentage only') {
    assert(GroupPricingUnlimited::quote(1)['price'] === 8.5);
    assert(GroupPricingUnlimited::quote(2)['price'] === 8.5);
    assert(GroupPricingUnlimited::quote(5)['price'] === 8.5);
    assert(!$db->writes || count($db->writes) === 2);
    echo basename($argv[1]) . " $argv[2] percentage override passed\n";
    exit;
}
$forced = GroupPricingUnlimited::option('SPECIAL') === 'Group price';
foreach ([1=>7.5, 2=>0, 3=>($forced ? 7.5 : 10), 4=>10] as $id=>$expected) {
    $base = 10;
    $handled = false;
    $events->notify('ZEN_GET_PRODUCTS_BASE_PRICE', $id, $base, $handled);
    assert($base == ($argv[2] === 'Product' ? $expected : 10));
    foreach (['NOTIFY_CART_CALCULATE_PRODUCT_PRICE','NOTIFY_CART_GET_PRODUCTS_NEXT'] as $event) {
        $row = ['products_price'=>10];
        $events->notify($event, "$id:abc", $row);
        assert($row['products_price'] == $base);
    }
}
assert(strip_tags(zen_get_products_display_price(1)) === ($argv[2] === 'Product' ? '7.50' : '10.00'));
if ($forced) {
    assert(strip_tags(zen_get_products_display_price(3)) === ($argv[2] === 'Product' ? '7.50' : '10.00'));
}
assert(zen_get_products_actual_price(3) == 6);
assert(zen_get_products_actual_price(1) == ($argv[2] === 'Product' ? 7.5 : 10));
zen_update_products_price_sorter(1);
assert(str_contains(end($db->writes), "products_price_sorter = '10.0000'"));
$order = (object)['products'=>[['id'=>1,'qty'=>2,'price'=>10,'final_price'=>12,'tax_groups'=>['A'=>8]]],
    'info'=>['currency'=>'USD','currency_value'=>1,'total'=>25.92,'tax'=>1.92,'tax_groups'=>['A'=>1.92]]];
$module = $ot_gpu = new ot_gpu();
$module->process();
$module->process();
$scale = GroupPricingUnlimited::option('SURCHARGES') === 'Discount proportionally';
assert(abs($order->info['total'] - ($argv[2] === 'Checkout' ? ($scale ? 19.44 : 20.52) : 25.92)) < 0.00001);
assert(count($module->output) === (int)($argv[2] === 'Checkout'));
assert(count($module->keys()) === 12);
if ($argv[2] !== 'Off') {
    $option = [GroupPricingUnlimited::class, 'option'];
    assert((GroupPricingUnlimited::quote(3) !== null) === $forced);
    assert((GroupPricingUnlimited::quote(7) !== null) === ($option('SALE') === 'Group price'));
    assert((GroupPricingUnlimited::quote(5)['price'] ?? null) === ($option('FALLBACK') === 'Fixed prices with percentage fallback' ? 8.5 : null));
    assert((GroupPricingUnlimited::quote(8) !== null) === ($option('ATTRIBUTES') !== 'Exclude'));
    $quantityPrice = match ($option('QUANTITY')) {
        'Quantity price'=>null, 'Apply quantity discount to group price'=>6.0, default=>7.5,
    };
    assert((GroupPricingUnlimited::quote(6, 5)['price'] ?? null) === $quantityPrice);
    $products_id_current = 6;
    $quantityDiscounts = [['discounted_price'=>8]];
    $events->notify('NOTIFY_MAIN_TEMPLATE_VARS_EXTRA_PRODUCT_INFO');
    assert($quantityDiscounts[0]['discounted_price'] == ($argv[2] === 'Product' ? ($quantityPrice ?? 8) : 8));
    $attr = ['price_prefix'=>'+', 'options_values_price'=>4];
    $events->notify('NOTIFY_CART_ATTRIBUTES_PRICE_NEXT', 1, $attr);
    assert($attr['options_values_price'] == ($scale && $argv[2] === 'Product' ? 3 : 4));
    $nativeOnly = $option('QUANTITY') === 'Quantity price';
    foreach ([1,2] as $qty) {
        assert((GroupPricingUnlimited::quote(127, $qty) === null) === $nativeOnly);
        if ($nativeOnly) {
            assert(zen_get_products_base_price(127) == 15);
            $row = ['products_price'=>15,'products_discount_type'=>'1'];
            $events->notify('NOTIFY_CART_GET_PRODUCTS_NEXT', 127, $row);
            assert($row['products_price'] == 15 && $row['products_discount_type'] === '1');
        }
    }
    if ($option('ZERO_BASE') === 'Apply group percentage') {
        $attr = ['products_id'=>59,'products_attributes_id'=>15,'attributes_discounted'=>'1','price_prefix'=>'','options_values_price'=>539];
        $events->notify('NOTIFY_CART_ATTRIBUTES_PRICE_NEXT', 59, $attr);
        if ($argv[2] === 'Product') {
            assert(round($attr['options_values_price'], 2) === 291.64);
            assert(strip_tags(zen_get_products_display_price(59)) === '270.00');
        } else {
            assert($attr['options_values_price'] === 539);
            assert(abs(GroupPricingUnlimited::savings(['price'=>0,'final_price'=>300,'qty'=>1], GroupPricingUnlimited::quote(59)) - 30) < 0.00001);
        }
    } else {
        assert(GroupPricingUnlimited::quote(59) === null);
    }
    $_SESSION['cart'] = new class {
        function in_cart_mixed_discount_quantity($id) { return 0; }
        public $contents = [1=>['qty'=>2],4=>['qty'=>1]];
        function get_products() {
            global $order;
            return array_map(static fn($item) => $item + ['quantity'=>$item['qty'], 'tax_class_id'=>0], $order->products);
        }
        function gv_only() { return 0; }
    };
    $coupon = (new ReflectionClass(ot_coupon::class))->newInstanceWithoutConstructor();
    $coupon->include_tax = $coupon->include_shipping = 'false';
    $order->products = [
        ['id'=>1, 'qty'=>1, 'price'=>10, 'final_price'=>$argv[2] === 'Product' ? 7.5 : 10],
        ['id'=>4, 'qty'=>1, 'price'=>10, 'final_price'=>10],
    ];
    $order->info = ['total'=>17.5,'tax'=>0,'tax_groups'=>[],'shipping_cost'=>0];
    $base = $coupon->get_order_total(3);
    assert($base['orderTotal'] == ($option('COUPONS') === 'Allow' ? 17.5 : 10));
    $ot_gpu->output = [];
    foreach (['TITLE'=>'Group', 'DESCRIPTION'=>'Group', 'SORT_ORDER'=>290, 'INC_SHIPPING'=>'false',
        'INC_TAX'=>'false', 'CALC_TAX'=>'Standard', 'TAX_CLASS'=>0] as $key=>$value) {
        define('MODULE_ORDER_TOTAL_GROUP_PRICING_' . $key, $value);
    }
    require "$argv[1]/includes/modules/order_total/ot_group_pricing.php";
    $ot_group_pricing = new ot_group_pricing();
    $order->products = [
        ['id'=>1, 'qty'=>1, 'final_price'=>10], ['id'=>4, 'qty'=>1, 'final_price'=>10],
    ];
    $order->info = ['currency'=>'USD','currency_value'=>1,'shipping_cost'=>0,'shipping_tax'=>0,'total'=>20,'tax'=>0,'tax_groups'=>[]];
    $events->notify('NOTIFY_ORDER_TOTAL_PROCESS_STARTS', []);
    $ot_group_pricing->process();
    $events->notify('NOTIFY_ORDER_TOTAL_PROCESS_NEXT', ['class'=>'ot_group_pricing']);
    assert($order->info['total'] == ($option('STACK') === 'Allow stacking' ? 18 : 19));
    if ($option('COUPONS') !== 'Allow' && !$scale) {
        // Reproduce the same $70.95 eligible line in both of Melanie's carts.
        foreach (['PROCESS', 'PRE_CONFIRMATION_CHECK'] as $pass) {
            $checkout = $argv[2] === 'Checkout';
            $_SESSION['cart']->contents = [100=>['qty'=>1], 4=>['qty'=>1]];
            $order->products = [
                ['id'=>100,'qty'=>1,'price'=>$checkout ? 299.99 : 100,'final_price'=>$checkout ? 449.99 : 150],
                ['id'=>4,'qty'=>1,'price'=>64.95,'final_price'=>70.95],
            ];
            $order->info['total'] = $checkout ? 520.94 : 220.95;
            $ot_gpu->output = $ot_group_pricing->output = [];
            $events->notify("NOTIFY_ORDER_TOTAL_{$pass}_STARTS", []);
            $ot_gpu->process();
            $events->notify("NOTIFY_ORDER_TOTAL_{$pass}_NEXT", ['class'=>'ot_gpu']);
            $base = $coupon->get_order_total(3);
            assert(abs($base['orderTotal'] - 70.95) < 0.001);
            $discount = round($base['orderTotal'] * 0.55, 2);
            $order->info['total'] -= $discount;
            $events->notify("NOTIFY_ORDER_TOTAL_{$pass}_NEXT", ['class'=>'ot_coupon','ot_output'=>[['value'=>$discount]]]);
            $ot_group_pricing->process();
            $events->notify("NOTIFY_ORDER_TOTAL_{$pass}_NEXT", ['class'=>'ot_group_pricing']);
            assert($ot_group_pricing->deduction == 3.19);
            assert(abs($order->info['total'] - ($checkout ? 278.74 : 178.74)) < 0.001);
        }
    }
    if ($option('QUANTITY') === 'Lowest price') {
        $order->products = [['id'=>127,'qty'=>6,'price'=>13.95,'final_price'=>13.95]];
        $order->info['total'] = 83.70;
        $ot_gpu->output = $ot_group_pricing->output = [];
        $events->notify('NOTIFY_ORDER_TOTAL_PROCESS_STARTS', []);
        $ot_group_pricing->process();
        $events->notify('NOTIFY_ORDER_TOTAL_PROCESS_NEXT', ['class'=>'ot_group_pricing']);
        assert($ot_group_pricing->deduction == ($option('TIER_STACK') === 'Allow stacking' ? 8.37 : 0));
    }
}
if ($argc === 3) {
    require __DIR__ . '/tier-options.php';
}
echo basename($argv[1]) . " $argv[2] passed\n";
