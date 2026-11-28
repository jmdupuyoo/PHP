# Note — *Zamia brasiliensis* (IT), phase 3 (11/10/2026)

- Page : https://succulentes.net/it/piante/cycadales/zamia/brasiliensis/ — id **28017**, titre « Zamia brasiliensis » (aucun nom italien attesté), slug `brasiliensis`, parent 11879 (genre IT), langue it, `translation_of` FR 22303. Publiée par `create_content` (publish). Rien commité.
- Polylang : FR+EN+IT (EN 20416 conservée, hreflang vérifiés) ; hreflang de la FR et de l'IT vérifiés.
- Fichier : `pilotes/espece-zamia-brasiliensis-it.html`, identique au contenu en ligne (texte rendu de l'API REST et séquence des liens comparés par script, y compris après les liens croisés). URL en 200 sans redirection ; aucun commentaire de bloc visible ; blocs Gutenberg et balises équilibrés ; aucun lien vers une page FR ; tous les liens internes IT en 200.
- Longueur : 2255 mots (texte rendu).
- SEO Rank Math : titre « Zamia brasiliensis: l'unica cicadea endemica del Brasile » (56 car.) ; meta 140 car. ; mot-clé `zamia brasiliensis`.
- Images : aucune (la FR n'en a pas ; pas d'image mise en avant).
- Redirections / doublons : aucune page IT préexistante (enfants de 11879 via l'API, list_content it « Zamia ») ; aucune redirection visant l'URL (list_redirects).

## Sources et choix
- FR 22303 complétée le 10/10 d'après le protologue ; protologue relu (Phytotaxa 404(1), PDF lu le 11/10) : toutes les mesures, habitats, climat, phénologie, EOO/AOO, déforestation confirmés. Paragraphe phylogénétique de la FR (groupe amazonien, Calonje 2019) non repris (non vérifié).
- Rédaction italienne non littérale, gabarit des fiches IT (« In sintesi », sections, « In Italia », « Domande frequenti », « Leggi anche », « Fonti ») ; règlement (CE) 338/97 (EUR-Lex IT) ajouté. Rien de ce que la FR a retiré n'a été réintroduit ; déductions formulées comme telles.

## Italie
- Tropicamente (https://www.tropicamente.it/forums/search/…, 11/10/2026) : « zamia brasiliensis » : un seul résultat, *Eugenia brasiliensis* (liste de plantes) — dit dans la page.
- Jardins botaniques italiens : absente → aucune présence documentée.
- JZT : la FR ne contient aucune observation du Jardin zoologique tropical pour l'espèce.

## Liens internes
- genre ; boliviana ; furfuracea ; encephalartoides (lien croisé) ; Leggi anche : coni, tossicità.
- Lien ajouté dans l'index de la page genre IT 11879 (replace_in_content ciblé, simulation puis application, 10 liens du lot en un appel) ; brouillon `genre-zamia-it.html` aligné et recomparé au texte en ligne.

## Points douteux
- Aucun.
- POWO, UICN et BHL non consultés (Cloudflare) ; statuts UICN repris de WLoC.

## Correzione del 19/10/2026 (lot AZ1, 2/4, fiche ancienne)
- **Corrections ciblées** (replace_in_content sur 28017 : simulation 13/13 puis application 13/13), alignées sur la FR 22303 réécrite le même jour (voir `espece-zamia-brasiliensis-fr-note.md`).
- Corrigé : « l'unica cicadea endemica del Brasile » (intro, FAQ) → « secondo i suoi autori (2019), l'unica *Zamia* endemica del Brasile », affirmation datée ; « a est dell'areale di *Z. boliviana* » (non dit par le protologue) → aires voisines sans recouvrement ; auteurs : article Segalla & Calonje / nom Calonje & Segalla, date 16/05/2019, aucun homonyme (IPNI).
- Ajouté : incohérences internes du protologue (1-6/1-4 feuilles, 9-10/8-14 rangées, 0,8-2/1,1-2 cm chez *boliviana*) ; classement Cycadales.eu (groupe des Zamia de basse altitude, « difficile ») à la place du renvoi à la page genre ; phrase toxicité harmonisée (glicosidi tossici (cicasina, macrozamina), da cui deriva il metilazossimetanolo) avec The Gymnosperm Database ; IPNI, GBIF, Cycadales.eu, Gymnosperm Database en « Fonti » ; Tropicos retiré (non consulté) ; lien Phytotaxa remplacé par le DOI (site hors délai le 19/10) ; dates de consultation.
- SEO : titre devenu inexact (« l'unica cicadea endemica ») → « Zamia brasiliensis: cicadea brasiliana dal picciolo liscio » (58) ; meta 155.
- JZT : aucune observation. Tropicamente / Fous de palmiers : rien (19/10/2026). Jardins italiens : aucune présence documentée.
- Contrôles : URL 200 (UA Chrome et curl), hreflang fr/it/en, blocs 102/102, aucun commentaire visible, liens IT en 200 ; brouillon aligné. Index 11879 conforme (NE). Rien commité.

## Complément du 03/11/2026 (nettoyage résiduel Zamia EN/FR/IT après lots ES)
- Lavaud 2023 : « hors des tropiques » → « sous climat tempéré » dans la phrase de classement : 1 remplacement(s).
- Méthode : simulation puis application (replace_in_content, page 28017), REST contrôlé = brouillon, brouillon aligné.

## Complément du 28/11/2026 (nettoyage résiduel Zamia EN/FR/IT, suite)
- Lavaud / Cycadales.eu 2023 : consignes de groupe chiffrées (températures, hygrométrie, substrat, arrosage, comparaison avec Montpellier) retirées des phrases rédigées et des annotations de source ; classement de l'espèce « sous climat tempéré » et données propres à l'espèce conservés : 2 remplacement(s).
- Méthode : état en ligne vérifié (marqueurs, dry_run), simulation puis application (replace_in_content, page 28017), nombres conformes, brouillon aligné. Une partie (paquet b01) a été appliquée le 03/11, vérifiée en ligne le 28/11.
