#!/usr/bin/env bash
# The end-to-end test of the WordPress plugin or of the Drupal module, against a stand-in for Delta-QA served by the
# contract:
#
#   bash e2e/run.sh [wordpress|drupal]    wordpress when none is named
#
#   1. the CMS starts with the extension as it ships;
#   2. the admin connects the site in one window — the stand-in says yes —, and the extension creates the site, lists
#      its pages and verifies it;
#   3. an extension of the site is updated, the cron of the CMS runs, and the extension says the update to Delta-QA;
#   4. the extension is deleted from the site: it withdraws its access at Delta-QA and leaves nothing behind.
#
# Every call the extension makes to the CMS API passes through a mock of contract/openapi/v1.yaml, which refuses a
# call the contract does not describe. Needs Docker. KEEP=1 leaves the containers running afterwards.
set -euo pipefail

here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
# The title of the site, with what HTML escapes: the extension says it to Delta-QA as it was typed.
SITE_NAME="GoodDeal d'ici & d'ailleurs"
# The stand-in for Delta-QA, in the network of the CMS.
DELTA_QA_APP_URL=http://localhost:8090
case "${1:-wordpress}" in
  wordpress)
    E2E_COMPOSE=(docker compose -f "$here/compose.yaml")
    # shellcheck source=wordpress/steps.sh source-path=SCRIPTDIR
    source "$here/wordpress/steps.sh"
    ;;
  drupal)
    E2E_COMPOSE=(docker compose -f "$here/drupal/compose.yaml")
    # shellcheck source=drupal/steps.sh source-path=SCRIPTDIR
    source "$here/drupal/steps.sh"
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

echo "▶ The CMS ($E2E_CMS), its extension as it ships, the stand-in for Delta-QA"
"${E2E_COMPOSE[@]}" down -v --remove-orphans >/dev/null 2>&1 || true
"${E2E_COMPOSE[@]}" up -d --build --quiet-pull
site_ready
wait_for "the mock of the contract" "http://127.0.0.1:4010/sites/probe"
wait_for "the stand-in for Delta-QA" "$DELTA_QA_APP_URL/.well-known/oauth-authorization-server"

echo "▶ The admin connects the site to Delta-QA"
admin_sign_in
authorize=$(connect_window)
if [[ "$authorize" != "$DELTA_QA_APP_URL/oauth/authorize?"* ]]; then
  echo "FAIL: the window opens $authorize, not the authorization of Delta-QA" >&2
  exit 1
fi
window_returns "$(redirect_of "$authorize")"
admin_says_linked
registered
called POST '/sites' 201 ".cms == \"$E2E_CMS\" and .url == \"http://localhost/\" and .name == $(jq -cn --arg n "$SITE_NAME" '$n')"
called PUT '/sites/[^/]+/pages' 204 'length >= 1'
called POST '/sites/[^/]+/verifications' 202

echo "▶ An extension of the site is updated"
extension_updated
called POST '/sites/[^/]+/updates' 202 \
  ".kind == \"EXTENSION\" and .automatic == false and any(.items[]; .from == \"$UPDATED_FROM\" and .to != \"$UPDATED_FROM\")"

echo "▶ The extension is deleted from the site"
extension_deleted
if ! calls | jq -e -s 'any(.[]; .path == "/oauth/revoke" and .status == 200)' >/dev/null; then
  echo "FAIL: the access of the site was not withdrawn at Delta-QA" >&2
  exit 1
fi
echo "ok: POST /oauth/revoke → 200"

echo "✅ The extension links the site, has it verified, says its updates, and leaves nothing once deleted"
