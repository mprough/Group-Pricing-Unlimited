# Group Pricing Unlimited

PRO-Webs, Inc. | 2.0.0 development build | Zen Cart 2.1.x and 2.2.x

Set a fixed net price per product for each Zen Cart customer pricing group. Customers keep their existing group assignment. There is no hard-coded group count. The product editor saves these prices with the product, including after preview. No core files or templates are replaced.

## Installation on a staging store

1. Back up the files and database. For an existing 1.x installation, read the upgrade section first.
2. Rename the YOUR_ADMIN folder inside catalog to match your admin folder. Upload only the contents of catalog into the store root.
3. In Modules > Order Total, install Group Pricing Unlimited. Installation creates the prefixed gpu_prices table. Leave pricing Off during setup.
4. Under Customers > Group Pricing, create or select groups and assign customers in Customers. Set the group percentage to zero for participating groups if the standard Group Discount module is installed. Otherwise the percentage can apply on top of these prices.
5. Edit a standard product. Enter each group's price before tax in the store's default currency, with up to four decimal places. Blank removes the override. Zero explicitly makes the base price free. Save and reopen the product to verify.
6. In Modules > Order Total > Group Pricing Unlimited, select Product or Checkout. For Checkout use a unique sort order after subtotal and before coupons and tax. The default is 180.

## How the modes work

- Off keeps the editor available and leaves storefront prices alone.
- Product replaces the base price on pages using Zen Cart's price functions and in the cart. No extra discount line appears. Price sorting remains based on catalog prices.
- Checkout keeps regular item prices and deducts savings by quantity on a separate order-total line. A $10 product priced at $7.50 for the group saves $5 on two units, plus the applicable tax reduction. Attribute surcharges and shipping are excluded. Shipping thresholds can differ between modes.

Only prices below the regular base apply. Guests and customers without a matching price retain store pricing. Specials and SaleMaker take priority even when the group price is lower. Wholesale customers, quantity-discount products, products priced by attributes, free products, call-for-price products and GIFT models use native pricing. Coupons remain independent. Check coupon combinations before enabling. Checkout uses standard tax adjustment only. The old shipping, credit-note and tax-class settings are retired.

## Upgrading from the 2017 module

Disable the old module and remove its order total while the old files are present. Preserve group_pricing_to_product. Do not run the old uninstall SQL. Remove the old catalog and admin plugin files using the original archive as a checklist, including the AJAX endpoint and auto-loader. Remove old edits from collect_info.php, functions_prices.php and shopping_cart.php using the correct core version and preserving unrelated changes.

After installing the new module, review import-legacy.sql and adjust table prefixes before running it in the store database. Check whether the old installer wrote to an unprefixed table. Use only records belonging to this store. The import uses the highest legacy row ID for duplicate pairs, skips orphaned records and nonpositive prices, and leaves existing new prices untouched. Manually re-enter intentional zero prices. Verify imported amounts against your price list because the old FLOAT column may have lost precision. The original table is unchanged.

## Removal

Set Off, remove the module in Modules > Order Total and delete the five files under catalog from their installed locations. Prices remain available for reinstallation. Only drop the prefixed gpu_prices table if permanently discarding those prices.

## Verification

Run the following for each Zen Cart source directory with PHP assertions enabled.

```sh
for mode in Off Product Checkout; do
    php -d zend.assertions=1 tests/check.php /path/to/zencart "$mode" || exit 1
done
```

The harness uses core events and pricing functions with simulated database, customer and currency services. Before production, test installation and migration on a database copy. Compare a guest and two groups, preview and save edits, clear a price, change quantities and log out with items in the cart. Check specials, coupons, taxable and exempt lines, tax-inclusive display, shipping thresholds and the amount submitted to your payment module against the saved order and invoice. Test custom product types separately. Very large group lists are subject to PHP max_input_vars.

Based on the 2017 PRO-Webs / ZenCart.codes module by bislewl. GPL v2. See LICENSE.
