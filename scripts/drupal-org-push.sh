#!/usr/bin/env bash
# Pushes the Drupal module to its project on Drupal.org, whose git repository holds the module alone, as it ships: the
# module built from the commit checked out (packages/drupal/scripts/build.sh, the core inside it) becomes one commit on
# top of the branch 1.0.x, and the version given a tag on that commit. The release is then made on Drupal.org:
# « Add release » on the project page, on that tag.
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

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

head=$(git rev-parse --short HEAD)
echo "▶ The module as it ships, built from $head"
git archive HEAD packages/core packages/drupal | tar -x -C "$work"
bash "$work/packages/drupal/scripts/build.sh" "$work/delta_qa"

echo "▶ One commit on top of the branch $branch of $remote"
git fetch --quiet "$remote" "refs/heads/$branch"
parent=$(git rev-parse FETCH_HEAD)
export GIT_INDEX_FILE="$work/index"
git --work-tree="$work/delta_qa" add --all
tree=$(git write-tree)
unset GIT_INDEX_FILE
# The author is the project: the runner of GitHub Actions has no git identity of its own.
commit=$(GIT_AUTHOR_NAME=Delta-QA GIT_AUTHOR_EMAIL=support@delta-qa.com GIT_COMMITTER_NAME=Delta-QA \
  GIT_COMMITTER_EMAIL=support@delta-qa.com git commit-tree "$tree" -p "$parent" -m "Delta-QA Safe Updates $version, from delta-qa-cms $head")

echo "▶ $commit to the branch $branch and the tag $version"
git push "$remote" "$commit:refs/heads/$branch" "$commit:refs/tags/$version"

echo "✓ Pushed. On Drupal.org: « Add release » on the tag $version."
