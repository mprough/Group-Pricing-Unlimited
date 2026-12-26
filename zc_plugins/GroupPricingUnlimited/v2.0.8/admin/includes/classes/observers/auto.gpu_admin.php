<?php
if (!defined('IS_ADMIN_FLAG') || !IS_ADMIN_FLAG) {
    exit;
}

if (!class_exists('GpuLanguage', false)) {
    require_once dirname(__DIR__, 4) . '/catalog/includes/classes/GpuLanguage.php';
}

class zcObserverGpuAdmin extends base
{
    public function __construct()
    {
        if (defined('MODULE_ORDER_TOTAL_GPU_STATUS')) {
            GpuLanguage::adminLabels();
            $this->attach($this, [
                'NOTIFY_ADMIN_PRODUCT_PRICE_EDIT_BELOW',
                'NOTIFY_MODULES_UPDATE_PRODUCT_END',
            ]);
        }
    }

    public function updateNotifyAdminProductPriceEditBelow(&$caller, $event, $product, &$fields)
    {
        global $db;
        $id = (int)$product->products_id;
        $groups = $db->Execute("SELECT g.group_id, g.group_name, p.products_price
            FROM " . TABLE_GROUP_PRICING . " g LEFT JOIN " . DB_PREFIX . "gpu_prices p
            ON p.group_id = g.group_id AND p.products_id = $id
            WHERE g.group_id > 0 ORDER BY g.group_name");
        foreach ($groups as $group) {
            $gid = (int)$group['group_id'];
            $name = 'gpu_price_' . $gid;
            $value = is_string($_POST[$name] ?? null) ? $_POST[$name] : ($group['products_price'] ?? '');
            $fields[] = [
                'label' => htmlspecialchars($group['group_name'], ENT_QUOTES, 'UTF-8') . ' (' . GpuLanguage::text('net') . ')',
                'fieldname' => $name,
                'input' => zen_draw_input_field($name, (string)$value,
                    'id="' . $name . '" min="0" max="99999999999.9999" step="0.0001" class="form-control" placeholder="' . GpuLanguage::text('placeholder') . '"', false, 'number'),
            ];
        }
    }

    public function updateNotifyModulesUpdateProductEnd(&$caller, $event, $data)
    {
        global $db, $messageStack;
        $id = (int)$data['products_id'];
        if ($id <= 0) {
            return;
        }
        $table = DB_PREFIX . 'gpu_prices';
        $changes = [];
        foreach ($db->Execute("SELECT group_id FROM " . TABLE_GROUP_PRICING . " WHERE group_id > 0") as $group) {
            $gid = (int)$group['group_id'];
            $key = 'gpu_price_' . $gid;
            if (!isset($_POST[$key])) {
                continue;
            }
            $value = $_POST[$key];
            if (!is_string($value) || ($value !== '' && !preg_match('/^[0-9]{1,11}(?:[.][0-9]{1,4})?$/D', $value))) {
                $messageStack->add_session(GpuLanguage::text('invalid'), 'error');
                return;
            }
            $changes[$gid] = $value;
        }
        foreach ($changes as $gid => $value) {
            if ($value === '') {
                $db->Execute("DELETE FROM $table WHERE products_id = $id AND group_id = $gid");
            } else {
                $db->Execute("INSERT INTO $table (products_id, group_id, products_price)
                    VALUES ($id, $gid, $value) ON DUPLICATE KEY UPDATE products_price = $value");
            }
        }
    }
}
