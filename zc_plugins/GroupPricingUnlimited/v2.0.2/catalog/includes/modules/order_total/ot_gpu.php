<?php
if (!defined('IS_ADMIN_FLAG')) {
    exit;
}
require_once dirname(__DIR__, 2) . '/classes/GpuSetup.php';

class ot_gpu
{
    public $code = 'ot_gpu';
    public $title = MODULE_ORDER_TOTAL_GPU_TITLE;
    public $description = MODULE_ORDER_TOTAL_GPU_DESCRIPTION;
    public $enabled;
    public $sort_order;
    public $output = [];
    public $credit_class = false;

    public function __construct()
    {
        $this->enabled = in_array(GroupPricingUnlimited::mode(), ['Product', 'Checkout'], true);
        $this->sort_order = defined('MODULE_ORDER_TOTAL_GPU_SORT_ORDER') ? MODULE_ORDER_TOTAL_GPU_SORT_ORDER : null;
    }

    public function process()
    {
        global $order, $currencies;
        if (GroupPricingUnlimited::mode() !== 'Checkout' || $this->output) {
            return;
        }
        $net = 0;
        $taxSavings = [];
        foreach ($order->products as $item) {
            $quote = GroupPricingUnlimited::quote(zen_get_prid($item['id']), $item['qty']);
            if ($quote === null) {
                continue;
            }
            $saving = GroupPricingUnlimited::savings($item, $quote);
            $net += $saving;
            foreach ($item['tax_groups'] ?? [] as $label => $rate) {
                $taxSavings[$label] = ($taxSavings[$label] ?? 0) + $saving * $rate / 100;
            }
        }
        $net = zen_round($net, $currencies->get_decimal_places(DEFAULT_CURRENCY));
        if ($net <= 0) {
            return;
        }
        $info = &$order->info;
        foreach ($taxSavings as $label => $amount) {
            $taxSavings[$label] = max(0, min($info['tax_groups'][$label] ?? 0,
                zen_round($amount, $currencies->get_decimal_places(DEFAULT_CURRENCY))));
        }
        $tax = array_sum($taxSavings);
        $gross = $net + $tax;
        if ($gross > $info['total'] + 0.00001 || $tax > $info['tax'] + 0.00001) {
            return;
        }
        foreach ($taxSavings as $label => $amount) {
            if ($amount > 0) {
                $info['tax_groups'][$label] -= $amount;
            }
        }
        $info['tax'] = max(0, $info['tax'] - $tax);
        $info['total'] = max(0, $info['total'] - $gross);
        $display = DISPLAY_PRICE_WITH_TAX === 'true' ? $gross : $net;
        $this->output[] = ['title' => $this->title . ':', 'text' => '-' . $currencies->format($display, true, $info["currency"], $info["currency_value"]), 'value' => $display];
    }

    public function check()
    {
        global $db;
        return $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION .
            " WHERE configuration_key = 'MODULE_ORDER_TOTAL_GPU_STATUS'")->RecordCount();
    }

    public function keys()
    {
        return GpuSetup::keys();
    }

    public function install()
    {
        GpuSetup::install();
    }

    public function remove()
    {
        GpuSetup::remove();
    }
}
