#!/bin/bash
# Construit un faux paquet 1.9.0 à partir du code actuel, avec son manifeste.
set -e
S=$(cd "$(dirname "$0")" && pwd); W=$S/wordpress; T=$S/build
rm -rf $T $W/upd/pont-mcp-plus.zip && mkdir -p $T $W/upd && cp -r /home/user/PHP/pont-mcp-plus $T/
sed -i "s/^ \* Version:           .*/ * Version:           1.9.0/; s/'PMCPP_VERSION', '[0-9.]*'/'PMCPP_VERSION', '1.9.0'/" $T/pont-mcp-plus/pont-mcp-plus.php
(cd $T && zip -qr $W/upd/pont-mcp-plus.zip pont-mcp-plus)
SHA=$(sha256sum $W/upd/pont-mcp-plus.zip | cut -d' ' -f1)
printf '{"version":"1.9.0","package":"http://localhost:8099/upd/pont-mcp-plus.zip","sha256":"%s","changelog":"Version de test"}' $SHA > $W/upd/pont-mcp-plus.json
rm -rf $W/wp-content/plugins/pont-mcp-plus $W/wp-content/uploads/pont-mcp-plus-backups
cp -r /home/user/PHP/pont-mcp-plus $W/wp-content/plugins/
