set -euo pipefail
[[ "$GITHUB_ACTIONS" == true ]]
export MYSQL_PWD="$GPU_DB_PASSWORD"
sudo locale-gen en_US.UTF-8
export LANG=en_US.UTF-8 LC_ALL=en_US.UTF-8
root=$PWD
cd "$RUNNER_TEMP"
git clone -q --depth 1 --branch v2.2.3 https://github.com/zencart/zencart.git store &
zc=$!
git clone -q --depth 1 --branch v2.7.1 https://github.com/lat9/one_page_checkout.git opc &
opc=$!
git clone -q --depth 1 --branch v3.8.1 https://github.com/lat9/ZCA-Bootstrap-Template.git bs &
bs=$!
pip install -q playwright pymysql
wait "$zc"; wait "$opc"; wait "$bs"
test "$(git -C opc rev-parse HEAD)" = 631f89967f6e75e15410db0ee5c7ffedc0f5ba9e
test "$(git -C bs rev-parse HEAD)" = 8d74f6342d3fed93ddcef7877880740935f0fad2
mkdir mail
printf '#!/bin/bash\ncat > "$RUNNER_TEMP/mail/$(mktemp -u XXXXXXXXX).eml"\n' > capture
chmod +x capture
cd store
trap 'tail -25 ../server.log 2>/dev/null || true; find logs -name "*.log" -type f -print -exec head -10 {} \; | tail -42' EXIT
{ echo "SET SESSION sql_mode='';"; cat zc_install/sql/install/mysql_zencart.sql zc_install/sql/install/mysql_utf8.sql zc_install/sql/demo/mysql_demo.sql; } | mysql -h127.0.0.1 -ugpu_fixture gpu_ci
cp -r ../opc/includes/. includes/
cp -r ../bs/includes/. includes/
for t in bootstrap responsive_classic; do cp -r ../opc/includes/templates/YOUR_TEMPLATE/. includes/templates/$t/; done
mkdir -p zc_plugins/GroupPricingUnlimited
cp -r "$root/zc_plugins/GroupPricingUnlimited/v2.0.9" zc_plugins/GroupPricingUnlimited/
php "$root/tests/browser/setup.php"
mv zc_install ../installer
php -d sendmail_path="$RUNNER_TEMP/capture" -d display_errors=0 -S 127.0.0.1:8098 >../server.log 2>&1 &
server=$!
sleep 1
python -u "$root/tests/browser/checkout.py"
kill "$server"
