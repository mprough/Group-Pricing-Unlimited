#!/bin/bash
set -euo pipefail
[[ "$GITHUB_ACTIONS" == true ]]
{
  echo "SET SESSION sql_mode='';"
  for table in orders orders_total orders_status_history configuration; do
    echo "DROP TABLE IF EXISTS $table;"
    sed -n "/^CREATE TABLE $table (/,/^).*;/p" "$1/zc_install/sql/install/mysql_zencart.sql"
  done
} | MYSQL_PWD="$GPU_DB_PASSWORD" mysql -h127.0.0.1 -ugpu_fixture gpu_ci
