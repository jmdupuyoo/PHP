#!/bin/bash
# Publie une nouvelle version de Pont MCP+ sur GitHub (release + fichier pont-mcp-plus.zip + empreinte SHA-256).
# Les sites équipés de Pont MCP+ >= 1.1.0 la détectent ensuite tout seuls.
# Usage : tools/release.sh "Notes de version"
set -euo pipefail
cd "$(dirname "$0")/.."
REPO="${REPO:-jmdupuyoo/PHP}"
VERSION=$(sed -n "s/.*'PMCPP_VERSION', '\([0-9.]*\)'.*/\1/p" pont-mcp-plus/pont-mcp-plus.php)
HEADER=$(sed -n 's/^ \* Version: *\([0-9.]*\).*/\1/p' pont-mcp-plus/pont-mcp-plus.php)
[ "$VERSION" = "$HEADER" ] || { echo "Versions incohérentes : $VERSION / $HEADER"; exit 1; }
NOTES="${1:-Version $VERSION}"
BRANCH=$(git rev-parse --abbrev-ref HEAD)

mkdir -p dist && rm -f dist/pont-mcp-plus.zip
zip -qr dist/pont-mcp-plus.zip pont-mcp-plus -x '*.DS_Store'
SHA=$(sha256sum dist/pont-mcp-plus.zip | cut -d' ' -f1)
echo "Version $VERSION — SHA-256 $SHA"

BODY=$(printf '%s\n\nsha256: %s\n' "$NOTES" "$SHA")
RELEASE_ID=$(gh api "repos/$REPO/releases" -f tag_name="v$VERSION" -f target_commitish="$BRANCH" \
  -f name="Pont MCP+ $VERSION" -f body="$BODY" -F draft=false -F prerelease=false --jq .id)
gh api -X POST "https://uploads.github.com/repos/$REPO/releases/$RELEASE_ID/assets?name=pont-mcp-plus.zip" \
  -H "Content-Type: application/zip" --input dist/pont-mcp-plus.zip --jq '.name + " (" + (.size|tostring) + " octets)"'
echo "Publiée : https://github.com/$REPO/releases/tag/v$VERSION"
