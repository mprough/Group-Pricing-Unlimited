<?php
use ProWebs\Gpu\V209\GpuSetup;
if (!defined('IS_ADMIN_FLAG')) {
    exit;
}
if (!class_exists(GpuSetup::class, false)) {
    require_once dirname(__DIR__, 2) . '/classes/GpuSetup.php';
}

if (!class_exists('GpuLanguage', false)) {
    require_once dirname(__DIR__, 2) . '/classes/GpuLanguage.php';
}

class ot_gpu
{
    public $code = 'ot_gpu';
    public $title;
    public $description;
    public $enabled;
    public $sort_order;
    public $output = [];
    public $credit_class = false;

    public function __construct()
    {
        $this->title = defined('MODULE_ORDER_TOTAL_GPU_TITLE') ? MODULE_ORDER_TOTAL_GPU_TITLE : GpuLanguage::text('title');
        $this->description = defined('MODULE_ORDER_TOTAL_GPU_DESCRIPTION') ? MODULE_ORDER_TOTAL_GPU_DESCRIPTION : GpuLanguage::text('description');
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
            $quote = GroupPricingUnlimited::lineQuote($item['id'], $item['qty']);
            if ($quote === null) {
                continue;
            }
            $saving = GroupPricingUnlimited::savings($item, $quote);
            $net += $saving;
            foreach ($item['tax_groups'] ?? [] as $label => $rate) {
                $taxSavings[$label] = ($taxSavings[$label] ?? 0) + $saving * $rate / 100;
            }
        }
        // Round the two subtotals before taking the difference. Rounding the
        // saving alone can shift a fractional option price by one cent.
        $places = $currencies->get_decimal_places(DEFAULT_CURRENCY);
        $subtotal = (float) ($order->info["subtotal"] ?? 0);
        $net = zen_round(zen_round($subtotal, $places) - zen_round($subtotal - $net, $places), $places);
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
