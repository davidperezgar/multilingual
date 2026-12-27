#!/usr/bin/env bash
#
# Builds multilingual.zip in the repository root: the plugin in a `multilingual/` folder,
# without the paths listed in .distignore.
#
# Usage: bash bin/build-zip.sh

set -euo pipefail

cd "$(dirname "$0")/.."

BUILD=$(mktemp -d)
trap 'rm -rf "$BUILD"' EXIT

# rsync reads .distignore as-is: `#` lines are comments and a leading `/`
# anchors a path to the repository root.
rsync -a --exclude-from=.distignore ./ "$BUILD/multilingual/"

rm -f multilingual.zip
( cd "$BUILD" && zip -qr - multilingual ) > multilingual.zip

echo "Built multilingual.zip:"
unzip -l multilingual.zip | tail -n +4 | head -n -2 | awk '{ print $4 }'
