#!/bin/sh
set -eu
"${PHP_BIN:-php}" -d zend.assertions=1 -d error_reporting=-1 "$(dirname "$0")/translations.php"
for core in "$@"; do
    "${PHP_BIN:-php}" -d zend.assertions=1 -d error_reporting=-1 "$(dirname "$0")/plugin.php" "$core"
    for unsupported in 2.0.2 2.2.0 2.2.3-beta 2.3.0 unknown; do
        "${PHP_BIN:-php}" -d zend.assertions=1 -d error_reporting=-1 "$(dirname "$0")/plugin.php" "$core" "$unsupported"
    done
    for mode in Off Product Checkout; do
        run() {
            "${PHP_BIN:-php}" -d zend.assertions=1 -d error_reporting=-1 "$(dirname "$0")/check.php" "$core" "$mode" "$@"
        }
        run
        run "ATTRIBUTES=Apply group pricing to base price"
        if [ "$mode" != Off ]; then
            run 'FALLBACK=Percentage only'
            run 'COUPONS=Exclude group-priced products' 'ATTRIBUTES=Apply group pricing to base price' 'ZERO_BASE=Apply group percentage'
            run 'TIER_STACK=Allow stacking'
            run 'SPECIAL=Group price' 'SALE=Group price' 'QUANTITY=Group price' 'ATTRIBUTES=Apply group pricing to base price' 'SURCHARGES=Discount proportionally' 'COUPONS=Exclude group-priced products' 'FALLBACK=Group percentage'
            run 'SPECIAL=Special price' 'SALE=Sale price' 'QUANTITY=Quantity price' 'STACK=Allow stacking'
            run 'QUANTITY=Apply quantity discount to group price' 'FALLBACK=Group percentage'
        fi
    done
done

