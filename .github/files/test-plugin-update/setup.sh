#!/usr/bin/env bash

set -eo pipefail

echo "::group::Set up database"
cat <<EOF > ~/.my.cnf
[client]
host=${MYSQL_HOST%:*}
port=${MYSQL_HOST#*:}
user=$MYSQL_USER
password=$MYSQL_PASSWORD
EOF
chmod 0600 ~/.my.cnf
mysql -e "set global wait_timeout = 3600;"
mysql -e "drop database if exists wordpress;"
mysql -e "create database wordpress;"
echo "::endgroup::"

echo "::group::Set up WordPress"
mkdir -p /var/log/php/ /var/scripts/
cd /var/www/html
sed -i 's/apachectl -D FOREGROUND/apachectl start/' /usr/local/bin/run
echo '#!/usr/bin/env bash' > /var/scripts/run-extras.sh
/usr/local/bin/run
echo "::endgroup::"

echo "::group::Install WordPress"
wp core install --url="$WP_DOMAIN" --title="$WP_TITLE" --admin_user="$WP_ADMIN_USER" --admin_password="$WP_ADMIN_PASSWORD" --admin_email="$WP_ADMIN_EMAIL" --skip-email
rm -f index.html
mkdir -p wp-content/mu-plugins
cp "$GITHUB_WORKSPACE/monorepo/.github/files/test-plugin-update/mu-plugin.php" wp-content/mu-plugins/hack.php
# wp-cron's async requests sometimes wind up running during the upgrade, causing spurious fatals. Disable it.
wp config add DISABLE_WP_CRON true --raw
echo "::endgroup::"

echo "::group::Backing up database"
wp db export "$GITHUB_WORKSPACE/db.sql"
echo "::endgroup::"
