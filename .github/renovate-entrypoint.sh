#!/bin/sh

set -e

# Work around https://github.com/renovatebot/renovate/discussions/48431#:~:text=Removal%20of%20the%20docker%20command%2Dline%20tool
install-tool docker
exec renovate
