#!/usr/bin/env bash
# The steps of a person in the WordPress of the end-to-end test, sourced by e2e/run.sh. WordPress answers at
# http://localhost inside the network of its container; the browser is the one of e2e/browser.sh.
#
# The caller sets E2E_COMPOSE, the command of its compose project as an array (docker compose -f … -p …), and
# SITE_NAME, the title the site is installed under. The address of Delta-QA is told to WordPress by its compose file
# (DELTA_QA_APP_URL in WORDPRESS_CONFIG_EXTRA).
#
# What every CMS of the test gives its caller: E2E_CMS, the CMS as the contract names it; site_ready; the steps of
# the admin; extension_updated, and the extension it updates, UPDATED_EXTENSION, from the version UPDATED_FROM.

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

# An extension in an older version, so that WordPress has an update for it.
older_plugin_installed() {
  wp_cli plugin install akismet --version="$UPDATED_FROM" --force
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
}

# The extension installed older is updated, as from the admin; WP-Cron then says it to Delta-QA.
plugin_updated() {
  wp_cli plugin update akismet
  if ! wp_cli cron event list --fields=hook --format=csv | grep -q '^delta_qa_send_update$'; then
    echo "FAIL: the update planned no call to Delta-QA" >&2
    return 1
  fi
  wp_cli cron event run --due-now
  local failure
  failure=$(wp_cli option get delta_qa_update_failure 2>/dev/null || true)
  if [[ -n "$failure" ]]; then
    echo "FAIL: the plugin says: $failure" >&2
    return 1
  fi
}

extension_updated() {
  plugin_updated
}
