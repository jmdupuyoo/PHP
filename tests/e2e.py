"""Test de bout en bout : parcours OAuth comme claude.ai, puis appels d'outils MCP."""
import base64, hashlib, json, re, secrets, sys
from urllib.parse import urlparse, parse_qs
import requests

BASE = "http://localhost:8099"
s = requests.Session(); s.trust_env = False

def ok(cond, msg):
    print(("OK   " if cond else "ÉCHEC ") + msg)
    if not cond:
        sys.exit(1)

MCP = BASE + "/wp-json/pont-mcp-plus/v1/mcp"

# 1. Appel sans jeton -> 401 + WWW-Authenticate
r = s.post(MCP, json={"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {}})
ok(r.status_code == 401 and "resource_metadata" in r.headers.get("WWW-Authenticate", ""), "401 + WWW-Authenticate")
rm = re.search(r'resource_metadata="([^"]+)"', r.headers["WWW-Authenticate"]).group(1)
prm = s.get(rm).json()
ok(prm["resource"] == MCP, "métadonnées de la ressource protégée")
asm = s.get(BASE + "/.well-known/oauth-authorization-server").json()
ok(asm["issuer"] == BASE and "S256" in asm["code_challenge_methods_supported"], "métadonnées du serveur d'autorisation (/.well-known)")
ok(s.get(BASE + "/.well-known/oauth-protected-resource").json()["resource"] == MCP, "/.well-known/oauth-protected-resource")

# 2. Enregistrement dynamique
bad = s.post(asm["registration_endpoint"], json={"client_name": "x", "redirect_uris": ["https://evil.example/cb"]})
ok(bad.status_code == 400, "adresse de retour non autorisée refusée")
REDIRECT = "https://claude.ai/api/mcp/auth_callback"
reg = s.post(asm["registration_endpoint"], json={"client_name": "Claude", "redirect_uris": [REDIRECT], "token_endpoint_auth_method": "none"}).json()
cid = reg["client_id"]
ok(cid.startswith("pmcpp_"), "client enregistré")

# 3. Autorisation : redirection vers la connexion, connexion, consentement
verifier = secrets.token_urlsafe(48)
challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).rstrip(b"=").decode()
params = {"response_type": "code", "client_id": cid, "redirect_uri": REDIRECT, "state": "xyz", "code_challenge": challenge, "code_challenge_method": "S256", "resource": MCP}
r = s.get(asm["authorization_endpoint"], params=params, allow_redirects=False)
ok(r.status_code == 302 and "wp-login.php" in r.headers["Location"], "redirection vers wp-login")
s.get(BASE + "/wp-login.php")
r = s.post(BASE + "/wp-login.php", data={"log": "admin", "pwd": "admin", "wp-submit": "Se connecter", "testcookie": "1"}, allow_redirects=False)
ok(r.status_code == 302, "connexion administrateur")
r = s.get(asm["authorization_endpoint"], params=params, allow_redirects=False)
ok(r.status_code == 200 and "Autoriser" in r.text, "écran de consentement")
nonce = re.search(r'name="_pmcpp_nonce" value="([^"]+)"', r.text).group(1)
form = dict(params, _pmcpp_nonce=nonce, decision="allow")
r = s.post(asm["authorization_endpoint"], data=form, allow_redirects=False)
loc = r.headers.get("Location", "")
ok(r.status_code == 302 and loc.startswith(REDIRECT), "redirection vers claude.ai avec code")
q = parse_qs(urlparse(loc).query)
ok(q["state"] == ["xyz"], "state conservé")
code = q["code"][0]

# 4. Échange du code
t = requests.Session(); t.trust_env = False
bad = t.post(asm["token_endpoint"], data={"grant_type": "authorization_code", "code": code, "redirect_uri": REDIRECT, "client_id": cid, "code_verifier": "mauvais"})
ok(bad.status_code == 400, "PKCE erroné refusé (et code consommé)")
# Le code est à usage unique : on refait une autorisation.
r = s.post(asm["authorization_endpoint"], data=form, allow_redirects=False)
code = parse_qs(urlparse(r.headers["Location"]).query)["code"][0]
tok = t.post(asm["token_endpoint"], data={"grant_type": "authorization_code", "code": code, "redirect_uri": REDIRECT, "client_id": cid, "code_verifier": verifier}).json()
ok("access_token" in tok and "refresh_token" in tok, "jetons délivrés")
again = t.post(asm["token_endpoint"], data={"grant_type": "authorization_code", "code": code, "redirect_uri": REDIRECT, "client_id": cid, "code_verifier": verifier})
ok(again.status_code == 400, "code réutilisé refusé")
ref = t.post(asm["token_endpoint"], data={"grant_type": "refresh_token", "refresh_token": tok["refresh_token"], "client_id": cid}).json()
ok("access_token" in ref, "renouvellement du jeton")
ok(t.post(asm["token_endpoint"], data={"grant_type": "refresh_token", "refresh_token": tok["refresh_token"], "client_id": cid}).status_code == 400, "ancien jeton de renouvellement invalidé (rotation)")
ACCESS = ref["access_token"]

# 5. MCP
m = requests.Session(); m.trust_env = False
m.headers["Authorization"] = "Bearer " + ACCESS
n = [0]
def rpc(method, params=None):
    n[0] += 1
    r = m.post(MCP, json={"jsonrpc": "2.0", "id": n[0], "method": method, "params": params or {}})
    assert r.status_code == 200, (r.status_code, r.text[:500])
    return r.json()
def tool(_tool, **args):
    res = rpc("tools/call", {"name": _tool, "arguments": args})["result"]
    txt = res["content"][0]["text"]
    if res.get("isError"):
        return ("ERREUR", txt)
    try:
        return json.loads(txt)
    except ValueError:
        return txt

init = rpc("initialize", {"protocolVersion": "2025-06-18", "capabilities": {}, "clientInfo": {"name": "test", "version": "1"}})
ok(init["result"]["protocolVersion"] == "2025-06-18" and "Annuaires" in init["result"]["instructions"], "initialize")
ok(m.post(MCP, json={"jsonrpc": "2.0", "method": "notifications/initialized"}).status_code == 202, "notification -> 202")
tools = [x["name"] for x in rpc("tools/list")["result"]["tools"]]
print("     %d outils : %s" % (len(tools), ", ".join(tools)))
ok(len(tools) >= 35, "tools/list")

ov = tool("site_overview")
ok(ov["access_level"] == "Complet", "site_overview (WP %s)" % ov["wordpress"])

pages = tool("directory_list_pages")
ok(len(pages) == 1 and pages[0]["entries"] == 6, "directory_list_pages : %s" % json.dumps(pages, ensure_ascii=False))
PID = pages[0]["id"]

ent = tool("directory_get_entries", id=PID)
print("     départements :", [(d["name"], d["section"], d["entries"]) for d in ent["departments"]])
for e in ent["entries"]:
    print("     -", e["key"], "|", e["department"], "|", e["name"], "|", e["links"])
var = tool("directory_get_entries", id=PID, department="83")
ok(var["count"] == 1 and var["entries"][0]["name"] == "CFPPA de Hyères", "filtre département par code (premier « Var (83) »)")

audit = tool("directory_audit", id=PID)
if isinstance(audit, tuple): print(audit); sys.exit(1)
print("     audit :", json.dumps(audit["summary"], ensure_ascii=False))
for p in audit["problems"]:
    print("       ", p["name"], "->", p["verdict"], [(l.get("status"), l.get("detail"), l.get("final_url")) for l in p["links"]])
ok("casse" in audit["summary"] or "injoignable" in audit["summary"], "l'audit détecte les liens morts")

# Modifications
dry = tool("directory_update_entry", id=PID, key="bee-academy", old_url="https://beeacademy.fr/", new_url="https://www.beeacademy.fr/formation/", dry_run=True)
print(dry); ok(isinstance(dry, dict) and dry.get("dry_run") is True, "simulation (dry_run)")
r1 = tool("directory_update_entry", id=PID, key="bee-academy", old_url="https://beeacademy.fr/", new_url="https://www.beeacademy.fr/formation/", note="test")
ok(r1.get("changed"), "remplacement d'un lien")
be = tool("directory_get_entries", id=PID, search="bee academy", include_html=True)["entries"][0]
print("     ", be["html"])
ok(be["links"] == ["https://www.beeacademy.fr/formation/"] and "https://www.beeacademy.fr/formation<" in be["html"], "lien et texte du lien mis à jour")

r2 = tool("directory_add_entry", id=PID, department="Département des Alpes-Maritimes (06)", section="Ruchers écoles", name="Rucher école de Nice", description="Formation sur deux saisons, cours le dimanche matin.", url="https://exemple-rucher-nice.fr/")
ok(r2.get("changed"), "ajout d'une fiche dans un nouveau département : " + "; ".join(r2.get("done", [r2])))
r3 = tool("directory_add_entry", id=PID, department="Var", section="Ruchers écoles", name="Rucher école de Fréjus", description="<p>Initiation.</p><p>Cours le mercredi.</p>")
ok(r3.get("changed"), "ajout dans un département existant : " + "; ".join(r3.get("done", [r3])))
r4 = tool("directory_remove_entry", id=PID, key="rucher-ecole-de-marseille", note="site fermé")
ok(r4.get("changed") and "retiré" in r4["done"][0], "suppression + département vide retiré : " + r4["done"][0])
r5 = tool("directory_update_entry", id=PID, key="epl-de-borgo", url="https://www.epl-borgo.fr/formations/")
ok(r5.get("changed"), "changement d'URL seule")
r6 = tool("directory_move_entry", id=PID, key="rucher-ecole-de-frejus", department="Alpes-Maritimes", section="Ruchers écoles")
ok(r6.get("changed"), "déplacement : " + r6["done"][0])
r7 = tool("directory_apply_changes", id=PID, operations=[
    {"action": "update", "key": "cfppa-de-hyeres", "name": "CFPPA de Hyères (Agricampus)"},
    {"action": "remove", "key": "rucher-ecole-de-toulon", "note": "test"},
])
ok(r7.get("changed") and len(r7["done"]) == 2, "lot d'opérations")
ok("Texte de conclusion" in tool("get_content", id=PID)["content"], "la conclusion de la page survit à la suppression de la dernière fiche")
err = tool("directory_remove_entry", id=PID, key="inexistant")
ok(err[0] == "ERREUR", "fiche inconnue -> erreur claire")

after = tool("directory_get_entries", id=PID)
print("     après :", [(d["name"], d["section"], d["entries"]) for d in after["departments"]])
for e in after["entries"]:
    print("     -", e["key"], "|", e["department"], "|", e["name"], "|", e["links"])

revs = tool("list_revisions", id=PID)
ok(len(revs["revisions"]) >= 7, "révisions conservées (%d)" % len(revs["revisions"]))
log = tool("activity_log", limit=5)
ok(len(log) == 5, "journal : " + log[0]["summary"][:120])

# Restauration de la version d'origine
oldest = revs["revisions"][-1]["revision_id"]
tool("restore_revision", revision_id=oldest)
ok(tool("directory_get_entries", id=PID)["count"] == 6, "restauration de la version d'origine")

# Rédaction
art = tool("create_content", title="Préparer ses ruches pour l'hiver", format="markdown", content="## Introduction\n\nL'hiver est une période **critique** pour la colonie.\n\n- Vérifier les réserves\n- Réduire l'entrée\n\n> Une colonie forte passe mieux l'hiver.\n\nVoir [notre formation](https://apiculture.idlwt.com/).", categories=["Conseils"], tags=["hivernage"])
ok(art["status"] == "draft", "création d'un article en brouillon (Markdown)")
c = tool("get_content", id=art["id"])
print("     ", c["content"].replace("\n", " ")[:400])
ok("<!-- wp:heading -->" in c["content"] and "<!-- wp:list -->" in c["content"] and "<!-- wp:quote -->" in c["content"], "Markdown converti en blocs Gutenberg")
ok(tool("replace_in_content", id=art["id"], search="critique", replace="délicate")["replaced"] == 1, "replace_in_content")
ok(tool("replace_in_content", id=art["id"], search="la", replace="LA")[0] == "ERREUR", "replace_in_content refuse un nombre d'occurrences inattendu")
seo = tool("update_seo", id=art["id"], title="Hivernage des ruches : le guide", description="Comment préparer vos colonies d'abeilles pour l'hiver : réserves, entrée, traitement.")
ok(seo["provider"] == "pontmcp", "update_seo")
aud = tool("seo_audit", id=art["id"])
print("     audit SEO :", aud["issues"])
found = tool("find_in_content", search="beeacademy.fr")
ok(len(found) == 1, "find_in_content")
ok(tool("update_custom_css", css=".x{color:red}")["length"] > 0, "update_custom_css")
html = tool("fetch_site_url", url="/formation-apiculture-paca/", text_only=True)
ok(html["status"] == 200 and "Bee Academy" in html["content"], "fetch_site_url")
ext = tool("fetch_site_url", url="https://example.com/")
ok(ext[0] == "ERREUR", "fetch_site_url refuse un site externe")

# Niveau d'accès « lecture seule »
import subprocess
subprocess.run(["php", "-r", "require 'wordpress/wp-load.php'; PMCPP_Settings::update(array('access_level'=>'read'));"], check=True, capture_output=True)
names = [x["name"] for x in rpc("tools/list")["result"]["tools"]]
ok("create_content" not in names and "directory_get_entries" in names, "lecture seule : %d outils, aucun outil d'écriture" % len(names))
ok(tool("directory_remove_entry", id=PID, key="bee-academy")[0] == "ERREUR", "lecture seule : écriture refusée")
subprocess.run(["php", "-r", "require 'wordpress/wp-load.php'; PMCPP_Settings::update(array('access_level'=>'full'));"], check=True, capture_output=True)
print("FIN : tous les tests sont passés")
