<?php
if (PHP_SAPI !== 'cli' || getenv('GITHUB_ACTIONS') !== 'true') exit(1);
define('IS_ADMIN_FLAG',true);
define('DB_PREFIX','');
define('DIR_WS_INCLUDES',getcwd().'/../opc/YOUR_ADMIN/includes/');
define('TEXT_OPC_INSTALLED','Installed');
define('TEXT_OPC_UPDATED','Updated');
foreach (['configuration','configuration_group','customers','customers_info','orders','address_book'] as $name) define('TABLE_'.strtoupper($name),$name);
$cn = new mysqli('127.0.0.1','gpu_fixture',getenv('GPU_DB_PASSWORD'),'gpu_ci');
$cn->set_charset('utf8mb4');
$cn->query("SET SESSION sql_mode=''");
class queryFactoryResult extends ArrayIterator {
    public bool $EOF;
    public array $fields;
    function __construct($rows) {
        parent::__construct($rows);
        $this->fields=$rows[0]??[];
        $this->EOF=!$rows;
    }
}
$db=new class {
    function Execute($sql) {
        global $cn;
        $res=$cn->query($sql);
        return new queryFactoryResult($res===true?[]:$res->fetch_all(MYSQLI_ASSOC));
    }
    function insert_ID(){global $cn; return $cn->insert_id;}
    function prepare_input($s){global $cn;return $cn->real_escape_string($s);}
};
require 'includes/functions/database.php';
function zen_config($key,$fallback=null){global $db;return defined($key)?constant($key):($db->Execute("SELECT configuration_value FROM configuration WHERE configuration_key='$key'")->fields['configuration_value']??$fallback);}
function zen_page_key_exists($key){return true;}
function zen_is_superuser(){return true;}
function zen_register_admin_page(...$args){}
$sniffer=new class {function field_exists($table,$field){global $db;return !$db->Execute("SHOW COLUMNS FROM $table LIKE '$field'")->EOF;}};
$messageStack=new class {function add(...$args){} function add_session(...$args){}};
$_SESSION['admin_id']=1;
require DIR_WS_INCLUDES.'init_includes/init_checkout_one.php';
$dir='../bs/YOUR_ADMIN/includes/init_includes/';
$cgi=998;
define('ZCA_BOOTSTRAP_CURRENT_VERSION','3.8.1');
require $dir.'init_zca_bootstrap_template_admin_install.php';
require $dir.'init_zca_bootstrap_template_admin_update.php';
require 'zc_plugins/GroupPricingUnlimited/v2.0.9/catalog/includes/classes/GpuSetup.php';
ProWebs\Gpu\V209\GpuSetup::install();
$cn->query("INSERT INTO plugin_control(unique_key,name,status,author,version,zc_versions,managed,infs) VALUES ('GroupPricingUnlimited','Group Pricing Unlimited',1,'PRO-Webs','v2.0.9','',1,1)");
$cn->query("INSERT INTO group_pricing(group_id,group_name,group_percentage) VALUES(900,'Browser',0)");
$cn->query("UPDATE products SET products_price=100,products_tax_class_id=0,products_quantity=500,products_status=1,products_priced_by_attribute=0,products_discount_type=0,products_virtual=0,products_weight=1 WHERE products_id=2");
foreach(['specials','products_attributes','products_discount_quantity'] as $table) $cn->query("DELETE FROM $table WHERE products_id=2");
$cn->query("INSERT INTO gpu_prices VALUES(2,900,71)");
foreach(['member','control'] as $name) {
    zen_db_perform('customers',['customers_firstname'=>'Test','customers_lastname'=>'Buyer','customers_email_address'=>"$name@example.com",'customers_password'=>password_hash('Sample-Test-739!',PASSWORD_DEFAULT),'customers_group_pricing'=>$name==='member'?900:0,'customers_telephone'=>'4045550123','customers_email_format'=>'HTML']);
    $id=$cn->insert_id;
    zen_db_perform('customers_info',['customers_info_id'=>$id,'customers_info_date_account_created'=>'now()']);
    zen_db_perform('address_book',['customers_id'=>$id,'entry_firstname'=>'Test','entry_lastname'=>'Buyer','entry_street_address'=>'123 Sample Street','entry_city'=>'Atlanta','entry_postcode'=>'30303','entry_country_id'=>223,'entry_zone_id'=>18]);
    $cn->query("UPDATE customers SET customers_default_address_id=".$cn->insert_id." WHERE customers_id=$id");
}
foreach (['STORE_COUNTRY'=>223,'STORE_ZONE'=>18,'ACCOUNT_GENDER'=>'false','ACCOUNT_DOB'=>'false','CUSTOMERS_APPROVAL'=>'0','SEND_EMAILS'=>'true','EMAIL_USE_HTML'=>'true','EMAIL_TRANSPORT'=>'PHP','EMAIL_FROM'=>'store@example.com','STORE_OWNER_EMAIL_ADDRESS'=>'store@example.com','EMAIL_USE_DNS'=>'false','MODULE_SHIPPING_INSTALLED'=>'flat.php','MODULE_PAYMENT_INSTALLED'=>'moneyorder.php','MODULE_ORDER_TOTAL_INSTALLED'=>'ot_subtotal.php;ot_shipping.php;ot_gpu.php;ot_tax.php;ot_total.php','MODULE_ORDER_TOTAL_GPU_STATUS'=>'Product','MODULE_SHIPPING_FLAT_STATUS'=>'True','CHECKOUT_ONE_ENABLED'=>'false','CHECKOUT_ONE_ENABLE_GUEST'=>'true','CHECKOUT_ONE_PAYMENTS_DISALLOWED_FOR_GUEST'=>'','CHECKOUT_ONE_CONFIRMATION_REQUIRED'=>'moneyorder','CHECKOUT_ONE_GUEST_EMAIL_CONFIRMATION'=>'false','CHECKOUT_ONE_MODULE_VERSION'=>CHECKOUT_ONE_CURRENT_VERSION,'DISPLAY_CONDITIONS_ON_CHECKOUT'=>'false','SESSION_FORCE_COOKIE_USE'=>'False','STORE_STATUS'=>'0'] as $key=>$value) {
    $cn->query("UPDATE configuration SET configuration_value='$value' WHERE configuration_key='$key'");
}
$cfg=['HTTP_SERVER'=>'http://127.0.0.1:8098','HTTPS_SERVER'=>'http://127.0.0.1:8098','ENABLE_SSL'=>'false','DIR_WS_CATALOG'=>'/','DIR_WS_HTTPS_CATALOG'=>'/','DIR_FS_CATALOG'=>getcwd().'/','DB_TYPE'=>'mysql','DB_SERVER'=>'127.0.0.1','DB_SERVER_USERNAME'=>'gpu_fixture','DB_SERVER_PASSWORD'=>getenv('GPU_DB_PASSWORD'),'DB_DATABASE'=>'gpu_ci','DB_PREFIX'=>'','DB_CHARSET'=>'utf8mb4','SQL_CACHE_METHOD'=>'none','SESSION_STORAGE'=>'db'];
$file="<?php\n";
foreach($cfg as $k=>$v)$file.="define('$k',".var_export($v,true).");\n";
file_put_contents('includes/configure.php',$file);
chmod('includes/configure.php',0444);
echo "Fixture ready\n";
