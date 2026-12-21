#!/usr/bin/env bash
# The end-to-end test of the WordPress plugin or of the Drupal module, against a stand-in for Delta-QA served by the
# contract:
#
#   bash e2e/run.sh [wordpress|drupal]    wordpress when none is named
#
#   1. the CMS starts with the extension as it ships;
#   2. the admin connects the site in one window — the stand-in says yes —, and the extension creates the site, lists
#      its pages and verifies it;
#   3. an extension of the site is updated, the cron of the CMS runs, and the extension says the update to Delta-QA.
#
# Every call the extension makes to the CMS API passes through a mock of contract/openapi/v1.yaml, which refuses a
# call the contract does not describe. Needs Docker. KEEP=1 leaves the containers running afterwards.
set -euo pipefail

here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
# The title of the site, with what HTML escapes: the extension says it to Delta-QA as it was typed.
SITE_NAME="Bougies d'ici & d'ailleurs"
case "${1:-wordpress}" in
  wordpress)
    E2E_COMPOSE=(docker compose -f "$here/compose.yaml")
    # shellcheck source=wordpress/steps.sh source-path=SCRIPTDIR
    source "$here/wordpress/steps.sh"
    cms=WORDPRESS
    site_ready() { wordpress_install && older_plugin_installed; }
    extension_updated() { plugin_updated; }
    older=5.3
    ;;
  drupal)
    E2E_COMPOSE=(docker compose -f "$here/drupal/compose.yaml")
    # shellcheck source=drupal/steps.sh source-path=SCRIPTDIR
    source "$here/drupal/steps.sh"
    cms=DRUPAL
    site_ready() { drupal_install; }
    extension_updated() { module_updated_with_composer; }
    older=8.x-1.17
    ;;
  *)
    echo "Unknown CMS: $1 (wordpress, drupal)" >&2
    exit 2
    ;;
esac

calls() {
  "${E2E_COMPOSE[@]}" exec -T fake-delta-qa cat /tmp/fake-delta-qa.log
}

finish() {
  local status=$?
  if [[ $status -ne 0 ]]; then
    echo "--- calls received by the stand-in"
    calls || true
    echo "--- logs"
    "${E2E_COMPOSE[@]}" logs --no-color --tail=80 || true
  fi
  if [[ "${KEEP:-}" != 1 ]]; then
    "${E2E_COMPOSE[@]}" down -v --remove-orphans >/dev/null 2>&1 || true
  fi
  exit "$status"
}
trap finish EXIT

# Asserts one call reached the CMS API: method, path (an extended regular expression), status, and a jq test of its
# body.
called() {
  local method=$1 path=$2 status=$3 body=${4:-true}
  if ! calls | jq -e -s --arg m "$method" --arg p "^/api/cms/v1$path\$" --argjson s "$status" \
      "any(.[]; .method == \$m and (.path | test(\$p)) and .status == \$s and .bearer and (.body | $body))" >/dev/null; then
    echo "FAIL: no $method $path answered $status with a body where $body" >&2
    return 1
  fi
  echo "ok: $method $path → $status"
}

# The client the extension registered at the authorization server carries the title of the site, as it was typed.
registered() {
  if ! calls | jq -e -s --arg n "$SITE_NAME" \
      'any(.[]; .method == "POST" and .path == "/oauth/register" and .status == 201 and .body.client_name == $n)' >/dev/null; then
    echo "FAIL: no client registered under the name « $SITE_NAME »" >&2
    return 1
  fi
  echo "ok: POST /oauth/register → 201, named « $SITE_NAME »"
}

echo "▶ The CMS ($cms), its extension as it ships, the stand-in for Delta-QA"
"${E2E_COMPOSE[@]}" down -v --remove-orphans >/dev/null 2>&1 || true
"${E2E_COMPOSE[@]}" up -d --build --quiet-pull
site_ready
wait_for "the mock of the contract" "http://127.0.0.1:4010/sites/probe"
wait_for "the stand-in for Delta-QA" "http://localhost:8090/.well-known/oauth-authorization-server"

echo "▶ The admin connects the site to Delta-QA"
admin_sign_in
authorize=$(connect_window)
if [[ "$authorize" != "http://localhost:8090/oauth/authorize?"* ]]; then
  echo "FAIL: the window opens $authorize, not the authorization of Delta-QA" >&2
  exit 1
fi
window_returns "$(redirect_of "$authorize")"
admin_says_linked
registered
called POST '/sites' 201 ".cms == \"$cms\" and .url == \"http://localhost/\" and .name == $(jq -cn --arg n "$SITE_NAME" '$n')"
called PUT '/sites/[^/]+/pages' 204 'length >= 1'
called POST '/sites/[^/]+/verifications' 202

echo "▶ An extension of the site is updated"
extension_updated
called POST '/sites/[^/]+/updates' 202 \
  ".kind == \"EXTENSION\" and .automatic == false and any(.items[]; .from == \"$older\" and .to != \"$older\")"

echo "✅ The extension links the site, has it verified, and says its updates"
