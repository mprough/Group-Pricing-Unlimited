<?php
namespace ProWebs\Gpu\V209;
defined('IS_ADMIN_FLAG') || exit;

// The installer and storefront share one definition per release.
abstract class GpuConfig
{
    public const SETTINGS = [
        'STATUS' => ['Pricing mode', 'Off', ['Off', 'Product', 'Checkout'], 'Choose when group pricing applies.'],
        'SORT_ORDER' => ['Sort order', '180', [], 'After subtotal and before coupons, group discount and tax.'],
        'SPECIAL' => ['Specials', 'Lowest price', ['Group price', 'Special price', 'Lowest price'], 'When an active special applies.'],
        'SALE' => ['SaleMaker', 'Lowest price', ['Group price', 'Sale price', 'Lowest price'], 'When SaleMaker determines the promotional price.'],
        'QUANTITY' => ['Quantity discounts', 'Lowest price', ['Group price', 'Quantity price', 'Lowest price', 'Apply quantity discount to group price'], 'Quantity price uses native pricing from the first unit. Fixed tiers set an absolute price.'],
        'ATTRIBUTES' => ['Priced by attributes', 'Exclude', ['Exclude', 'Apply group pricing to base price'], 'Change the product base only.'],
        'SURCHARGES' => ['Attribute surcharges', 'Preserve', ['Preserve', 'Discount proportionally'], 'Scale positive option charges by the group to regular price ratio.'],
        'COUPONS' => ['Coupons', 'Allow', ['Allow', 'Exclude group-priced products'], 'Restrict native discount coupons to other products.'],
        'STACK' => ['Standard group discount', 'Prevent stacking', ['Allow stacking', 'Prevent stacking'], 'Control additional native Group Discount on group-priced lines.'],
        'FALLBACK' => ['Group pricing priority', 'Fixed prices only', ['Fixed prices only', 'Fixed prices with percentage fallback', 'Percentage only'], 'Percentage only ignores saved fixed prices without deleting them.'],
        'ZERO_BASE' => ['Zero-base attribute pricing', 'Off', ['Off', 'Apply group percentage'], 'When priced by attributes is enabled, discount recurring option prices on zero-base products, including active promotions.'],
        'TIER_STACK' => ['Standard discount on quantity prices', 'Prevent stacking', ['Prevent stacking', 'Allow stacking'], 'When a native quantity tier wins, allow or prevent an additional standard Group Discount.'],
    ];

    public static function option(string $key): string
    {
        $name = 'MODULE_ORDER_TOTAL_GPU_' . $key;
        $value = defined($name) ? constant($name) : self::SETTINGS[$key][1];
        return $key === 'FALLBACK' ? self::priority($value) : $value;
    }

    public static function priority(string $value): string
    {
        return match ($value) {
            'Regular store pricing' => 'Fixed prices only',
            'Group percentage' => 'Fixed prices with percentage fallback',
            default => $value,
        };
    }
}
