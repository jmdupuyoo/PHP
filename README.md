# Pont MCP+

Extension WordPress qui relie un site à Claude (claude.ai) par le protocole MCP. Elle reprend le
principe de Pont MCP (rédaction, pages, médias, SEO, CSS) et ajoute des outils pour notre travail
sur les annuaires de formations, un journal des actions et la restauration des versions.

Elle a d'abord été conçue pour **apiculture.idlwt.com**, mais elle fonctionne sur n'importe quel
site WordPress 5.6 ou plus récent (PHP 7.4 minimum). Testée sur WordPress 6.0.9 et 7.1.5.
Elle peut être installée à côté de Pont MCP : identifiant, adresses et réglages sont distincts.

## Installation

1. Téléchargez `dist/pont-mcp-plus.zip`.
2. Dans WordPress : **Extensions › Ajouter › Téléverser une extension**, choisissez le fichier, puis **Activer**.
3. Ouvrez **Réglages › Pont MCP+** et copiez l'adresse du connecteur, par exemple
   `https://apiculture.idlwt.com/wp-json/pont-mcp-plus/v1/mcp`.
4. Dans claude.ai : **Paramètres › Connecteurs › Ajouter un connecteur personnalisé**. Collez
   l'adresse, puis cliquez sur **Se connecter**. Une page de votre site s'ouvre : connectez-vous
   en tant qu'administrateur et cliquez sur **Autoriser**.

Si la connexion réussit mais que chaque appel répond « Authentification requise », votre
hébergeur bloque l'en-tête `Authorization`. Cliquez alors sur le bouton
**Corriger la transmission de l'en-tête Authorization** dans les réglages. L'extension tente
déjà cette correction à l'activation.

## Outils (67)

| Domaine | Outils |
|---|---|
| Site | `site_overview`, `list_plugins`, `theme_info`, `fetch_site_url`, `activity_log`, `list_menus`, `add_menu_item`, `delete_menu_item` |
| Contenus | `list_content`, `get_content` (brut, texte ou plan), `create_content`, `update_content`, `replace_in_content`, `find_in_content`, `trash_content`, `list_terms`, `create_term`, `get_meta`, `update_meta` |
| Révisions | `list_revisions`, `restore_revision` |
| Médias | `list_media` (y compris les images sans texte alternatif), `upload_media`, `update_media`, `insert_media`, `search_free_images` (Wikimedia Commons, avec licence et auteur) |
| SEO | `get_seo`, `update_seo`, `seo_audit`. Compatible Yoast, Rank Math et SEOPress ; sans extension SEO, Pont MCP+ affiche lui-même la méta description et les balises Open Graph |
| Design | `get_custom_css`, `update_custom_css`, `restore_custom_css` |
| Connecteur | `connector_version`, `connector_update`, `connector_rollback` |
| Redirections | `list_redirects`, `create_redirect` (301 par défaut, 302/307/308, 410 pour une page retirée ; plusieurs à la fois), `delete_redirect`, `test_redirect`. Appliquées par le site lui-même, sans autre extension ; boucles refusées, nombre de visites redirigées affiché dans Réglages › Pont MCP+ |
| Suivi d'audience | `get_tracking`, `set_tracking` (Google Analytics 4 ou Tag Manager, avec consentement) |
| Apparence | `create_menu`, `assign_menu_location`, `list_widgets`, `save_widget`, `remove_widget`, `list_customizer_settings`, `update_customizer_settings` |
| Extensions | `brevo_list_forms`, `brevo_get_form`, `brevo_save_form`, `list_snippets`, `save_snippet`, `set_snippet_active`, `insert_affiliate_link`, `list_languages`, `get_string_translations`, `update_string_translations` |
| Annuaires | `directory_list_pages`, `directory_get_entries`, `check_links`, `directory_audit`, `directory_update_entry`, `directory_add_entry`, `directory_remove_entry`, `directory_move_entry`, `directory_apply_changes` |

### Améliorations par rapport à Pont MCP

- **Rédaction** : le texte fourni en HTML ou en Markdown est converti en vrais blocs Gutenberg
  (titres, paragraphes, listes, citations, images, tableaux), modifiables bloc par bloc.
- **Filet de sécurité** : chaque modification crée une révision de l'état précédent. Claude peut
  la lister et la restaurer. Le journal des actions est consultable par Claude et dans les réglages.
