<?php
// Optional integration fixture. Only the disposable Actions database is used.
if (PHP_SAPI !== 'cli' || getenv('GITHUB_ACTIONS') !== 'true' || ini_get('zend.assertions') != 1) {
    exit(1);
}
require $argv[1] . '/includes/functions/database.php';
require $argv[1] . '/includes/classes/order.php';
define('SEND_EMAILS', 'false');
define('TABLE_ORDERS', 'orders');
define('TABLE_ORDERS_TOTAL', 'orders_total');
define('TABLE_ORDERS_STATUS_HISTORY', 'orders_status_history');
define('TABLE_CONFIGURATION', 'configuration');
define('MODULE_ORDER_TOTAL_TOTAL_SORT_ORDER', 999);
$_SESSION['customers_ip_address'] = $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SESSION['languages_code'] = 'en';

class queryFactoryResult extends ArrayIterator {
    public bool $EOF;
    public array $fields;
    public function __construct(array $rows) {
        parent::__construct($rows);
        $this->EOF = !$rows;
        $this->fields = $rows[0] ?? [];
    }
}
class GpuFixtureDb {
    public mysqli $conn;
    function __construct() {
        $this->conn = new mysqli('127.0.0.1', 'gpu_fixture', getenv('GPU_DB_PASSWORD'), 'gpu_ci');
        $this->conn->set_charset('utf8mb4');
    }
    function prepare_input($value) { return $this->conn->real_escape_string($value); }
    function insert_ID() { return $this->conn->insert_id; }
    function Execute($sql) {
        $r = $this->conn->query($sql);
        return new queryFactoryResult($r === true ? [] : $r->fetch_all(MYSQLI_ASSOC));
    }
}
$fixture = new GpuFixtureDb();
function saveFixtureOrder(array $info, array $rows, float $expected): void {
    global $fixture, $db;
    $pricingDb = $db;
    $db = $fixture;
    try {
        $record = (new ReflectionClass(order::class))->newInstanceWithoutConstructor();
        $record->customer = $record->billing = $record->delivery = [
            'firstname'=>'GPU', 'lastname'=>'Fixture', 'street_address'=>'Test', 'city'=>'Test',
            'company'=>'', 'suburb'=>'', 'state'=>'GA', 'postcode'=>'00000', 'telephone'=>'',
            'country'=>['title'=>'United States'], 'format_id'=>1, 'email_address'=>'gpu@example.invalid',
        ];
        $record->info = $info + ['payment_method'=>'Check', 'payment_module_code'=>'moneyorder',
            'shipping_method'=>'Flat', 'shipping_module_code'=>'flat_flat', 'coupon_code'=>'',
            'order_status'=>1, 'is_wholesale'=>0, 'comments'=>'Fixture'];
        $id = (int)$record->create($rows);
        assert($id > 0);
        $saved = $db->Execute("SELECT order_total FROM orders WHERE orders_id=$id");
        assert(abs((float)$saved->fields['order_total'] - $expected) < 0.0001);
        $titles = $db->Execute("SELECT title FROM orders_total WHERE orders_id=$id AND class='ot_gpu'");
        assert(count($titles) === count($rows));
        if ($rows) assert($titles->fields['title'] === "Remise d'équipe:");
    } finally {
        $db = $pricingDb;
    }
}
