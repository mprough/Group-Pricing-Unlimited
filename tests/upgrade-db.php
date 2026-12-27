<?php
if (PHP_SAPI !== 'cli' || getenv('GITHUB_ACTIONS') !== 'true') exit(1);
define('IS_ADMIN_FLAG', true);
define('DB_PREFIX', 'zc_');
foreach (['traits/Singleton','EventDto','traits/ObserverManager','traits/NotifierManager','class.base'] as $file) {
    require "$argv[1]/includes/classes/$file.php";
}
require __DIR__ . '/save-order.php';
$db = $fixture;
$db->Execute("INSERT INTO configuration (configuration_key,configuration_value,configuration_title,configuration_description)
    VALUES ('MODULE_ORDER_TOTAL_INSTALLED','ot_subtotal.php;ot_total.php','Modules','Test')");
require 'zc_plugins/GroupPricingUnlimited/v2.0.8/catalog/includes/classes/GpuSetup.php';
GpuSetup::install();
$db->Execute("UPDATE configuration SET configuration_value='Product' WHERE configuration_key='MODULE_ORDER_TOTAL_GPU_STATUS'");
$db->Execute("INSERT INTO zc_gpu_prices VALUES (209,1,71)");
require 'zc_plugins/GroupPricingUnlimited/v2.0.9/catalog/includes/classes/GpuSetup.php';
for ($i=0; $i<2; $i++) {
    ProWebs\Gpu\V209\GpuSetup::install();
    assert(count($db->Execute("SELECT * FROM configuration")) === 13);
    assert($db->Execute("SELECT configuration_value FROM configuration WHERE configuration_key='MODULE_ORDER_TOTAL_GPU_STATUS'")->fields['configuration_value'] === 'Product');
    assert($db->Execute("SELECT configuration_value FROM configuration WHERE configuration_key='MODULE_ORDER_TOTAL_INSTALLED'")->fields['configuration_value'] === 'ot_subtotal.php;ot_gpu.php;ot_total.php');
}
ProWebs\Gpu\V209\GpuSetup::remove();
assert(count($db->Execute('SELECT * FROM configuration')) === 1);
assert((float)$db->Execute('SELECT products_price FROM zc_gpu_prices')->fields['products_price'] === 71.0);
$db->Execute('DROP TABLE zc_gpu_prices');
echo "Database upgrade and uninstall passed\n";
