#!/usr/bin/env bash
set -e

# Puts the WordPress PHPUnit helpers in /tmp/wordpress-develop, matching the installed WordPress.
# Idempotent: `run.sh` runs it at start for jetpack_dev, and `jetpack docker phpunit` before every run.

if [[ ! -d /tmp/wordpress-develop/tests/phpunit/data || ! -d /tmp/wordpress-develop/tests/phpunit/includes ]]; then
	CUR_WP_VERSION=$(wp core version --path=/var/www/html)
	svn co \
		"https://develop.svn.wordpress.org/tags/$CUR_WP_VERSION/tests/phpunit/data" \
		/tmp/wordpress-develop/tests/phpunit/data \
		--trust-server-cert \
		--non-interactive
	svn co \
		"https://develop.svn.wordpress.org/tags/$CUR_WP_VERSION/tests/phpunit/includes" \
		/tmp/wordpress-develop/tests/phpunit/includes \
		--trust-server-cert \
		--non-interactive
fi

if [ ! -f /tmp/wordpress-develop/wp-tests-config.php ]; then
	cp /var/lib/jetpack-config/wp-tests-config.php /tmp/wordpress-develop/wp-tests-config.php
fi

# Symlink jetpack into wordpress-develop for WP >= 5.6-beta1
WP_TESTS_JP_DIR="/tmp/wordpress-develop/tests/phpunit/data/plugins/jetpack"
if [ ! -L $WP_TESTS_JP_DIR ] || [ ! -e $WP_TESTS_JP_DIR ]; then
	mkdir -p "$(dirname "$WP_TESTS_JP_DIR")" || true
	ln -s /var/www/html/wp-content/plugins/jetpack $WP_TESTS_JP_DIR || {
		echo "Warning: Failed to create symlink for test environment. This is non-fatal."
		echo "Jetpack plugin PHPUnit tests will not run until this is resolved."
	}
fi
