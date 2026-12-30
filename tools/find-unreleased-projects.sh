#!/usr/bin/env bash

set -eo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"/..
BASE=$PWD
. "$BASE/tools/includes/check-osx-bash-version.sh"

TESTAGE=$1
if ! [[ "$TESTAGE" =~ ^[0-9][0-9]*$ ]]; then
	echo "USAGE: $0 <age-in-days>" >&2
	exit 1
fi

shopt -s nullglob

declare -A PENDING TS OLDEST
for CE in projects/*/*/changelog/*; do
	PENDING["$CE"]=1
done

# History is newest first, so the last of a project's entries is its oldest.
while [[ ${#PENDING[@]} -gt 0 ]] && IFS= read -r LINE; do
	if [[ "$LINE" == @* ]]; then
		CT=${LINE#@}
	elif [[ -n "$LINE" && -n "${PENDING["$LINE"]}" ]]; then
		unset -v 'PENDING[$LINE]'
		SLUG=${LINE#projects/}
		SLUG=${SLUG%/changelog/*}
		TS["$SLUG"]=$CT
		OLDEST["$SLUG"]=${LINE##*/}
	fi
done < <( git log --format='@%ct' --name-only -- 'projects/*/*/changelog/*' )

for SLUG in "${!TS[@]}"; do
	AGE=$(( ( EPOCHSECONDS - TS["$SLUG"] ) / 86400 ))
	if [[ $AGE -ge $TESTAGE ]]; then
		echo "* $SLUG has change entries from $AGE days ago (e.g. ${OLDEST["$SLUG"]})"
	fi
done | sort
