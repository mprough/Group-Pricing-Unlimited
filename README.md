# Group Pricing Unlimited

PRO-Webs, Inc. | 2.0.1 development build | Zen Cart 2.1.x and 2.2.x

Set a fixed net price per product for each Zen Cart customer pricing group. Customers keep their existing group assignment. There is no hard-coded group count. The product editor saves these prices with the product, including after preview. No core files or templates are replaced.

## Installation on a staging store

1. Back up the files and database. For an existing 1.x installation, read the upgrade section first.
2. Rename the YOUR_ADMIN folder inside catalog to match your admin folder. Upload only the contents of catalog into the store root.
3. In Modules > Order Total, install Group Pricing Unlimited. Installation creates the prefixed gpu_prices table. Leave pricing Off during setup.
4. Under Customers > Group Pricing, create or select groups and assign customers in Customers. Enter the group percentage if you want percentage fallback. The native Group Discount module is optional.
5. Edit a standard product. Enter each group's price before tax in the store's default currency, with up to four decimal places. Blank removes the override. Zero explicitly makes the base price free. Save and reopen the product to verify.
6. In Modules > Order Total > Group Pricing Unlimited, select Product or Checkout. Use a unique sort order after subtotal and before coupons, Group Discount and tax. The default is 180.

## How the modes work

- Off keeps the editor available and leaves storefront prices alone.
- Product replaces the base price on pages using Zen Cart's price functions and in the cart. No extra discount line appears. Price sorting remains based on catalog prices.
- Checkout deducts the savings on a separate order-total line. Two $10 products with a $7.50 group price save $5 plus the applicable tax reduction. Shipping is excluded. Shipping thresholds may differ between modes.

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
| Fallback pricing | Regular store pricing | Group percentage |

For a group with 15% fallback, a $100 product without a fixed price costs $85. A fixed price of $72 replaces the percentage calculation. Blank restores fallback. Explicit zero remains zero. Only reductions below the regular base qualify. Wholesale customers, guests, free products, zero bases, call-for-price products and GIFT models retain native pricing.

Zen Cart resolves concurrent promotions first. If the resulting price equals the special, the Specials setting governs. Otherwise SaleMaker governs. Lowest price leaves a tie with Zen Cart. Forcing Group price can override a cheaper promotion. In Checkout mode the store then shows the regular price before the group deduction to avoid a surcharge at checkout.

On quantity-priced products the qualifying tier takes precedence over the promotion rule. Below the first break the promotion rule applies. Applying a quantity discount to a $75 group price gives $60 for a 20% tier or $70 for a $5 reduction. An absolute tier sets its own price. The standard product page shows the tier prices. Check custom quantity tables separately.

For products priced by attributes the group price replaces the raw product base. Positive option charges can keep their price or use the ratio of group price to regular base. For example, $75 on a $100 base scales a $12 option to $9. Checkout applies this ratio to the net positive recurring option amount. One-time charges are excluded. Test combinations of negative, factor-based and discounted options on your store.

Coupon exclusion follows Zen Cart's product ID checks, so variants of a group-priced product share the restriction. Native coupon restrictions still apply. Prevent stacking reserves the native Group Discount for the remaining share of the order. Allow stacking deliberately permits a second percentage reduction, including on percentage fallback. To use only this plugin's rules, leave the separate native Group Discount module uninstalled.

## Updating from 2.0.0

Back up the database, note your pricing mode and sort order, then remove Group Pricing Unlimited under Modules > Order Total. Removal preserves gpu_prices. Upload the updated catalog files and reinstall the module to register the eight new settings. Review the defaults and restore your mode and sort order. No legacy import is needed.

## Upgrading from the 2017 module

Disable the old module and remove its order total while the old files are present. Preserve group_pricing_to_product. Do not run the old uninstall SQL. Remove the old catalog and admin plugin files using the original archive as a checklist, including the AJAX endpoint and auto-loader. Remove old edits from collect_info.php, functions_prices.php and shopping_cart.php using the correct core version and preserving unrelated changes.

After installing the new module, review import-legacy.sql and adjust table prefixes before running it in the store database. Check whether the old installer wrote to an unprefixed table. Use only records belonging to this store. The import uses the highest legacy row ID for duplicate pairs, skips orphaned records and nonpositive prices, and leaves existing new prices untouched. Manually re-enter intentional zero prices. Verify imported amounts against your price list because the old FLOAT column may have lost precision. The original table is unchanged.

## Removal

Set Off, remove the module in Modules > Order Total and delete the five files under catalog from their installed locations. Prices remain available for reinstallation. Only drop the prefixed gpu_prices table if permanently discarding those prices.

## Verification

Run the following for each Zen Cart source directory with PHP assertions enabled.

```sh
sh tests/run.sh /path/to/zencart-2.1.0 /path/to/zencart-2.2.2
```

The harness uses core events, price display, quantity pricing, coupon eligibility and Group Discount processing with simulated database, customer and currency services. Before production, test installation and migration on a database copy. Compare a guest and two groups, preview and save edits, clear a price, change quantities and log out with items in the cart. Check specials, coupons, taxable and exempt lines, tax-inclusive display, shipping thresholds and the amount submitted to your payment module against the saved order and invoice. Test custom product types separately. Very large group lists are subject to PHP max_input_vars.

Based on the 2017 PRO-Webs / ZenCart.codes module by bislewl. GPL v2. See LICENSE.
