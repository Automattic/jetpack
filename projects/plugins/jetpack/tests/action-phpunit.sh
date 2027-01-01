#!/usr/bin/env bash

set -eo pipefail

# Most of this suite runs in one long process, where the shared opcache costs slightly more than it saves.
export PHPUNIT_SELECT_CONFIG_OPCACHE=0

exec phpunit-select-config phpunit.#.xml.dist "$@"
