# Note — *Zamia amazonum* (IT), phase 3 (11/10/2026)

- Page : https://succulentes.net/it/piante/cycadales/zamia/amazonum/ — id **28006**, titre « Zamia amazonum » (aucun nom italien attesté), slug `amazonum`, parent 11879 (genre IT), langue it, `translation_of` FR 22275. Publiée par `create_content` (publish). Rien commité.
- Polylang : FR+EN+IT (EN 20459 conservée, vérifiée par get_content et hreflang) ; hreflang de la FR et de l'IT vérifiés.
- Fichier : `pilotes/espece-zamia-amazonum-it.html`, identique au contenu en ligne (texte rendu de l'API REST et séquence des liens comparés par script, y compris après les liens croisés). URL en 200 sans redirection ; aucun commentaire de bloc visible ; blocs Gutenberg et balises équilibrés ; aucun lien vers une page FR ; tous les liens internes IT en 200.
- Longueur : 2051 mots (texte rendu).
- SEO Rank Math : titre « Zamia amazonum: la cicadea del sottobosco amazzonico » (52 car.) ; meta 137 car. ; mot-clé `zamia amazonum`.
- Images : aucune (la FR n'en a pas ; pas d'image mise en avant).
- Redirections / doublons : aucune page IT préexistante (enfants de 11879 via l'API, list_content it « Zamia ») ; aucune redirection visant l'URL (list_redirects).

## Sources et choix
- FR 22275 ancienne (non sourcée en partie) : description revérifiée sur la Flora de Colombia en ligne (Stevenson 2001, biovirtual.unal.edu.co, description 614), WLoC, GBIF (Catálogo de Colombia : 100-500 m, usage alimentaire de la racine), Wikipedia EN (usage chayahuita, El-Seadaway 2023). **Non repris** (non vérifiés) : forêts sur sable blanc/campinarana, altitude « jusqu'à 300 m », liste rouge colombienne VU, noms portugais *batata-de-paca* et *palmeirinha-espinhosa* (un spécimen INPA donne « batata de paca » pour *Z. ulei*), humidité 75 %, « jamais en deçà de 12-15 °C », zones USDA, jeunes feuilles orangées. Ajout : 3 récoltes du Chocó possiblement de l'espèce (Stevenson 2001).
- Rédaction italienne non littérale, gabarit des fiches IT (« In sintesi », sections, « In Italia », « Domande frequenti », « Leggi anche », « Fonti ») ; règlement (CE) 338/97 (EUR-Lex IT) ajouté. Rien de ce que la FR a retiré n'a été réintroduit ; déductions formulées comme telles.

## Italie
- Tropicamente (https://www.tropicamente.it/forums/search/…, 11/10/2026) : « zamia amazonum » : aucun résultat.
- Jardins botaniques italiens : absente → aucune présence documentée.
- JZT : la FR ne contient aucune observation du Jardin zoologique tropical pour l'espèce.

## Liens internes
- genre ; furfuracea ; hymenophyllidia (lien croisé).
- Lien ajouté dans l'index de la page genre IT 11879 (replace_in_content ciblé, simulation puis application, 10 liens du lot en un appel) ; brouillon `genre-zamia-it.html` aligné et recomparé au texte en ligne.

## Points douteux
- Étymologie : WLoC/Haynes « haut bassin amazonien » vs Flora de Colombia « département d'Amazonas » — les deux données. À signaler pour la FR : sable blanc, noms portugais, liste rouge colombienne, seuil 12-15 °C non sourcés.
- POWO, UICN et BHL non consultés (Cloudflare) ; statuts UICN repris de WLoC.

## Retouche du 24/10/2026 (0c avant ZAM02)
- Noms communs (encadré, section, ligne GBIF des sources) : les deux noms portugais de Flora e Funga do Brasil pour l'Acre (« batata-de-paca », « palmeirinha-espinhosa », lus via l'API GBIF le 24/10, liste officielle non ouverte : protection Anubis) sont désormais présentés avec la même réserve que l'EN 20459 (application incertaine : WLoC ne cite pas l'Acre ; « batata de paca » aussi pour *Zamia ulei* sur une étiquette d'herbier), au lieu de « aucune source fiable ». 3 remplacements (simulation puis application) ; brouillon aligné.

## Complément du 03/11/2026 (nettoyage résiduel Zamia EN/FR/IT après lots ES)
- Species+ : fiche propre de l'espèce (au lieu de « couverte par le genre ») et annotation de source : 1 remplacement(s).
- Méthode : simulation puis application (replace_in_content, page 28006), REST contrôlé = brouillon, brouillon aligné.

## Complément du 28/11/2026 (nettoyage résiduel Zamia EN/FR/IT, suite)
- Species+ (API publique, consultée le 28/11/2026) : ajout signalé dans le texte (noms, note CoP17) : 2 remplacement(s).
- Méthode : état en ligne vérifié (marqueurs, dry_run), simulation puis application (replace_in_content, page 28006), nombres conformes, brouillon aligné.

## Complément du 28/11/2026 (Species+, après le nettoyage Zamia EN/FR/IT)
- ligne de source propre Species+ (taxon_concepts/20297) ajoutée après la ligne du genre : annexe II, UE B, noms espagnols « rabo de raya », « quiripa », « yuca de monte » (API publique, 28/11/2026) : 1 remplacement(s).
- Méthode : état en ligne vérifié (REST public = brouillon), simulation puis application (replace_in_content, page 28006), nombres conformes, contrôle REST après application = brouillon, brouillon aligné.
