<?php
if (!defined('IS_ADMIN_FLAG')) {
    exit;
}
if (!class_exists('GroupPricingUnlimited', false)) {
    require_once __DIR__ . '/GroupPricingUnlimited.php';
}

final class GpuSetup
{
    public static function keys()
    {
        return array_map(static fn($key) => 'MODULE_ORDER_TOTAL_GPU_' . $key, array_keys(GroupPricingUnlimited::SETTINGS));
    }

    public static function install()
    {
        global $db;
        $db->Execute("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "gpu_prices (
            products_id INT NOT NULL, group_id INT NOT NULL,
            products_price DECIMAL(15,4) NOT NULL,
            PRIMARY KEY (products_id, group_id)
        ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $existing = $db->Execute("SELECT configuration_key, configuration_value FROM " . TABLE_CONFIGURATION .
            " WHERE configuration_key IN ('" . implode("','", self::keys()) . "')");
        $installed = [];
        foreach ($existing as $row) {
            $installed[$row['configuration_key']] = $row['configuration_value'];
        }
        $index = 0;
        foreach (GroupPricingUnlimited::SETTINGS as [$title, $value, $choices, $description]) {
            $key = self::keys()[$index++];
            $selector = $choices ? "zen_cfg_select_option(['" . implode("','", $choices) . "'], " : '';
            if (array_key_exists($key, $installed)) {
                if (in_array($key, ['MODULE_ORDER_TOTAL_GPU_FALLBACK', 'MODULE_ORDER_TOTAL_GPU_QUANTITY'], true)) {
                    $saved = $installed[$key];
                    zen_db_perform(TABLE_CONFIGURATION, [
                        'configuration_title' => $title, 'configuration_description' => $description,
                        'set_function' => $selector,
                        'configuration_value' => $key === 'MODULE_ORDER_TOTAL_GPU_FALLBACK' ? GroupPricingUnlimited::priority($saved) : $saved,
                    ], 'update', "configuration_key = '$key'");
                }
                continue;
            }
            zen_db_perform(TABLE_CONFIGURATION, [
                'configuration_title' => $title, 'configuration_key' => $key,
                'configuration_value' => $value, 'configuration_description' => $description,
                'configuration_group_id' => 6, 'sort_order' => $index,
                'set_function' => $selector, 'date_added' => 'now()',
            ]);
        }
        self::registerModule(true);
    }

    // Keep other modules in their current order. Zen Cart re-sorts the list
    // when the merchant edits the order-total settings.
    private static function registerModule(bool $add): void
    {
        global $db;
        $where = "configuration_key = 'MODULE_ORDER_TOTAL_INSTALLED'";
        $row = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION . " WHERE $where");
        if ($row->EOF) {
            return;
        }
        $current = $row->fields['configuration_value'];
        $modules = array_values(array_diff(explode(';', $current), ['', 'ot_gpu.php']));
        if ($add) {
            $position = count($modules);
            $sort = (int)GroupPricingUnlimited::option('SORT_ORDER');
            foreach ($modules as $i => $module) {
                $constant = 'MODULE_ORDER_TOTAL_' . strtoupper(substr($module, 3, -4)) . '_SORT_ORDER';
                if (defined($constant) && (int)constant($constant) > $sort) {
                    $position = $i;
                    break;
                }
            }
            array_splice($modules, $position, 0, ['ot_gpu.php']);
        }
        $updated = implode(';', $modules);
        if ($current !== $updated) {
            zen_db_perform(TABLE_CONFIGURATION, ['configuration_value' => $updated], 'update', $where);
        }
    }

    public static function remove()
    {
        global $db;
        self::registerModule(false);
        $db->Execute("DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_key IN ('" .
            implode("','", self::keys()) . "')");
    }
}
