<?php
if (PHP_SAPI !== 'cli' || ini_get('zend.assertions') != 1) {
    exit(1);
}
if (!isset($argv[2])) {
    require $argv[1] . '/includes/version.php';
} elseif ($argv[2] !== 'unknown') {
    [$major, $minor] = explode('.', $argv[2], 2);
    define('PROJECT_VERSION_MAJOR', $major);
    define('PROJECT_VERSION_MINOR', $minor);
}
$_SESSION['languages_code'] = 'en';
define('IS_ADMIN_FLAG', true);
define('DIR_FS_CATALOG', dirname(__DIR__) . '/');
define('DIR_WS_MODULES', 'includes/modules/');
define('DB_PREFIX', 'test_');
define('TABLE_CONFIGURATION', 'test_configuration');
define('MODULE_ORDER_TOTAL_TOTAL_SORT_ORDER', '999');
define('MODULE_ORDER_TOTAL_SUBTOTAL_SORT_ORDER', '100');
class queryFactory {
    public $config = [];
    public $modules = 'ot_subtotal.php;ot_total.php';
    function Execute($sql) {
        if (str_starts_with($sql, 'SELECT configuration_key')) {
            return array_values($this->config);
        }
        if (str_starts_with($sql, 'SELECT configuration_value')) {
            return (object)['EOF'=>false,'fields'=>['configuration_value'=>$this->modules]];
        }
        if (str_starts_with($sql, 'DELETE FROM test_configuration')) {
            $this->config = [];
            return;
        }
        assert(str_starts_with($sql, 'CREATE TABLE IF NOT EXISTS test_gpu_prices'));
    }
}
function zen_db_perform($table, $row, $action='insert', $where='') {
    global $db;
    assert($table === TABLE_CONFIGURATION);
    if ($action === 'update') {
        if (preg_match("/configuration_key = '(MODULE_ORDER_TOTAL_GPU_[A-Z]+)'/", $where, $match)) {
            $db->config[$match[1]] = $row + $db->config[$match[1]];
            return;
        }
        assert($where === "configuration_key = 'MODULE_ORDER_TOTAL_INSTALLED'");
        $db->modules = $row['configuration_value'];
    } else {
        assert(!isset($db->config[$row['configuration_key']]));
        $db->config[$row['configuration_key']] = $row;
    }
}
$db = new queryFactory();
class_alias(LayoutBoxStub::class, 'App\Models\LayoutBox');
class LayoutBoxStub {
    static function where(...$args) {return new self;}
    function update($data) {}
    function delete() {}
    function updatePluginDetailsByPrefix($key, $version) {}
    function deleteByPluginDetailsPrefix($key) {}
}
class_alias(LayoutBoxStub::class, 'Zencart\DbRepositories\LayoutBoxRepository');
function zen_update_modules_cache() {}
class FilesystemStub {}
class_alias(FilesystemStub::class, 'Illuminate\Filesystem\Filesystem');
foreach (['FileSystem','ResourceLoaders/ModuleFinder','PluginManager','PluginSupport/ScriptedInstallHelpers',
    'PluginSupport/PluginErrorContainer','PluginSupport/ScriptedInstaller','PluginSupport/ScriptedInstallerFactory'] as $name) {
    require "$argv[1]/includes/classes/$name.php";
}
$manager = new ReflectionClass(Zencart\PluginManager\PluginManager::class);
$method = $manager->getMethod('getPluginsFromFileSystem');
if (PHP_VERSION_ID < 80100) $method->setAccessible(true);
$plugins = $method->invoke($manager->newInstanceWithoutConstructor());
$key = 'GroupPricingUnlimited';
$version = 'v2.0.9';
assert($plugins[$key][$version]['pluginVersion'] === $version);
$finder = new Zencart\ResourceLoaders\ModuleFinder('order_total', new Zencart\FileSystem\FileSystem());
$modules = $finder->findFromFilesystem([['unique_key'=>$key, 'version'=>$version]]);
assert($modules['ot_gpu.php'] === "zc_plugins/$key/$version/catalog/includes/modules/order_total/");
$factory = new Zencart\PluginSupport\ScriptedInstallerFactory($db, $errors = new Zencart\PluginSupport\PluginErrorContainer());
if (getenv("GPU_UPGRADE")) require DIR_FS_CATALOG . "zc_plugins/$key/v2.0.8/catalog/includes/classes/GpuLanguage.php";
if (getenv("GPU_UPGRADE")) require DIR_FS_CATALOG . "zc_plugins/$key/v2.0.8/catalog/includes/classes/GpuSetup.php";
$installer = $factory->make(DIR_FS_CATALOG . "zc_plugins/$key/$version");
$installer->setVersionDetails(['pluginDir'=>DIR_FS_CATALOG . "zc_plugins/$key/$version", 'pluginKey'=>$key, 'version'=>$version, 'oldVersion'=>null]);
if (isset($argv[2]) || str_contains($argv[1], '2.2.0-alpha')) {
    assert($installer->doInstall() === false);
    assert($installer->doUpgrade('v2.0.6') === false);
    assert($errors->hasFriendlyErrors());
    assert(!$db->config && $db->modules === 'ot_subtotal.php;ot_total.php');
    assert($installer->doUninstall());
    echo "Unsupported version blocked, uninstall passed\n";
    exit;
}
assert($installer->doInstall());
assert(count($db->config) === 12 && $db->modules === 'ot_subtotal.php;ot_gpu.php;ot_total.php');
assert($db->config['MODULE_ORDER_TOTAL_GPU_STATUS']['configuration_value'] === 'Off');
$db->config['MODULE_ORDER_TOTAL_GPU_STATUS']['configuration_value'] = 'Product';
if (getenv('GPU_UPGRADE')) assert($installer->doUpgrade('v2.0.8'));
unset($db->config['MODULE_ORDER_TOTAL_GPU_ZERO_BASE'], $db->config['MODULE_ORDER_TOTAL_GPU_TIER_STACK']);
foreach (['Regular store pricing'=>'Fixed prices only', 'Group percentage'=>'Fixed prices with percentage fallback', 'Percentage only'=>'Percentage only'] as $old=>$expected) {
    $db->config['MODULE_ORDER_TOTAL_GPU_FALLBACK']['configuration_value'] = $old;
    assert($installer->doUpgrade('v2.0.2'));
    assert($db->config['MODULE_ORDER_TOTAL_GPU_FALLBACK']['configuration_value'] === $expected);
    assert(count($db->config) === 12);
}
assert($db->config['MODULE_ORDER_TOTAL_GPU_STATUS']['configuration_value'] === 'Product');
assert($installer->doUninstall());
assert(!$db->config && $db->modules === 'ot_subtotal.php;ot_total.php');
echo basename($argv[1]) . " Plugin Manager passed\n";
