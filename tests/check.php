<?php
// Run with php -d zend.assertions=1 tests/check.php /path/to/zen-cart Product
if (PHP_SAPI !== 'cli' || ini_get('zend.assertions') != 1) {
    exit(1);
}
define('IS_ADMIN_FLAG', true);
define('MODULE_ORDER_TOTAL_GPU_STATUS', $argv[2]);
define('DB_PREFIX', 'zc_');
define('TABLE_GROUP_PRICING', 'groups');
define('TABLE_CUSTOMERS', 'customers');
define('TABLE_PRODUCTS', 'products');
define('DISPLAY_PRICE_WITH_TAX', 'false');
define('DEFAULT_CURRENCY', 'USD');
foreach (['traits/Singleton', 'EventDto', 'traits/ObserverManager', 'traits/NotifierManager', 'class.base'] as $file) {
    require "$argv[1]/includes/classes/$file.php";
}
class Customer {
    static function isWholesaleCustomer() { return false; }
}
function zen_get_prid($id) { return (int)$id; }
function zen_round($n, $d) { return round($n, $d); }
define('TABLE_SPECIALS', 'specials');
define('TABLE_SALEMAKER_SALES', 'sales');
require "$argv[1]/includes/functions/functions_prices.php";
function zen_get_product_details($id) {
    return (object)['EOF'=>false, 'fields'=>[
        'products_price'=>'10.0000', 'products_price_w'=>'0', 'products_model'=>'TEST',
        'products_priced_by_attribute'=>'0', 'master_categories_id'=>5, 'product_is_free'=>'0',
    ]];
}
function zen_db_prepare_input($value) { return $value; }
$db = new class {
    public $writes = [];
    function Execute($sql) {
        if (str_contains($sql, 'FROM specials')) {
            return (object)['EOF'=>!str_contains($sql, 'products_id = 3'), 'fields'=>['specials_new_products_price'=>'6.0000']];
        }
        if (str_contains($sql, 'FROM sales')) {
            return (object)['EOF'=>true];
        }
        if (str_starts_with($sql, 'SELECT group_id')) {
            return [['group_id'=>1], ['group_id'=>2]];
        }
        if (!str_starts_with($sql, 'SELECT')) {
            $this->writes[] = $sql;
            return;
        }
        preg_match('/gpu.products_id = (\d+)/', $sql, $m);
        return (object)['EOF'=>$m[1] == 4, 'fields'=>['products_price'=>$m[1] == 2 ? '0.0000' : '7.5000']];
    }
};
$currencies = new class {
    function get_decimal_places($code) { return 2; }
    function format($n) { return number_format($n, 2); }
};
$zco_notifier = $events = new base();
$root = dirname(__DIR__) . '/catalog';
require "$root/YOUR_ADMIN/includes/classes/observers/auto.gpu_admin.php";
new zcObserverGpuAdmin();
$_POST = ['gpu_price_1'=>'0', 'gpu_price_2'=>''];
$events->notify('NOTIFY_MODULES_UPDATE_PRODUCT_END', ['products_id'=>1]);
assert(count($db->writes) === 2 && str_starts_with($db->writes[1], 'DELETE'));
foreach (require "$root/includes/languages/english/modules/order_total/lang.ot_gpu.php" as $key=>$value) {
    define($key, $value);
}
require "$root/includes/classes/observers/auto.group_pricing_unlimited.php";
require "$root/includes/modules/order_total/ot_gpu.php";
new zcObserverGroupPricingUnlimited();
assert(GroupPricingUnlimited::price(1) === null);
$_SESSION['customer_id'] = 8;
foreach ([1=>7.5, 2=>0, 3=>10, 4=>10] as $id=>$expected) {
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
assert(zen_get_products_actual_price(3) == 6);
assert(zen_get_products_actual_price(1) == ($argv[2] === 'Product' ? 7.5 : 10));
zen_update_products_price_sorter(1);
assert(str_contains(end($db->writes), "products_price_sorter = '10.0000'"));
$order = (object)['products'=>[['id'=>1,'qty'=>2,'price'=>10,'final_price'=>12,'tax_groups'=>['A'=>8]]],
    'info'=>['currency'=>'USD','currency_value'=>1,'total'=>25.92,'tax'=>1.92,'tax_groups'=>['A'=>1.92]]];
$module = new ot_gpu();
$module->process();
$module->process();
assert(abs($order->info['total'] - ($argv[2] === 'Checkout' ? 20.52 : 25.92)) < 0.00001);
assert(count($module->output) === (int)($argv[2] === 'Checkout'));
echo basename($argv[1]) . " $argv[2] passed\n";