- **`replace_in_content`** vérifie le nombre d'occurrences attendu avant de remplacer, pour éviter
  les remplacements involontaires.
- **Annuaires** : lecture structurée des fiches (rubrique h2 › département h3 › organisme h4 ›
  description et lien). Modification, ajout, suppression ou déplacement d'une fiche sans réécrire
  la page. Un nouveau département est inséré à sa place selon son numéro. Un département vide est
  retiré. L'option `dry_run` simule une modification avant de l'appliquer.
- **Vérification des liens** depuis le serveur, en parallèle, avec un verdict pour chaque lien :
  `ok`, `redirige`, `redirige_ailleurs`, `suspect` (domaine parqué, à vendre, ou site vide),
  `detourne` (domaine racheté pour un casino, des paris…), `hors_sujet` (la page répond mais ne cite
  jamais l'organisme, vérifié par `directory_audit`), `domaine_inexistant`, `certificat_invalide`
  (site en ligne mais certificat HTTPS expiré), `erreur_serveur` (la page s'affiche normalement mais
  le serveur renvoie un code 5xx : lien à conserver), `a_verifier` (le site bloque les robots, réseau
  social ou page de connexion), `casse`, `injoignable`.
  Le titre de la page est donné pour confirmer qu'il s'agit bien du même organisme.
- **Niveaux d'accès** : lecture seule, brouillons ou complet. Les outils non autorisés ne sont même
  pas présentés à Claude.
- **Consignes supplémentaires** (ton éditorial, public visé…) transmises à Claude à chaque connexion.

## Mises à jour automatiques (depuis la version 1.2.0)

Pont MCP+ va chercher lui-même ses nouvelles versions dans les **releases GitHub** du dépôt
(`jmdupuyoo/PHP` par défaut).

- **Dans WordPress** : la nouvelle version apparaît dans *Tableau de bord › Mises à jour* et
  dans la liste des extensions. Le lien « Activer les mises à jour auto » de WordPress fonctionne
  aussi pour elle.
- **Depuis Claude** : `connector_version` indique la version disponible et ses nouveautés,
  `connector_update` l'installe, `connector_rollback` revient à la version précédente.
- **Sécurité** : l'empreinte SHA-256 publiée avec la version est vérifiée avant l'installation,
  ainsi que la structure de l'archive. La version remplacée est sauvegardée (les 5 dernières,
  dans un dossier protégé de `wp-content/uploads`). La case « Autoriser Claude à installer les
  mises à jour » dans les réglages permet de couper cette possibilité.

**Aucun jeton n'est nécessaire tant que le dépôt est public** (c'est le cas de `jmdupuyoo/PHP`).
Si le dépôt devient privé, l'extension aura besoin d'un jeton GitHub en lecture seule :
1. Sur GitHub : *Settings › Developer settings › Personal access tokens › Fine-grained tokens ›
   Generate new token*.
