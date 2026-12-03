"""Test de la mise à jour autonome : manifeste local, empreinte, installation, retour arrière."""
import json, subprocess, sys, requests

BASE = "http://localhost:8099"
MCP = BASE + "/wp-json/pont-mcp-plus/v1/mcp"

def php(code):
    return subprocess.run(["php", "-r", "require 'wordpress/wp-load.php'; " + code], capture_output=True, text=True, check=True).stdout.strip()

def ok(cond, msg):
    print(("OK   " if cond else "ÉCHEC ") + msg)
    if not cond:
        sys.exit(1)

token = php(r"""
$t = wp_generate_password(64,false,false); $all = PMCPP_OAuth::tokens();
$all[hash('sha256',$t)] = array('type'=>'access','client_id'=>'test','user_id'=>1,'expires'=>time()+3600,'created'=>time());
update_option(PMCPP_OAuth::TOKENS_OPTION,$all,false);
PMCPP_Settings::update(array('update_source'=>'manifest','update_manifest'=>'http://localhost:8099/upd/pont-mcp-plus.json','access_level'=>'full','allow_self_update'=>1));
delete_site_transient(PMCPP_Updater::CACHE); echo $t;""")

s = requests.Session(); s.trust_env = False
s.headers["Authorization"] = "Bearer " + token
def tool(name, **args):
    r = s.post(MCP, json={"jsonrpc": "2.0", "id": 1, "method": "tools/call", "params": {"name": name, "arguments": args}}, timeout=120)
    res = r.json()["result"]
    txt = res["content"][0]["text"]
    if res.get("isError"):
        return ("ERREUR", txt)
    try:
        return json.loads(txt)
    except ValueError:
        return txt

v = tool("connector_version", refresh=True)
print("    ", v)
ok(v["installed"] == "1.3.2" and v["latest"] == "1.9.0" and v["update_available"], "nouvelle version détectée")

# Intégration au tableau de bord WordPress
dash = php("$t = PMCPP_Updater::inject_update(new stdClass); echo isset($t->response['pont-mcp-plus/pont-mcp-plus.php']) ? $t->response['pont-mcp-plus/pont-mcp-plus.php']->new_version : 'non';")
ok(dash == "1.9.0", "mise à jour proposée dans Tableau de bord › Mises à jour")

# Empreinte falsifiée -> refus
good = open("wordpress/upd/pont-mcp-plus.json").read()
open("wordpress/upd/pont-mcp-plus.json", "w").write(json.dumps(dict(json.loads(good), sha256="0" * 64)))
php("delete_site_transient(PMCPP_Updater::CACHE);")
bad = tool("connector_update")
ok(bad[0] == "ERREUR" and "SHA-256" in bad[1], "empreinte incorrecte refusée : " + bad[1][:90])
open("wordpress/upd/pont-mcp-plus.json", "w").write(good)
php("delete_site_transient(PMCPP_Updater::CACHE);")

up = tool("connector_update")
print("    ", up)
ok(isinstance(up, dict) and up["installed"] == "1.9.0" and up["previous"] == "1.3.2", "mise à jour installée par Claude")
ok("1.9.0" in open("wordpress/wp-content/plugins/pont-mcp-plus/pont-mcp-plus.php").read(), "fichiers remplacés sur le disque")
ok(php("echo is_plugin_active('pont-mcp-plus/pont-mcp-plus.php') ? 'actif' : 'inactif';") == "actif", "extension toujours active")

v2 = tool("connector_version")
ok(v2["installed"] == "1.9.0" and len(v2["backups"]) == 1 and not v2.get("update_available"), "nouvelle version en service, sauvegarde de la 1.3.2 conservée")
ok(tool("connector_update") == "Pont MCP+ est déjà à jour (version 1.9.0).", "pas de réinstallation inutile")
ok(isinstance(tool("directory_list_pages"), list), "les autres outils fonctionnent après la mise à jour")

rb = tool("connector_rollback")
print("    ", rb)
ok(isinstance(rb, dict) and rb["installed"] == "1.3.2", "retour arrière vers la 1.3.2")
ok("'PMCPP_VERSION', '1.3.2'" in open("wordpress/wp-content/plugins/pont-mcp-plus/pont-mcp-plus.php").read(), "fichiers de la 1.3.2 restaurés")
ok(tool("connector_version")["installed"] == "1.3.2", "1.0.1 en service")

php("PMCPP_Settings::update(array('allow_self_update'=>0));")
ok(tool("connector_update")[0] == "ERREUR", "mise à jour refusée quand l'option est désactivée")
php("PMCPP_Settings::update(array('allow_self_update'=>1, 'update_source'=>'github'));")
print("FIN : tous les tests de mise à jour sont passés")
