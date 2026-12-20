#!/usr/bin/env bash
# The checks of the Drupal module, in a Drupal project built for them: PHPUnit (unit and kernel tests, on SQLite),
# PHPStan with phpstan-drupal and its deprecation rules, and the Drupal coding standards (Coder).
#
#   bash scripts/check.sh [phpunit|phpstan|phpcs]...    all three when none is named
#
# Needs PHP 8.1 or later (8.3 for Drupal 11) with Composer, sodium, gd and pdo_sqlite, or Docker:
#
#   DOCKER=1 bash scripts/check.sh
#
# DRUPAL is the version of Drupal the project requires (^11 by default, ^10.3 for the oldest supported). The project
# is built once in build/drupal-<version> at the root of the repository; the module and the core are copied into it
# at each run, as they ship.
set -euo pipefail

module=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
repo=$(cd "$module/../.." && pwd)
drupal=${DRUPAL:-^11}

if [[ "${DOCKER:-}" == 1 ]]; then
  case "$drupal" in
    ^10*) image=drupal:10.5-php8.3-apache ;;
    *) image=drupal:11.5-php8.4-apache ;;
  esac
  exec docker run --rm -v "$repo:/repo" -w /repo/packages/drupal -e DRUPAL="$drupal" \
    -e COMPOSER_HOME=/repo/build/composer-home "$image" bash scripts/check.sh "$@"
fi

project="$repo/build/drupal-$(tr -cd '0-9.' <<<"$drupal")"
if [[ ! -f "$project/vendor/bin/phpunit" ]]; then
  echo "▶ A Drupal $drupal project for the checks, in $project"
  rm -rf "$project"
  composer create-project "drupal/recommended-project:$drupal" "$project" --no-interaction --no-progress
  composer -d "$project" require --dev "drupal/core-dev:$drupal" -W --no-interaction --no-progress
fi

echo "▶ The module and the core, copied into the project as they ship"
composer -d "$project" config repositories.delta-qa-core \
  "{\"type\": \"path\", \"url\": \"$repo/packages/core\", \"options\": {\"symlink\": false, \"versions\": {\"delta-qa/cms-core\": \"0.1.0\"}}}"
composer -d "$project" config repositories.delta-qa-drupal \
  "{\"type\": \"path\", \"url\": \"$module\", \"options\": {\"symlink\": false, \"versions\": {\"drupal/delta_qa\": \"1.0.0\"}}}"
if composer -d "$project" show drupal/delta_qa >/dev/null 2>&1; then
  composer -d "$project" reinstall drupal/delta_qa delta-qa/cms-core --no-interaction --no-progress -q
else
  composer -d "$project" require drupal/delta_qa:1.0.0 delta-qa/cms-core:0.1.0 --no-interaction --no-progress -q
fi
# The copy keeps what a person would not ship: the tests stay, the tools run on them.
installed="$project/web/modules/contrib/delta_qa"

checks=("$@")
if [[ ${#checks[@]} -eq 0 ]]; then
  checks=(phpunit phpstan phpcs)
fi

for check in "${checks[@]}"; do
  case "$check" in
    phpunit)
      echo "▶ PHPUnit: unit and kernel tests"
      export SIMPLETEST_DB="sqlite://localhost/$project/test.sqlite" SIMPLETEST_BASE_URL=http://localhost
      (cd "$project" && vendor/bin/phpunit -c web/core --colors=never "$installed/tests")
      ;;
    phpstan)
      echo "▶ PHPStan, phpstan-drupal and the deprecation rules"
      (cd "$project" && vendor/bin/phpstan analyse --no-progress --memory-limit=2G -c "$installed/phpstan.neon.dist")
      ;;
    phpcs)
      echo "▶ The Drupal coding standards (Coder)"
      (cd "$project" && vendor/bin/phpcs --standard="$installed/phpcs.xml.dist" "$installed")
      ;;
    *)
      echo "Unknown check: $check (phpunit, phpstan, phpcs)" >&2
      exit 2
      ;;
  esac
done
