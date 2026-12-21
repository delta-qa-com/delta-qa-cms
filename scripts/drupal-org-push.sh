#!/usr/bin/env bash
# Pushes the Drupal module to its project on Drupal.org, whose git repository holds packages/drupal alone: the history
# of that directory (git subtree split) goes to the branch 1.0.x, and the version given goes to a tag on it. The
# release is then made on Drupal.org: « Add release » on the project page, on that tag.
#
# The workflow drupal-org.yml runs it at each tag drupal-<version> pushed to GitHub; it also runs on a computer whose
# SSH key is known to Drupal.org.
#
#   bash scripts/drupal-org-push.sh 1.0.0
#
# The working tree must be clean: what is pushed is the commit checked out, nothing else.
set -euo pipefail

readonly remote=git@git.drupal.org:project/delta_qa.git
readonly branch=1.0.x

if [[ $# -ne 1 ]]; then
  echo "Usage: bash scripts/drupal-org-push.sh <version>   (1.0.0, 1.0.1-beta1…)" >&2
  exit 2
fi
version=$1
# A version of Drupal.org on the branch 1.0.x: 1.0.<patch>, with an optional alpha, beta or rc suffix.
if [[ ! "$version" =~ ^1\.0\.[0-9]+(-(alpha|beta|rc)[0-9]+)?$ ]]; then
  echo "Not a version of the branch $branch: $version (1.0.0, 1.0.1-beta1…)" >&2
  exit 2
fi

repo=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
cd "$repo"

if [[ -n "$(git status --porcelain)" ]]; then
  echo "The working tree is not clean: commit or remove the changes first." >&2
  git status --short >&2
  exit 1
fi

echo "▶ The history of packages/drupal, split from $(git rev-parse --short HEAD)"
split=$(git subtree split --prefix=packages/drupal HEAD)

echo "▶ $split to the branch $branch and the tag $version of $remote"
git push "$remote" "$split:refs/heads/$branch" "$split:refs/tags/$version"

echo "✓ Pushed. On Drupal.org: « Add release » on the tag $version."
