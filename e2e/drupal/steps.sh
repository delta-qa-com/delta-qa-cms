#!/usr/bin/env bash
# The steps of a person in the Drupal of the end-to-end test, sourced by e2e/run.sh. Drupal answers at
# http://localhost inside the network of its container; the browser is the one of e2e/browser.sh. The site is
# installed and run without Drush: the console of Drupal core, Composer, the admin pages and the cron address.
#
# The caller sets E2E_COMPOSE, the command of its compose project as an array (docker compose -f … -p …),
# SITE_NAME, the title the site is installed under, and DELTA_QA_APP_URL, the address of Delta-QA written in
# settings.php.
#
# What every CMS of the test gives its caller: E2E_CMS, the CMS as the contract names it; site_ready; the steps of
# the admin; extension_updated, and the extension it updates, UPDATED_EXTENSION, from the version UPDATED_FROM;
# extension_deleted.

# shellcheck disable=SC2034 # read by the caller
E2E_CMS=DRUPAL
# The name of Token in its token.info.yml, and the version the image installs (e2e/drupal/Dockerfile).
UPDATED_EXTENSION=Token
UPDATED_FROM=8.x-1.17
DRUPAL_ADMIN_USER="admin"
DRUPAL_ADMIN_PASSWORD=e2e-admin-password
DRUPAL_URL=http://localhost
# shellcheck disable=SC2034 # read by e2e/browser.sh
E2E_SERVICE=drupal
# shellcheck source-path=SCRIPTDIR source=../browser.sh
source "$(dirname "${BASH_SOURCE[0]}")/../browser.sh"

# The console of Drupal core, as the web server's user.
drupal_console() {
  "${E2E_COMPOSE[@]}" exec -T -u www-data -e HOME=/tmp -w /opt/drupal/web drupal php core/scripts/dr "$@"
}

# The value of an attribute of the first tag of a page that carries a marker, its entities decoded.
attribute_of_tag() {
  local page=$1 marker=$2 attribute=$3
  grep -o "<[a-z]*[^>]*${marker}[^>]*>" <<<"$page" | head -n 1 \
    | grep -o "$attribute=\"[^\"]*\"" | sed -e "s/^$attribute=\"//" -e 's/"$//' -e 's/&amp;/\&/g'
}

# Drupal installed on SQLite with the standard profile, told where Delta-QA is, then Token and the module installed.
drupal_install() {
  wait_for Drupal "$DRUPAL_URL/"
  drupal_console install standard --site-name "$SITE_NAME" --password "$DRUPAL_ADMIN_PASSWORD" --no-interaction \
    >/dev/null
  in_site bash -c "chmod u+w web/sites/default/settings.php \
    && echo \"\\\$settings['delta_qa_app_url'] = '$DELTA_QA_APP_URL';\" >> web/sites/default/settings.php"
  drupal_console recipe /src/e2e-recipe --no-interaction
}

site_ready() {
  drupal_install
}

admin_sign_in() {
  local form build landing
  form=$(browser "$DRUPAL_URL/user/login")
  build=$(attribute_of_tag "$form" 'name="form_build_id"' value)
  landing=$(browser -o /dev/null -w '%{redirect_url}' \
    --data-urlencode "name=$DRUPAL_ADMIN_USER" --data-urlencode "pass=$DRUPAL_ADMIN_PASSWORD" \
    -d form_id=user_login_form --data-urlencode "form_build_id=$build" --data-urlencode "op=Log in" \
    "$DRUPAL_URL/user/login")
  if [[ "$landing" != "$DRUPAL_URL/user/"* ]]; then
    echo "FAIL: the admin did not sign in to Drupal (sent to « $landing »)" >&2
    return 1
  fi
}

# « Connect to Delta-QA »: prints the address the window opens at Delta-QA.
connect_window() {
  local page connect
  page=$(browser "$DRUPAL_URL/admin/config/services/delta-qa")
  connect=$(attribute_of_tag "$page" 'data-delta-qa-connect' href)
  if [[ -z "$connect" ]]; then
    echo "FAIL: the page of the module offers no « Connect to Delta-QA »" >&2
    return 1
  fi
  redirect_of "$DRUPAL_URL$connect"
}

# The window comes back to the admin with the answer of Delta-QA: the module reads it, and the window closes.
window_returns() {
  local back=$1 page
  if [[ "$back" != "$DRUPAL_URL/admin/config/services/delta-qa/return?"* ]]; then
    echo "FAIL: Delta-QA sent the window back to $back" >&2
    return 1
  fi
  page=$(browser "$back")
  if ! grep -q 'data-delta-qa-done' <<<"$page"; then
    echo "FAIL: the return of the window shows another page:" >&2
    head -c 2000 <<<"$page" >&2
    return 1
  fi
}

