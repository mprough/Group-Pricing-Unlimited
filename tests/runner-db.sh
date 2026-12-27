#!/bin/bash
set -eu
[[ "$GITHUB_ACTIONS" == true ]]
sudo systemctl start mysql
password=$(openssl rand -hex 24)
echo "::add-mask::$password"
echo "GPU_DB_PASSWORD=$password" >> "$GITHUB_ENV"
mysql -uroot -proot <<SQL
CREATE DATABASE gpu_ci DEFAULT CHARACTER SET utf8mb4;
CREATE USER 'gpu_fixture'@'localhost' IDENTIFIED BY '$password';
GRANT ALL ON gpu_ci.* TO 'gpu_fixture'@'localhost';
SQL
