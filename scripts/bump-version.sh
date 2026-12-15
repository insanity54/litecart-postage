#!/usr/bin/env bash
# Bump the project version (semver) in the module and package.json.
# Default: patch (1.2.3 -> 1.2.4). Override with BUMP=major|minor|patch.
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

module_file="includes/modules/shipping/sm_usps_first_class.inc.php"

current=$(grep -oE "public \\\$version = '[0-9]+\.[0-9]+\.[0-9]+'" "$module_file" | head -1 | grep -oE '[0-9]+\.[0-9]+\.[0-9]+')
IFS='.' read -r major minor patch <<< "$current"

case "${BUMP:-patch}" in
  major) major=$((major + 1)); minor=0; patch=0 ;;
  minor) minor=$((minor + 1)); patch=0 ;;
  patch) patch=$((patch + 1)) ;;
  *) echo "BUMP must be major, minor, or patch (got: ${BUMP:-})" >&2; exit 1 ;;
esac

new="$major.$minor.$patch"

perl -i -pe "s/(public \\\$version = ')[0-9]+\.[0-9]+\.[0-9]+(')/\${1}$new\${2}/" "$module_file"

if [ -f package.json ]; then
  perl -i -pe "s/\"version\": \"[0-9]+\.[0-9]+\.[0-9]+\"/\"version\": \"$new\"/" package.json
fi

git add "$module_file"
if [ -f package.json ]; then
  git add package.json
fi

echo "Bumped version $current -> $new (${BUMP:-patch})"
