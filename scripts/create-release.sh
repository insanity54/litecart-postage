#!/usr/bin/env bash
# Create a GitHub release (tag + zip asset) for the version at HEAD, via gh.
# Called by the Husky pre-push hook. The commit must exist on the remote
# before a tag can point at it, so this pushes the branch first
# (--no-verify avoids recursing into this hook), then creates the release.
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

module_file="includes/modules/shipping/sm_usps_first_class.inc.php"
version=$(git show "HEAD:$module_file" | grep -oE "public \\\$version = '[0-9]+\.[0-9]+\.[0-9]+'" | head -1 | grep -oE '[0-9]+\.[0-9]+\.[0-9]+')
tag="v$version"

if ! command -v gh >/dev/null 2>&1; then
  echo "warning: gh not found; skipping GitHub release $tag" >&2
  exit 0
fi

if ! gh auth status >/dev/null 2>&1; then
  echo "warning: gh is not authenticated; skipping GitHub release $tag" >&2
  exit 0
fi

if gh release view "$tag" >/dev/null 2>&1; then
  echo "GitHub release $tag already exists; skipping."
  exit 0
fi

# Work out which branch is being pushed (pre-push feeds refs on stdin).
remote_ref=""
while read -r _local_ref _local_sha ref _remote_sha; do
  case "$ref" in
    refs/heads/*) remote_ref="$ref"; break ;;
  esac
done
if [ -z "$remote_ref" ]; then
  branch=$(git branch --show-current)
  if [ -z "$branch" ]; then
    echo "warning: cannot determine branch being pushed; skipping GitHub release $tag" >&2
    exit 0
  fi
  remote_ref="refs/heads/$branch"
fi

head_sha=$(git rev-parse HEAD)

echo "Pushing $remote_ref so release $tag can target $head_sha ..."
git push --no-verify origin "$head_sha:$remote_ref"

zip="litecart-postage-$tag.zip"
trap 'rm -f "$zip"' EXIT

git archive --format=zip --output="$zip" HEAD \
  includes/modules/shipping/sm_usps_first_class.inc.php \
  vmods \
  assets \
  README.md

echo "Creating GitHub release $tag ..."
gh release create "$tag" "$zip" \
  --title "$tag" \
  --target "$head_sha" \
  --generate-notes

echo "Created GitHub release $tag"
