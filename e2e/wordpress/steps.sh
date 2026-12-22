#!/usr/bin/env bash
# The steps of a person in the WordPress of the end-to-end test, sourced by e2e/run.sh. WordPress answers at
# http://localhost inside the network of its container; the browser is the one of e2e/browser.sh.
#
# The caller sets E2E_COMPOSE, the command of its compose project as an array (docker compose -f … -p …), and
# SITE_NAME, the title the site is installed under. The address of Delta-QA is told to WordPress by its compose file
# (DELTA_QA_APP_URL in WORDPRESS_CONFIG_EXTRA).
#
# What every CMS of the test gives its caller: E2E_CMS, the CMS as the contract names it; site_ready; the steps of
# the admin; extension_updated, and the extension it updates, UPDATED_EXTENSION, from the version UPDATED_FROM;
# extension_deleted.

# shellcheck disable=SC2034 # read by the caller
E2E_CMS=WORDPRESS
UPDATED_EXTENSION=Akismet
UPDATED_FROM=5.3
WP_ADMIN_USER="admin"
WP_ADMIN_PASSWORD=e2e-admin-password
WP_URL=http://localhost
# shellcheck disable=SC2034 # read by e2e/browser.sh
E2E_SERVICE=wordpress
# shellcheck source-path=SCRIPTDIR source=../browser.sh
source "$(dirname "${BASH_SOURCE[0]}")/../browser.sh"

in_wordpress() {
  in_site "$@"
}

wp_cli() {
  "${E2E_COMPOSE[@]}" exec -T -u www-data -e HOME=/tmp wordpress wp "$@"
}

wordpress_install() {
  for _ in $(seq 1 120); do
    if in_wordpress test -f /var/www/html/wp-config.php; then
      break
    fi
    sleep 1
  done
  wait_for WordPress "$WP_URL/wp-login.php"
  wp_cli core install --url="$WP_URL" --title="$SITE_NAME" --admin_user="$WP_ADMIN_USER" \
    --admin_password="$WP_ADMIN_PASSWORD" --admin_email=e2e@example.com --skip-email
  wp_cli plugin activate delta-qa
}

# An active extension in an older version, so that WordPress has an update for it.
older_plugin_installed() {
  wp_cli plugin install akismet --version="$UPDATED_FROM" --force --activate
}

# WordPress installed, the plugin active, and an extension older than its last version.
site_ready() {
  wordpress_install
  older_plugin_installed
}

admin_sign_in() {
  browser -o /dev/null "$WP_URL/wp-login.php"
  local landing
  landing=$(browser -o /dev/null -w '%{redirect_url}' \
    --data-urlencode "log=$WP_ADMIN_USER" --data-urlencode "pwd=$WP_ADMIN_PASSWORD" \
    -d testcookie=1 -d "redirect_to=$WP_URL/wp-admin/" "$WP_URL/wp-login.php")
  if [[ "$landing" != "$WP_URL/wp-admin/" ]]; then
    echo "FAIL: the admin did not sign in to WordPress" >&2
    return 1
  fi
}

# « Connect to Delta-QA »: prints the address the window opens at Delta-QA.
connect_window() {
  local page connect
  page=$(browser "$WP_URL/wp-admin/admin.php?page=delta-qa")
  connect=$(grep -o 'data-delta-qa-connect href="[^"]*"' <<<"$page" | sed -e 's/.*href="//' -e 's/"$//' -e 's/&amp;/\&/g' -e 's/&#038;/\&/g')
  if [[ -z "$connect" ]]; then
    echo "FAIL: the page of the plugin offers no « Connect to Delta-QA »" >&2
    return 1
  fi
  redirect_of "$connect"
}

# The window comes back to the admin with the answer of Delta-QA: the plugin reads it, and leaves for its page.
window_returns() {
  local back
  back=$(redirect_of "$1")
  if [[ "$back" != *"page=delta-qa"*"delta-qa-done=1"* ]]; then
    echo "FAIL: the return of the window led to $back" >&2
    return 1
  fi
}

# The page of the plugin says the site is linked, and no error.
admin_says_linked() {
  local page
  page=$(browser "$WP_URL/wp-admin/admin.php?page=delta-qa")
  if grep -q 'notice-error' <<<"$page"; then
    echo "FAIL: the page of the plugin shows an error:" >&2
    grep -o 'notice-error[^<]*<p>[^<]*' <<<"$page" >&2
    return 1
  fi
  if ! grep -q 'This site is connected to Delta-QA' <<<"$page"; then
    echo "FAIL: the page of the plugin does not say the site is linked" >&2
    return 1
  fi
  admin_reads_status "$page"
}

# The value of a setting WordPress prints for a script of a page: "name":"value".
script_setting() {
  grep -o "\"$2\":\"[^\"]*\"" <<<"$1" | head -n 1 | cut -d'"' -f4
}

# The script of the page reads the state of the site with the nonce the page gives it.
admin_reads_status() {
  local page=$1 answer
  answer=$(browser -d action=delta_qa_status -d "_ajax_nonce=$(script_setting "$page" statusNonce)" \
    "$WP_URL/wp-admin/admin-ajax.php")
  if ! jq -e '.success and (.data.state | type == "string")' <<<"$answer" >/dev/null; then
    echo "FAIL: the state of the site, read as the page reads it, answered: $answer" >&2
    return 1
  fi
  echo "ok: the page reads the state of the site → $(jq -r .data.state <<<"$answer")"
}

# « Update now » on the Plugins screen, as a person does; WP-Cron then says it to Delta-QA, a moment after the last
# update: the test does not wait for that moment.
extension_updated() {
  local answer event=delta_qa_report_updates
  answer=$(browser -d action=update-plugin -d plugin=akismet/akismet.php -d slug=akismet \
    -d "_ajax_nonce=$(script_setting "$(browser "$WP_URL/wp-admin/plugins.php")" ajax_nonce)" \
    "$WP_URL/wp-admin/admin-ajax.php")
  if ! jq -e --arg from "$UPDATED_FROM" '.success and .data.newVersion != ("Version " + $from)' <<<"$answer" >/dev/null; then
    echo "FAIL: WordPress did not update the extension: $answer" >&2
    return 1
  fi
  if ! wp_cli cron event list --fields=hook --format=csv | grep -q "^$event\$"; then
    echo "FAIL: the update planned no call to Delta-QA" >&2
    return 1
  fi
  wp_cli cron event run "$event"
  admin_says_linked
}

# The plugin is deleted from the site: nothing of it stays in WordPress.
extension_deleted() {
  wp_cli plugin uninstall delta-qa --deactivate
  local left
  left=$(wp_cli db query "SELECT option_name FROM wp_options WHERE option_name LIKE 'delta\_qa%'" --skip-column-names)
  if [[ -n "$left" ]]; then
    echo "FAIL: the plugin deleted leaves in WordPress: $left" >&2
    return 1
  fi
}
