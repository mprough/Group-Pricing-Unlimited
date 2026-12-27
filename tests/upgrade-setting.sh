#!/bin/sh
# Create a disposable upgrade target with an extra setting. Leave the
# published files and merchant settings untouched.
set -eu
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/tests" "$tmp/zc_plugins/GroupPricingUnlimited"
cp -R zc_plugins/GroupPricingUnlimited/v2.0.8 zc_plugins/GroupPricingUnlimited/v2.0.9 "$tmp/zc_plugins/GroupPricingUnlimited/"
sed -e 's/^assert($installer->doInstall());$/GpuSetup::install();/' \
    -e 's/^    assert(count($db->config) === 12);/    assert(count($db->config) === 13);/' \
    -e '/^if (getenv(.*doUpgrade/a\
assert($db->config["MODULE_ORDER_TOTAL_GPU_PROBE"]["configuration_value"] === "Off");'  tests/plugin.php >"$tmp/tests/plugin.php"
config="$tmp/zc_plugins/GroupPricingUnlimited/v2.0.9/catalog/includes/classes/GpuConfig.php"
sed "s/public const SETTINGS = \\[/public const SETTINGS = [\\n        'PROBE' => ['Upgrade probe', 'Off', [], 'Test only'],/" "$config" >"$tmp/probe"
mv "$tmp/probe" "$config"
for core in "$@"; do
    GPU_UPGRADE=1 "${PHP_BIN:-php}" -d zend.assertions=1 "$tmp/tests/plugin.php" "$core"
done
