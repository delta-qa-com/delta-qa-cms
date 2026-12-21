#!/usr/bin/env bash
# Builds the Drupal module as it ships: this directory, with the core of the CMS integrations (packages/core/src)
# inside it, under src/CmsCore and the namespace Drupal\delta_qa\CmsCore. The module needs no package from outside
# Drupal: Drupal.org and its GitLab CI install it from its own repository alone, and a site installed without
# Composer finds the core through the autoloader of the module.
#
#   bash scripts/build.sh <directory>    the directory is emptied, then filled
#
# The core is never edited here: its source stays in packages/core, the copy is rewritten at each build.
set -euo pipefail

if [[ $# -ne 1 ]]; then
  echo "Usage: bash scripts/build.sh <directory>" >&2
  exit 2
fi

module=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
core="$module/../core/src"
out=$1

if [[ ! -d "$core" ]]; then
  echo "The core is not next to the module: $core" >&2
  exit 1
fi

rm -rf "$out"
mkdir -p "$out"
cp -R "$module/." "$out/"
rm -rf "$out/vendor" "$out/.phpunit.cache" "$out/src/CmsCore"

cp -R "$core" "$out/src/CmsCore"
find "$out/src/CmsCore" -name '*.php' -exec sed -i.orig 's/DeltaQa\\Cms\\Core/Drupal\\delta_qa\\CmsCore/g' {} +
find "$out/src/CmsCore" -name '*.orig' -delete

if grep -rq 'DeltaQa\\Cms\\Core' "$out"; then
  echo "The namespace of the core is still named in the build:" >&2
  grep -rl 'DeltaQa\\Cms\\Core' "$out" >&2
  exit 1
fi
