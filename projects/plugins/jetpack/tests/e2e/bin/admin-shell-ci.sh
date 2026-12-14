#!/usr/bin/env bash

# Runs the admin shell suite against the e2e Docker site from `pnpm env:up`: site-wide state specs, shell on, then shell off.
# Extra arguments go to every Playwright run. ADMIN_SHELL_SMOKE=1 runs only the @smoke tests.

set -uo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.." || exit 1

WP=( pnpm jetpack docker --type e2e --name t1 wp -- )

ADMIN_SHELL_USER=$( node -p 'require( "./config/local.cjs" ).testSites.default.username' ) || exit 1
ADMIN_SHELL_PASSWORD=$( node -p 'require( "./config/local.cjs" ).testSites.default.password' ) || exit 1
export ADMIN_SHELL_USER ADMIN_SHELL_PASSWORD
# The shell-off run points ADMIN_SHELL_OFF_URL at the same site; this matches the config's default.
SITE_URL=${ADMIN_SHELL_URL:-http://localhost:8889}

# Comma-separated; playwright.admin-shell.config.ts runs the same list.
IFS=, read -ra BROWSERS <<<"${ADMIN_SHELL_BROWSERS:-chromium,firefox,webkit}"
# The runner image already has what Chromium needs; Firefox and WebKit need system packages.
if [[ "${BROWSERS[*]}" == chromium ]]; then
	playwright install chromium || exit 1
else
	playwright install --with-deps "${BROWSERS[@]}" || exit 1
fi

# The site is never connected, so default modules (including the Forms and Podcast members) aren't auto-activated.
# Do this before e2e-admin-shell takes the site out of offline mode, where an unconnected site refuses activation.
for module in contact-form podcast; do
	"${WP[@]}" jetpack module activate "$module" || exit 1
done

STATUS=0
# Temporary: runner memory, disk and load, every 10 seconds.
( while sleep 10; do echo "MEM load=$(cut -d' ' -f1 /proc/loadavg) disk=$(df -m --output=avail / | tail -1 | tr -d ' ') $(free -m | awk '/Mem:/{printf "used=%s avail=%s", $3, $7} /Swap:/{printf " swap=%s", $3}') top=$(ps -eo rss,comm --sort=-rss | awk 'NR>1 && NR<5{printf "%s:%d ", $2, $1/1024}')"; done ) &
trap 'kill %1 2>/dev/null' EXIT
# A 4-core runner: the browsers and the site share it. With four WebKit workers, CI runners shut down mid-run.
WORKERS=4
[[ " ${BROWSERS[*]} " == *" webkit "* ]] && WORKERS=2
export PLAYWRIGHT_WORKERS=${PLAYWRIGHT_WORKERS:-$WORKERS}

echo "::group::Shell on"
"${WP[@]}" plugin activate e2e-admin-shell || exit 1
# Jetpack AI's sidebar item shows only with the ai module on, and it needs the stubbed connection to activate.
"${WP[@]}" jetpack module activate ai || exit 1
# Answers Stats requests with fixtures. Do not move above e2e-admin-shell, which would replace the site ID the fixtures use.
"${WP[@]}" plugin activate e2e-premium-analytics-helper || exit 1
# Newsletter, Protect and Stats are members only with these modules on, which need the stubbed connection too.
for module in subscriptions protect-dashboard stats; do
	"${WP[@]}" jetpack module activate "$module" || exit 1
done
# WP-CLI can create the firewall's rules as another user, and then the web server couldn't update them on a Protect save.
pnpm jetpack docker --type e2e --name t1 exec-silent -- chown -R www-data:www-data /var/www/html/wp-content/jetpack-waf || exit 1
# Stats opens a welcome dialog on a user's first visit, so start past it.
"${WP[@]}" user meta update "$ADMIN_SHELL_USER" wp_persisted_preferences --format=json \
	'{"jetpack-premium-analytics/dashboard":{"onboardingCompletedAt":"2026-01-01T00:00:00.000Z"},"_modified":"2026-01-01T00:00:00.000Z"}' || exit 1
"${WP[@]}" option delete e2e_admin_shell_off >/dev/null 2>&1
# The specs that need the site to themselves (tagged @alone), first and one at a time.
if [[ "${ADMIN_SHELL_SMOKE:-}" != 1 ]]; then
	ALONE_PROJECTS=( --project='shell on: *' )
	# The config defines the hover project only for Chromium.
	[[ " ${BROWSERS[*]} " == *" chromium "* ]] && ALONE_PROJECTS+=( --project='hover side effects' )
	ADMIN_SHELL_RUN=alone ADMIN_SHELL_ALONE=1 PLAYWRIGHT_WORKERS=1 \
		playwright test -c playwright.admin-shell.config.ts "${ALONE_PROJECTS[@]}" "$@" || STATUS=1
	# feature-off switches Forms off. If its cleanup failed, every later Forms test would fail too.
	"${WP[@]}" jetpack module activate contact-form || exit 1
fi
ADMIN_SHELL_RUN=shell-on playwright test -c playwright.admin-shell.config.ts --project='shell on: *' "$@" || STATUS=1
echo "::endgroup::"

echo "::group::Shell off"
"${WP[@]}" option update e2e_admin_shell_off 1 || exit 1
# One worker: both logins run here, and two at once on one site can stall each other.
ADMIN_SHELL_RUN=shell-off PLAYWRIGHT_WORKERS=1 ADMIN_SHELL_OFF_URL="$SITE_URL" \
	ADMIN_SHELL_OFF_USER="$ADMIN_SHELL_USER" ADMIN_SHELL_OFF_PASSWORD="$ADMIN_SHELL_PASSWORD" \
	playwright test -c playwright.admin-shell.config.ts --project='shell off: *' "$@" || STATUS=1
echo "::endgroup::"

exit $STATUS
