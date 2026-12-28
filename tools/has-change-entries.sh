#!/usr/bin/env bash

# Exits successfully if a project has unreleased change entries, either in its own changelog
# directory or in a shared change file in the monorepo's `changelog/` directory.
# With --with-text, only entries with text for the changelog count.

set -eo pipefail

WITH_TEXT=0
if [[ "$1" == --with-text ]]; then
	WITH_TEXT=1
	shift
fi
if [[ $# -ne 1 || "$1" != */* ]]; then
	echo "USAGE: $0 [--with-text] <type>/<name>" >&2
	exit 2
fi

cd "$(dirname "${BASH_SOURCE[0]}")/.."

CHANGES_DIR=$(jq -r '.extra.changelogger["changes-dir"] // "changelog"' "projects/$1/composer.json") || exit 2

shopt -s nullglob
FILES=( "projects/$1/$CHANGES_DIR"/* changelog/* )
[[ ${#FILES[@]} -eq 0 ]] && exit 1

# An entry's text is whatever follows the first blank line.
awk -v slug="$1" -v with_text="$WITH_TEXT" '
	FNR == 1 { shared = FILENAME ~ /^changelog\//; mine = !shared; body = 0; if ( mine && !with_text ) { found = 1; exit } }
	shared && /^\[[a-z-]+\/[a-z0-9-]+(, *[a-z-]+\/[a-z0-9-]+)*\]$/ {
		list = substr( $0, 2, length( $0 ) - 2 ); gsub( / /, "", list )
		mine = index( "," list ",", "," slug "," ) > 0; body = 0
		if ( mine && !with_text ) { found = 1; exit }
		next
	}
	mine && /^[ \t]*$/ { body = 1; next }
	mine && body { found = 1; exit }
	END { exit !found }
' "${FILES[@]}"
