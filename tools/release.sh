#!/bin/bash
# Publie une nouvelle version de Pont MCP+ : construit dist/pont-mcp-plus.zip et dist/pont-mcp-plus.json
# (version, empreinte SHA-256, notes), puis les pousse sur la branche. Les sites équipés de Pont MCP+ >= 1.2.0
# lisent ces fichiers dans le dépôt et proposent la mise à jour d'eux-mêmes.
# Usage : tools/release.sh "Notes de version"
set -euo pipefail
cd "$(dirname "$0")/.."
VERSION=$(sed -n "s/.*'PMCPP_VERSION', '\([0-9.]*\)'.*/\1/p" pont-mcp-plus/pont-mcp-plus.php)
HEADER=$(sed -n 's/^ \* Version: *\([0-9.]*\).*/\1/p' pont-mcp-plus/pont-mcp-plus.php)
[ "$VERSION" = "$HEADER" ] || { echo "Versions incohérentes : $VERSION / $HEADER"; exit 1; }
NOTES="${1:-Version $VERSION}"
BRANCH=$(git rev-parse --abbrev-ref HEAD)

mkdir -p dist && rm -f dist/pont-mcp-plus.zip
zip -qrX dist/pont-mcp-plus.zip pont-mcp-plus -x '*.DS_Store'
SHA=$(sha256sum dist/pont-mcp-plus.zip | cut -d' ' -f1)
python3 -c 'import json,sys,datetime; print(json.dumps({"version": sys.argv[1], "sha256": sys.argv[2], "changelog": sys.argv[3], "published": datetime.datetime.now(datetime.timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")}, ensure_ascii=False, indent=2))' "$VERSION" "$SHA" "$NOTES" > dist/pont-mcp-plus.json
echo "Version $VERSION — SHA-256 $SHA"

git add dist/pont-mcp-plus.zip dist/pont-mcp-plus.json
git commit -q -m "Publication de Pont MCP+ $VERSION" -m "$NOTES" || true
git push -q origin "$BRANCH"
echo "Publiée sur la branche $BRANCH"
