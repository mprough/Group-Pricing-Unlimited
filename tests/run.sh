#!/bin/sh
set -eu
PHP_BIN=${PHP_BIN:-php}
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

for core in "$@"; do
    GPU_UPGRADE=1 "$PHP_BIN" -d zend.assertions=1 tests/plugin.php "$core"
    for mode in Off Product Checkout; do
        for price in 10 71 95; do
            for minus in 0 1; do
                for scenario in 1 2 3 special sale force; do
                    export GPU_TYPE=1 GPU_PROMO='' GPU_FORCE=''
                    case "$scenario" in
                        special|sale) GPU_PROMO=$scenario ;;
                        force) GPU_FORCE=1 ;;
                        *) GPU_TYPE=$scenario ;;
                    esac
                    GPU_PRICE=$price GPU_MINUS=$minus "$PHP_BIN" -d zend.assertions=1 tests/check.php "$core" "$mode" 'ATTRIBUTES=Apply group pricing to base price'
                done
            done
        done
    done
done

for core in "$@"; do
    for scenario in excluded special minus sale amount; do
        for mode in Product Checkout; do
            promo=''
            dtype=1
            case "$scenario" in
                special|sale) promo=$scenario ;;
                amount) promo=special; dtype=3 ;;
            esac
            GPU_PRICE=71 GPU_DISPLAY=$scenario GPU_PROMO=$promo GPU_TYPE=$dtype GPU_FORCE='' GPU_MINUS='' \
                "$PHP_BIN" -d zend.assertions=1 -d error_reporting=-1 tests/check.php "$core" "$mode" 'ATTRIBUTES=Apply group pricing to base price'
        done
    done
done
