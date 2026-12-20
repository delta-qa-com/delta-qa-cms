#!/usr/bin/env bash
# The browser of the end-to-end test, sourced by the steps of each CMS: curl, run in the network of the container of
# the CMS, with its cookies. The CMS answers at http://localhost there, and so do the stand-in for Delta-QA and the
# mock of the contract.
#
# The caller sets E2E_COMPOSE, the command of its compose project as an array, and E2E_SERVICE, the service of the CMS.

COOKIES=/tmp/e2e-cookies

in_site() {
  "${E2E_COMPOSE[@]}" exec -T -e HOME=/tmp "$E2E_SERVICE" "$@"
}

# curl in the network of the CMS, its cookies kept; never follows a redirect.
browser() {
  in_site curl -sS -b "$COOKIES" -c "$COOKIES" "$@"
}

# The address a page sends the browser to: fails when it sends it nowhere.
redirect_of() {
  local location
  location=$(browser -o /dev/null -w '%{redirect_url}' "$1")
  if [[ -z "$location" ]]; then
    echo "FAIL: $1 sends the browser nowhere" >&2
    return 1
  fi
  printf '%s' "$location"
}

wait_for() {
  local what=$1 url=$2
  for _ in $(seq 1 120); do
    if in_site curl -s -o /dev/null "$url"; then
      return 0
    fi
    sleep 1
  done
  echo "FAIL: $what does not answer at $url" >&2
  return 1
}