# The page of the module says the site is linked, and no error.
admin_says_linked() {
  local page
  page=$(browser "$DRUPAL_URL/admin/config/services/delta-qa")
  if grep -q 'messages--error' <<<"$page"; then
    echo "FAIL: the page of the module shows an error:" >&2
    grep -A3 'messages--error' <<<"$page" >&2
    return 1
  fi
  if ! grep -q 'This site is connected to Delta-QA' <<<"$page"; then
    echo "FAIL: the page of the module does not say the site is linked" >&2
    return 1
  fi
  admin_reads_status "$page"
}

# The script of the page reads the state of the site at the address the page gives it, with the CSRF token of this
# session: Drupal answers the state, never a refusal of the token.
admin_reads_status() {
  local page=$1 status answer
  status=$(attribute_of_tag "$page" 'data-delta-qa-status=' data-delta-qa-status)
  if [[ "$status" != /admin/config/services/delta-qa/status\?token=* ]]; then
    echo "FAIL: the page of the module gives its script no address for the state: « $status »" >&2
    return 1
  fi
  answer=$(browser -H 'Accept: application/json' -w '\n%{http_code}' "$DRUPAL_URL$status")
  if [[ "${answer##*$'\n'}" != 200 ]] || ! jq -e '.state | type == "string"' <<<"${answer%$'\n'*}" >/dev/null; then
    echo "FAIL: the state of the site, read as the page reads it, answered:" >&2
    echo "$answer" >&2
    return 1
  fi
  echo "ok: the page reads the state of the site → $(jq -r .state <<<"${answer%$'\n'*}")"
}

# The version of Token on the disk of the site.
token_version() {
  in_site sed -n "s/^version: '\\(.*\\)'\$/\\1/p" web/modules/contrib/token/token.info.yml
}

# Token is updated with Composer, on the command line, as a developer does; the cron of Drupal, called at its address
# as a server's crontab does, then sees the new version and says the update to Delta-QA.
module_updated_with_composer() {
  in_site composer require drupal/token:1.18.0 --no-interaction --no-progress --quiet
  in_site chown -R www-data:www-data web/modules
  local page cron status
  page=$(browser "$DRUPAL_URL/admin/config/system/cron")
  cron=$(grep -o "$DRUPAL_URL/cron/[A-Za-z0-9_-]*" <<<"$page" | head -n 1)
  if [[ -z "$cron" ]]; then
    echo "FAIL: the cron page of Drupal shows no cron address" >&2
    return 1
  fi
  status=$(in_site curl -s -o /dev/null -w '%{http_code}' "$cron")
  if [[ "$status" != 204 ]]; then
    echo "FAIL: the cron of Drupal answered $status" >&2
    return 1
  fi
  admin_says_linked
}

extension_updated() {
  module_updated_with_composer
}

# Submits the form of a page of the admin: prints the address Drupal then sends the browser to.
form_submitted() {
  local address=$1 form_id=$2 page
  shift 2
  page=$(browser "$address")
  browser -o /dev/null -w '%{redirect_url}' -d "form_id=$form_id" \
    --data-urlencode "form_build_id=$(attribute_of_tag "$page" 'name="form_build_id"' value)" \
    --data-urlencode "form_token=$(attribute_of_tag "$page" 'name="form_token"' value)" \
    "$@" "$address"
}

# What the module keeps in the state of Drupal, one key a line.
kept_by_the_module() {
  # shellcheck disable=SC2016 # the variables are those of PHP
  in_site php -r '
    $app_root = "/opt/drupal/web";
    $site_path = "sites/default";
    require "$app_root/$site_path/settings.php";
    $file = $databases["default"]["default"]["database"];
    $database = new PDO("sqlite:" . ($file[0] === "/" ? $file : "$app_root/$file"));
    foreach ($database->query("SELECT name FROM key_value WHERE collection = \"state\"") as $kept) {
      echo str_starts_with($kept["name"], "delta_qa") ? $kept["name"] . PHP_EOL : "";
    }'
}

# The module is uninstalled from the admin, as a person does: nothing of it stays in Drupal.
extension_deleted() {
  local list=$DRUPAL_URL/admin/modules/uninstall sent left
  if [[ -z "$(kept_by_the_module)" ]]; then
    echo "FAIL: the state of Drupal holds nothing of the module, though it is connected: the test reads it wrong" >&2
    return 1
  fi
  sent=$(form_submitted "$list" system_modules_uninstall --data-urlencode 'uninstall[delta_qa]=1' -d op=Uninstall)
  if [[ "$sent" != "$list/confirm" ]]; then
    echo "FAIL: Drupal does not ask to confirm the uninstallation (sent to « $sent »)" >&2
    return 1
  fi
  sent=$(form_submitted "$sent" system_modules_uninstall_confirm_form -d op=Uninstall)
  if [[ "$sent" != "$list" ]]; then
    echo "FAIL: Drupal did not uninstall the module (sent to « $sent »)" >&2
    return 1
  fi
  left=$(kept_by_the_module)
  if [[ -n "$left" ]]; then
    echo "FAIL: the module uninstalled leaves in the state of Drupal: $left" >&2
    return 1
  fi
}