2. *Repository access* : **Only select repositories**, puis `jmdupuyoo/PHP`.
3. *Permissions* : **Contents : Read-only** (rien d'autre).
4. Collez le jeton dans *Réglages › Pont MCP+ › Mises à jour*. Ne le collez jamais dans une conversation.

**Publier une version** (développeur) : augmenter la version dans `pont-mcp-plus/pont-mcp-plus.php`
(en-tête et constante), puis lancer `tools/release.sh "Notes de version"` : le script construit
`dist/pont-mcp-plus.zip` et `dist/pont-mcp-plus.json` (version, empreinte, notes) et les pousse sur la branche
suivie par les sites (réglage « branche »). Une release GitHub contenant `pont-mcp-plus.zip` est prioritaire si elle existe.

Autre source possible : un **manifeste JSON** public
(`{"version": "1.2.0", "package": "https://…/pont-mcp-plus.zip", "sha256": "…", "changelog": "…"}`).

## Structure attendue des pages annuaire

Les pages doivent utiliser l'éditeur de blocs :

```
h2  Formations professionnalisantes        ← rubrique
h3  Département du Var (83)                 ← département (numéro entre parenthèses)
h4  CFPPA de Hyères                         ← une fiche
p   Description… <a href="https://…">https://…</a>
```

Une fiche se termine au paragraphe qui contient son lien. Le texte sans lien qui suit (par exemple
une conclusion de page) n'est pas rattaché à la fiche.

Depuis la version 1.3 :
- les fiches rangées dans un bloc « Groupe » sans mise en forme (couleur, classe…) sont lues comme
  les autres. Le groupe est retiré au premier enregistrement de la page, sans changement d'affichage ;
- une fiche peut contenir une liste de liens (ex. les sociétés locales d'une fédération) :
  `old_url` + `new_url` remplace un lien de la liste, `remove_url` en retire un seul (le nom reste
  affiché sans lien). Une nouvelle `description` ou `url` refuse d'effacer la liste, sauf avec
  `replace_body: true` ;
- `replace_in_content` accepte un remplacement vide pour supprimer un passage.

## Méthode de révision d'un annuaire avec Claude

1. `directory_list_pages` pour obtenir la liste des pages.
2. `directory_audit` sur une page, par tranches de 30 fiches, pour repérer les liens à problème.
3. Pour chaque problème, Claude recherche sur le web la nouvelle adresse, ou la preuve que
   l'organisme ou la formation n'existe plus.
4. Corrections groupées avec `directory_apply_changes`, en indiquant la source dans `note`,
   ce qui ne crée qu'une seule révision.
5. Contrôle avec `check_links` (paramètre `id`), et retour arrière possible avec `restore_revision`.

## Sécurité

- OAuth 2.1 avec PKCE (S256) et enregistrement dynamique des clients. Les adresses de retour sont
  limitées à claude.ai et claude.com (réglable).
- Seul un administrateur peut autoriser l'accès. Les jetons sont stockés sous forme d'empreinte
  (SHA-256), avec un jeton d'accès d'une heure et un jeton de renouvellement de 90 jours, renouvelé
  à chaque usage.
- La révocation se fait client par client dans les réglages.

## Historique

- **1.4.0** : redirections d'adresses gérées par Pont MCP+ (`list_redirects`, `create_redirect`,
  `delete_redirect`, `test_redirect`), pour déplacer des pages vers un autre site sans perdre visiteurs
  ni référencement. Liste et compteurs de visites dans Réglages › Pont MCP+.
- **1.3.3** : correction d'un bogue de `old_url`/`new_url` : quand la nouvelle adresse prolongeait
  l'ancienne (`https://site.fr/` → `https://site.fr/formation/`), elle était remplacée deux fois
  (`…/formation/formation/`).
- **1.3.2** : les pages lourdes (Wix, Squarespace…) sont lues en entier, scripts retirés, ce qui
  supprime les faux `hors_sujet` ; nouveau verdict `erreur_serveur` pour un site qui s'affiche malgré
  un code HTTP 5xx.
- **1.3.1** : les indices de domaine détourné (casino, cialis…) ne sont plus cherchés qu'en mots entiers. « spécialisation » ne déclenche plus « cialis » et « escorte » ne déclenche plus « escort » : fin des faux `detourne` sur les CFPPA, lycées agricoles et autres pages qui parlent de certificat de spécialisation.
- **1.3.0** : domaines à vendre, sites vides, domaines repris (casino…) et pages sans rapport avec
  l'organisme détectés par l'audit ; fiches dans un bloc Groupe ; liens de liste modifiables ou
  retirables un par un ; remplacement vide dans `replace_in_content`.
- **1.2.0** : mises à jour lues directement dans le dépôt (`dist/`) en l'absence de release.
- **1.1.0** : mise à jour autonome depuis GitHub, retour arrière.
- **1.0.1** : verdicts `domaine_inexistant`, `certificat_invalide`, pages parquées en 503.

## Tests

Le dossier `tests/` contient un test de bout en bout (WordPress local avec SQLite, serveur PHP
intégré). Il couvre le parcours OAuth complet de claude.ai, puis les outils : annuaires, liens,
rédaction, SEO, CSS, révisions et niveaux d'accès. `v13_test.php` et `v14_test.php` couvrent les annuaires 1.3 et les redirections
(validation, boucles, lots, 301/410 réellement servis par le site, compteurs). `update_test.py` (préparé par `build_test_pkg.sh`)
teste la mise à jour autonome : détection, empreinte falsifiée refusée, installation, retour arrière.
