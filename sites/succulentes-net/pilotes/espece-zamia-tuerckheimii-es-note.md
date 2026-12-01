# Note — *Zamia tuerckheimii* (ES 39277), https://succulentes.net/es/orden-cycadales/zamia/tuerckheimii/

## Création du 02/11/2026 (lot ZAM-ES17, mode C)
- Avant création : aucune page ES (list_content ES tous statuts, recherche « tuerckheimii » ; corbeille sans page *Zamia* ; aucune redirection ; hreflang de l'EN 34407 : fr, it, en seulement).
- create_content : page, publish, es, parent 38672, slug `tuerckheimii`, titre « Zamia tuerckheimii », translation_of FR 22391 → id **39277**. Hreflang vérifiés sur les quatre langues (fr 22391, it 28389, en 34407, es 39277). Aucune image.
- Brouillon `pilotes/espece-zamia-tuerckheimii-es.html` identique au texte en ligne (verify : seul le sommaire diffère ; 15 liens identiques). DSL : `zes17/tuerckheimii.dsl`.
- SEO : « Zamia tuerckheimii: cícada de los acantilados de Guatemala » (58) ; meta 154 ; mot-clé « Zamia tuerckheimii » ; aucun problème ; `<title>` vérifié. Rank Math : 5225 mots.
- Index genre ES 38672 : ligne liée (simulation 1 puis application 1) ; brouillon genre aligné.
- Liens sortants : genre, *meermanii* 38961, *standleyi* 39265 (lot parallèle ZAM-ES16, page publiée pendant ce lot, 200), *decumbens* 38764, *onan-reyesii* 39032, *monticola* 38994, *soconuscensis* 39209, *inermis* 38873, *acuminata* 38693, *restrepoi* 39126, *integrifolia* 38918, *furfuracea* 38780, « Lee también » (3). *variegata* (Confusiones posibles) liée par ZAM-ES18 (39345) ; sans page ES : *Ceratozamia hondurensis* (pas de pages ES *Ceratozamia*).
- Liens entrants posés (lot ZAM-ES17) : *decumbens* 38764, *elegantissima* 38730, *inermis* 38873, *monticola* 38994, *onan-reyesii* 39032, *soconuscensis* 39209, *standleyi* 39265 (lot parallèle ZAM-ES16 ; sa note `-es-note.md` n'existait pas encore : à mentionner par ZAM-ES16).

## Sources et choix
- Base : EN 34407 (25/10 ; protologue Donnell Smith 1903 lu, Calonje et al. 2009, Nicolalde-Morejón et al. 2011, Lindstrom 2024, Vannini 2019, Lavaud 2023, WLoC 562, BGCI, Montgomery, Fairchild, RBG Sydney, Trebrown) et FR 22391, et leurs notes.
- GBIF revérifié le 02/11 : NT (5284020). Species+ (02/11) : **fiche propre 13968** (II / UE B, Annexe A jusqu'en 2017) avec une distribution **Belize, Guatemala, Honduras** — exposée dans Confusiones (registres hors Alta Verapaz à prendre avec prudence) ; l'EN dit « Species+ has no separate entry ».
- **Localités (Q47)** : espèce NT mais très localisée (Alta Verapaz seulement, prélèvements pour le commerce local) : la localité type « près de Cubilquitz » (EN/FR/IT) n'est pas nommée en ES (« en precipicios rocosos húmedos y sombreados de Alta Verapaz, a 350 m ») ; Cobán (municipio, plantation de Türckheim) gardé ; Olanchito (municipio hondurien, plante de *standleyi*) gardé. À arbitrer pour EN/FR/IT (signalé).
- Simon Lavaud nommé : exception du groupe mexicain classée dans le groupe des forêts basses « difícil » en clima templado (Q44), justification brève, nuits de ~19 °C à Montpellier ; **non repris** : recette de groupe de l'EN (substrat/eau neutres à acides, 22 / 15 / 28-30 / 34-35 °C, 70-90 %), « keeping the compost dry in winter… », remarque Pests sur les plantes trop au frais.
- Vannini 2019 nommé (observations de terrain, culture, mélange de rempotage pour les *Zamia* centraméricaines — précédent ES *dressleri*/*pseudoparasitica*). Collection privée du sud-ouest du Guatemala non reprise.
- Trebrown 9b → « de −3,9 a −1,1 °C », clasificación comercial. FAQ « verde azulado iridiscente » reprise de l'EN (réfutation).
- Toxicité : formule imposée, BMAA attribuée à l'ASPCA. JZT : *integrifolia* −6 °C non transposable.
- Non repris de l'EN : « reference checked on Crossref ; category not verified » (bibliographie).
- FAQ : 8 questions.
- Sources non relues le 02/11 (lectures EN/FR du 25/10) : protologue (cycad.org), Calonje 2009, Nicolalde-Morejón 2011, Lindstrom 2024, Vannini 2019, WLoC, BGCI, Montgomery, Garden Explorer, Trebrown ; Lavaud 2023 d'après `zes09/lavaud.txt`. POWO, Liste rouge UICN : non retentés. Forums ES : rien de connu.
- 02/11/2026 (lot ZAM-ES18) : lien(s) ES entrant(s) posé(s) vers *variegata* 39345 (Confusiones posibles) (première mention du corps ; simulation puis application, 1 par espèce) ; brouillon aligné (cmpall : identique hors sommaire, liens identiques) ; « sans page ES » retiré pour ces espèces.

## Complément du 28/11/2026 (alignement ES sur le nettoyage Zamia EN/FR/IT : Q42, Q44)
- Lavaud / Cycadales.eu 2023 (Q42, Q44) : nuits de Montpellier (19 °C) réduites à « las noches de verano del sur de Francia son algo demasiado frescas para este grupo » ; Trebrown : « noches cálidas que exige su grupo » → « clasificación «difícil» de su grupo » ; annotation de source sans « noches de verano en Montpellier » ; Cubilquitz non touché : 3 remplacement(s).
- Méthode : état en ligne vérifié (REST public = brouillon), simulation puis application (replace_in_content, page 39277), nombres conformes, contrôle REST après application = brouillon, brouillon aligné.
