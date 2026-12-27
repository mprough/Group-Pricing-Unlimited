# Group Pricing Unlimited

PRO-Webs, Inc. | v2.0.9 | Zen Cart 2.1.0, 2.1.1, 2.2.1, 2.2.2 and 2.2.3

[Zen Cart Plugins Library](https://www.zen-cart.com/plugins/group-pricing-unlimited-vb2154) | [Support thread 207591](https://www.zen-cart.com/threads/207591)

Set a fixed net price per product for each Zen Cart customer pricing group. Customers keep their existing group assignment. There is no hard-coded group count. The product editor saves these prices with the product, including after preview. No core files or templates are replaced.

## Compatibility

Use the PHP versions supported by your Zen Cart release. The manifest lists 2.1.0, 2.1.1, 2.2.1, 2.2.2 and 2.2.3. See tests/v2.0.9.md in the repository for the matrix and limitations. Verify your payment, tax and checkout configuration on a staging store before going live.

## Upgrade from v2.0.2, v2.0.3, v2.0.4, v2.0.5, v2.0.6, v2.0.7 or v2.0.8

Back up the store and database. Upload the new zc_plugins/GroupPricingUnlimited/v2.0.9 folder alongside your installed version. In Modules > Plugin Manager, select Group Pricing Unlimited and upgrade to v2.0.9. Leave the old version in place during the upgrade. No uninstall, manual SQL or order-total reinstall is needed.

Open Modules > Order Total > Group Pricing Unlimited and check the 12 settings. Regular store pricing migrates to Fixed prices only. Group percentage migrates to Fixed prices with percentage fallback. Existing product prices and other choices are preserved. Zero-base attribute pricing starts Off. The new standard discount setting for winning quantity tiers starts at Prevent stacking.

## Changes in v2.0.9

- The installer now reads its own version of the settings even when an older admin observer has loaded. Upgrading keeps all twelve settings and existing group prices.
- Product mode compares the starting combination of selectable options with the cart price. Required radio and drop-down options can affect the starting amount even when excluded from the native base price.
- Quantity table columns use their own quantities. A product page can show the active cart tier without changing the first column.
- With Lowest price and Preserve, a weaker retail percentage tier keeps the better SaleMaker rate on eligible surcharges. An explicit Group price or Quantity price selection still takes precedence.
- Keep apostrophes and quotation marks readable in translated order-total titles. Explicit guest checkout sessions do not receive group prices.

## Changes in v2.0.8

- Product mode uses the same deduction calculation for the starting price, quantity table and cart. A $10 base with a $20 deduction displays $0. With a $71 base and the same deduction, Lowest price displays $20 when Zen Cart charges $20, then $51 at a break where the native choice costs $82.

- With Lowest price, compare the full selected line even below the first quantity break. A $71 group price plus a $40 option keeps the native $100 when that is cheaper than $111.
- Apply each minus option at its own amount on the group line and cap combined deductions at the available price. With a $71 base and a $20 deduction, the group calculation gives $51. If Zen Cart charges $20, Lowest price keeps $20. Forced Group price uses $51.
- Prevent duplicate class declarations when upgrading with the previous admin observer loaded.

These changes leave Zen Cart's own pricing for shoppers outside the group unchanged. Check native prices before enabling attribute pricing. Zen Cart can omit a surcharge or deduct more than the option amount on quantity-discounted products.

## Changes in v2.0.7

- Plugin Manager now checks the Zen Cart version against the manifest before installing or upgrading. Uninstall remains available on other versions. Added optional permanent cleanup instructions.
- Fixed group pricing on products priced by attributes when a fixed or amount-off quantity tier applies. With Lowest price and Preserve, a $71 group base plus a $40 option stays $111 when the regular tier is $130. A 10% retail tier discounts the option to $36, giving $107.
- Product mode compares the full starting price, including required paid options, with specials and each quantity break. A $50 special stays visible when the group price is $71.
- Checkout mode calculates savings from rounded subtotals so fractional option prices agree to the cent.
- Added shared translations and removed the 2.2.0 compatibility entry.

## Upgrade-safe translations

Save a UTF-8 PHP file under `zc_plugins/GroupPricingUnlimited/languages/` using the Zen Cart language directory name, for example `french.php`. This shared directory is beside the version folders. Keep it when upgrading or removing old versions. Back it up with the store. If you customized an older version's language files, transfer your strings here once.

```php
<?php
return [
    'title' => 'Tarif de groupe',
    'title_STATUS' => 'Mode de tarification',
    'description_STATUS' => 'Choisissez le mode de tarification.',
];
```

Use plain text. Omitted or blank entries use English. The version's languages/english.php lists the module and editor keys. For each suffix in catalog/includes/classes/GroupPricingUnlimited.php under SETTINGS, add title_SUFFIX and description_SUFFIX as needed. Leave stored option values in English.

## Changes in v2.0.6

- With Priced by attributes enabled, Lowest price compares the selected options and base together. A free option no longer deducts the base special twice. Both modes keep the native line when it costs less.
- Quantity tiers are considered for products priced by attributes. Checkout deducts only the difference from the native price.
- Updated the support link to Group Pricing Unlimited thread 207591.

## Changes in v2.0.5

- Product mode keeps the native option discount when a lower group base wins at a quantity break with Lowest price and Preserve selected.
- Added pricing tests below, at and above the quantity break for both discountable and full-price options.
- Documented how the choice of pricing mode affects options on special.

## Changes in v2.0.4

- Returning to the product editor with an invalid list in a group price field now restores the saved value. Blank and zero remain distinct.
- With Lowest price and Preserve, positive options marked for discount retain their Zen Cart promotion when the group base wins. For a $100 product on special at $80 with a $40 discountable option, the regular customer pays $112. A group with a $79 base pays $111 in either mode before shipping and tax.
- Set the Zen Cart Library ID to 2154 and added Zen Cart 2.1.1 to the manifest.

## Changes in v2.0.3

- Switch between fixed prices, percentage fallback and a temporary percentage override without editing products.
- Use native quantity prices from the first unit when Quantity price is selected.
- Apply the standard Group Discount to the eligible value remaining after coupons in Product and Checkout modes.
- Control standard discount stacking when the native tier wins. Optionally apply the group percentage to products priced entirely by attributes.

## Installation

1. Back up the files and database. If you installed an earlier version, follow the appropriate upgrade section below first.
2. Upload only the v2.0.9 folder under zc_plugins/GroupPricingUnlimited/ to the same path in the store root. In the distribution ZIP, start inside files/. The manifest belongs at zc_plugins/GroupPricingUnlimited/v2.0.9/manifest.php. Keep the internal admin folder name unchanged.
3. In Admin > Modules > Plugin Manager, select Group Pricing Unlimited and install v2.0.9. Enable it if needed. This creates the prefixed gpu_prices table, registers the order total and adds all twelve settings. Pricing starts Off. No separate order-total installation is required.
4. Under Customers > Group Pricing, create or select groups and assign customers in Customers. Enter the group percentage if you want percentage fallback. The native Group Discount module is optional.
5. Edit a standard product. Enter each group's price before tax in the store's default currency, with up to four decimal places. Blank removes the override. Zero explicitly makes the base price free. Save and reopen the product to verify.
6. In Modules > Order Total > Group Pricing Unlimited, select Product or Checkout. Use a unique sort order after subtotal and before coupons, Group Discount and tax. The default is 180.

## How the modes work

- Off keeps the editor available and leaves storefront prices alone.
- Product replaces the base price on pages using Zen Cart's price functions and in the cart. No extra discount line appears. Price sorting remains based on catalog prices.
- Checkout deducts the savings on a separate order-total line. Two $10 products with a $7.50 group price save $5 plus the applicable tax reduction. Shipping is excluded. Shipping thresholds may differ between modes.

### Comparing modes on products with options

For a $100 product on special at $80, a $40 option marked for discount costs $32. At three units with a further 10% quantity discount on the special, the native base becomes $72. With a $71 group price and the default settings, Product mode shows $103 per unit. Checkout mode shows $104 per unit and deducts $3 on the order. Both give $309 before shipping and tax, compared with $312 without a group.

The two modes can produce different totals if you force **Specials** to **Group price** or set **Attribute surcharges** to **Discount proportionally**. Product mode prices the option as the cart builds each line. Checkout mode calculates savings from the net option charge already on the line. Check both totals with your own options before switching modes. Start with **Lowest price** and **Preserve** to retain the native option discount.

For example, with a single unit, a $100 regular base, an $80 special, a $79 group price and a $40 discountable option, the non-group price is $112. These totals exclude shipping and tax.

| Specials | Attribute surcharges | Product mode | Checkout mode |
| --- | --- | ---: | ---: |
| Lowest price | Preserve | $111.00 | $111.00 |
| Group price | Preserve | $119.00 | $111.00 |
| Lowest price | Discount proportionally | $110.60 | $104.28 |

Forcing Group price can therefore make a group member pay more than a non-group customer.

## Pricing options

Under Modules > Order Total > Group Pricing Unlimited, choose Edit.

| Setting | Default | Other choices |
| --- | --- | --- |
| Specials | Lowest price | Group price or Special price |
| SaleMaker | Lowest price | Group price or Sale price |
| Quantity discounts | Lowest price | Group price, Quantity price or Apply quantity discount to group price |
| Priced by attributes | Exclude | Apply group pricing to base price |
| Attribute surcharges | Preserve | Discount proportionally |
| Coupons | Allow | Exclude group-priced products |
| Standard group discount | Prevent stacking | Allow stacking |
| Group pricing priority | Fixed prices only | Fixed prices with percentage fallback or Percentage only |
| Zero-base attribute pricing | Off | Apply group percentage |
| Standard discount on quantity prices | Prevent stacking | Allow stacking |

For a group with 15% fallback, a $100 product without a fixed price costs $85. A fixed price of $72 replaces the percentage calculation. With percentage fallback enabled, blank restores fallback and explicit zero remains zero. Percentage only ignores all saved fixed prices, even a saved zero. Switch back to restore them. A missing or invalid group percentage leaves store pricing in effect. Only reductions below the regular base qualify. Wholesale customers, guests, free products, call-for-price products and GIFT models retain native pricing.

Zen Cart resolves concurrent promotions first. If the resulting price equals the special, the Specials setting governs. Otherwise SaleMaker governs. Lowest price leaves a tie with Zen Cart. Forcing Group price can override a cheaper promotion. In Checkout mode the store then shows the regular price before the group deduction to avoid a surcharge at checkout.

On quantity-priced products the qualifying tier takes precedence over the promotion rule. Quantity price uses native prices from unit one, including the quantity table and cart. Other modes use the promotion rule below the first break. When a native tier wins on a product with a qualifying group price, Standard discount on quantity prices controls the additional native Group Discount independently of the group-price stacking setting. Applying a quantity discount to a $75 group price gives $60 for a 20% tier or $70 for a $5 reduction. An absolute tier sets its own price. The standard product page shows the tier prices. Check custom quantity tables separately.

For products priced by attributes the group price replaces the raw product base. Positive option charges can keep their price or use the ratio of group price to regular base. For example, $75 on a $100 base scales a $12 option to $9. Checkout applies this ratio to the net positive recurring option amount. One-time charges are excluded. Test combinations of negative, factor-based and discounted options on your store.

With **Apply group pricing to base price**, **Lowest price** and **Preserve**, a $100 product on special for $80 with a $71 group price and a free option costs $71. If every option costs $40 and the special covers the entire combination, the $80 native price wins. Test both your cheapest option and a higher-priced choice at each quantity break.

Other settings can intentionally override cheaper promotions. On ordinary products with price factors, Product mode can calculate the factor using the group base while Checkout uses the original base. For example, a $100 base, $71 group price, 10% tier from three units, $40 option and 0.5 factor can produce $146.50 versus $161 per unit. Check both modes before selecting one.

For products with a zero base and Priced by Attributes set to Yes, enable Apply group pricing to base price and set Zero-base attribute pricing to Apply group percentage. This independent opt-in applies the group percentage to positive recurring option prices after native specials or sales. It does not require a fixed price. Checkout mode discounts the net recurring line amount. Leave Off to keep native pricing.

Coupon exclusion follows Zen Cart's product ID checks, so variants of a group-priced product share the restriction. Native coupon restrictions still apply. Prevent stacking reserves the native Group Discount for the remaining eligible share of the order after coupon deductions. The coupon is allocated only across qualifying merchandise. Set the module sort order so Group Pricing Unlimited runs before Discount Coupon, then Group Discount. Allow stacking deliberately permits a second percentage reduction, including on percentage fallback. To use only this plugin's rules, leave the separate native Group Discount module uninstalled.

## Updating from a loose-file 2.0.0 or 2.0.1 test installation

Skip this section if you only downloaded the earlier ZIP. On a staging copy, note your mode and sort order and set pricing Off before removing the old files. Leave the price table and settings in place. Remove only the following five files from the previous build before enabling the encapsulated version. Duplicate observers can cause fatal errors.

- admin/includes/classes/observers/auto.gpu_admin.php (use your actual admin directory)
- includes/classes/GroupPricingUnlimited.php
- includes/classes/observers/auto.group_pricing_unlimited.php
- includes/modules/order_total/ot_gpu.php
- includes/languages/english/modules/order_total/lang.ot_gpu.php

Follow the Plugin Manager installation steps above. Existing settings are preserved and missing keys are added. Verify your sort order and restore the desired pricing mode. No legacy SQL import is needed.

## Upgrading from the 2017 module

Disable the old module and remove its order total while the old files are present. Preserve group_pricing_to_product. Do not run the old uninstall SQL. Remove the old catalog and admin plugin files using the original archive as a checklist, including the AJAX endpoint and auto-loader. Remove old edits from collect_info.php, functions_prices.php and shopping_cart.php using the correct core version and preserving unrelated changes.

After installing the new module, review import-legacy.sql (in migration/ in the distribution ZIP) and adjust table prefixes before running it in the store database. Check whether the old installer wrote to an unprefixed table. Use only records belonging to this store. The import uses the highest legacy row ID for duplicate pairs, skips orphaned records and nonpositive prices, and leaves existing new prices untouched. Manually re-enter intentional zero prices. Verify imported amounts against your price list because the old FLOAT column may have lost precision. The original table is unchanged.

## Removal

For a temporary pause, set the pricing mode to Off. For removal, uninstall Group Pricing Unlimited in Modules > Plugin Manager before deleting its version directory. This removes the settings and order-total registration. The price table is retained for reinstallation.

### Optional permanent removal

Skip this procedure if you plan to reinstall or upgrade. Permanent removal deletes all saved group prices for this plugin.

1. Back up the database and the entire `zc_plugins/GroupPricingUnlimited/` folder, including custom files in its shared `languages/` directory. Confirm you can restore the backup.
2. Complete the Plugin Manager uninstall above while the files are still present. Confirm that the Group Pricing Unlimited order total and its settings have been removed.
3. Delete only the store's `zc_plugins/GroupPricingUnlimited/` folder, including all old versions and the shared translations. Leave the store's other plugins and language folders intact.
4. In your database manager select the correct store database. Check DB_PREFIX in includes/configure.php and confirm the exact table name. If the prefix is `shop_`, the table is `shop_gpu_prices`. Replace the table name below accordingly. For a store with no prefix, use the statement as written.

```sql
DROP TABLE IF EXISTS `gpu_prices`;
```

Verify that the selected table is gone. Leave Zen Cart's customer groups, customers, orders and any original legacy `group_pricing_to_product` table intact. No core files, template edits or permission changes need reversing for this encapsulated version.

## Developer checks

From the source repository, run `sh tests/run.sh /path/to/zen-cart` with the Zen Cart source directory. The distribution ZIP omits the test harness.

## Retest checklist

Use a 10% customer group. Compare merchandise totals before shipping and tax.

1. On a $15 product with a saved $14 group price, Percentage only gives $13.50. Switching back to Fixed prices only restores $14. Use a product without an active promotion or tier.
2. Set Quantity discounts to Quantity price. For a $15 product with 5% off at three and 7% at six, check $15 for one or two, $14.25 at three and $13.95 at six. Verify both the table and cart.
3. With Lowest price and a $14 group price, six units total $83.70. Standard discount on quantity prices controls whether the extra $8.37 comes off.
4. Exclude group-priced products from coupons and prevent stacking. With $70.95 regular merchandise and a 55% coupon, expect a $39.02 coupon and a $3.19 standard discount. With $150 group merchandise the total is $178.74. With $250 group merchandise the total is $278.74.
5. With the zero-base option enabled, a $300 White option should cost $270. Verify both the storefront in Product mode and the deduction in Checkout mode.
6. With Lowest price and Preserve, repeat the $71 example above for two, three and four units. Expect $206, $309 and $412 in both modes. Disable the option discount and check that three units cost $333. Confirm the saved order total matches checkout.

## Troubleshooting

If retail prices appear unexpectedly, confirm the storefront customer is still signed in and assigned to the correct pricing group. Check Pricing mode, Group pricing priority, the product's saved net price and the applicable quantity break. If the order total is missing, confirm the plugin is enabled and check Modules > Order Total. A separate Group Pricing Unlimited line appears only in Checkout mode when there are savings.

## Store management notes

- To pause pricing, leave the plugin installed and select Off. Disabling the plugin in Plugin Manager can cause a missing order-total language file warning at checkout on older Zen Cart releases.
- When prices exclude tax, native percentage coupons can include tax from excluded items. Check the actual coupon amount in each mode if your store excludes group prices.
- Copied products need their own group prices. Removing a product or pricing group does not purge stored prices. Review old records before reusing IDs.

## Support and credits

For installation and pricing questions, use the [Group Pricing Unlimited support thread](https://www.zen-cart.com/threads/207591). Include the Zen Cart and PHP versions, pricing mode and steps to reproduce. Keep customer and order details private.

Maintained by Melanie Prough, PRO-Webs, Inc. https://pro-webs.net/
Based on the 2017 PRO-Webs / ZenCart.codes module by bislewl.
Source https://github.com/mprough/Group-Pricing-Unlimited
For private security reports, contact https://prowebsinc.zohodesk.com/portal/en/newticket with the Zen Cart and PHP versions and steps to reproduce. Remove credentials and customer details from examples. Installation, configuration and customization are separate services.

Released under the GNU General Public License version 2, without warranty. See LICENSE.
