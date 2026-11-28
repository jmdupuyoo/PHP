# Note — *Zamia ulei* (ES 39255), https://succulentes.net/es/orden-cycadales/zamia/ulei/

## Création du 02/11/2026 (lot ZAM-ES17, mode C)
- Avant création : aucune page ES (list_content ES tous statuts, recherche « ulei » ; corbeille sans page *Zamia* ; aucune redirection ; hreflang de l'EN 20427 : fr, it, en seulement).
- create_content : page, publish, es, parent 38672, slug `ulei`, titre « Zamia ulei », translation_of FR 22288 → id **39255**. Hreflang vérifiés sur les quatre langues (fr 22288, it 28392, en 20427, es 39255). Aucune image (ni FR ni EN). Créée en premier dans le lot (liée ensuite depuis *urep*).
- Brouillon `pilotes/espece-zamia-ulei-es.html` identique au texte en ligne (verify : seul le sommaire diffère ; 18 liens identiques). DSL : scratchpad `zes17/ulei.dsl`.
- SEO Rank Math : « Zamia ulei: la cícada de pecíolo espinoso de la Amazonia » (56) ; meta 153 ; mot-clé « Zamia ulei » ; aucun problème ; `<title>` vérifié (curl, 200). Rank Math : 4542 mots.
- Index genre ES 38672 : ligne liée (simulation 1 puis application 1) ; brouillon genre aligné (galign, cmpall identique).
- Liens sortants : genre, *brasiliensis* 38709, *boliviana* 38705, *amazonum* 38696, *lecointei* 38914, *obliqua* 39004, *muricata* 39003, *orinoquiensis* 39059, *lindenii* 38926, *hymenophyllidia* 38834, *macrochiera* 38929, *restrepoi* 39126, *dressleri* 38718, *integrifolia* 38918, *furfuracea* 38780, « Lee también » (3). Aucune espèce citée sans page ES.
- Liens entrants posés (lot ZAM-ES17, 1 chacun, première mention du corps) : *amazonum* 38696, *boliviana* 38705, *brasiliensis* 38709, *hymenophyllidia* 38834, *incognita* 38851, *lecointei* 38914, *macrochiera* 38929, *lindosensis* 38937, *muricata* 39003, *obliqua* 39004, *urep* 39258 (dans la fiche à la création).

## Sources et choix
- Base : EN 20427 (24/10 ; protologue Dammer 1907 lu, *Flora de Colombia* 628, WLoC 563, Segalla & Calonje 2019, Lindstrom 2024, Lavaud 2023, Vannini 2019, BGCI, Montgomery) et FR 22288, et leurs notes. Rien de Wikipédia.
- GBIF revérifié le 02/11 : LC (5284072). Species+ (API publique, 02/11) : **fiche propre 15048** (l'EN dit « no separate entry, covered by *Zamia* spp. ») avec le synonyme *Zamia cupatiensis* (repris) ; UE Annexe A jusqu'au 26/11/2016, B depuis le 04/02/2017 ; aucun quota ni suspension. Species+ donne aussi une distribution Brésil, Colombie, Équateur, **Guatemala**, Pérou (Guatemala aberrant, Bolivie absente) : non exposé dans le texte (Species+ n'est pas une source de répartition), signalé dans `cycadales-a-verifier.md`.
- Simon Lavaud nommé (viverista especializado en cícadas) : classement de groupe « difícil » en clima templado (Q44), justification brève (climats européens trop frais et secs), climat d'Iquitos (donnée liée à l'espèce, déjà reprise ainsi en ES *hymenophyllidia*), nuits de ~19 °C à Montpellier ; **non repris** : recette de groupe de l'EN (substrat/eau neutres à acides, 22 / 15 / 28-30 / 34-35 °C, 70-90 %), remarque sur l'arrosage d'hiver, avertissement Pests.
- Vannini 2019 (coleccionista, auteur publié) : « a veces difíciles », essais d'inoculant et de mycorhizes ; nommé.
- Toxicité : formule imposée, BMAA attribuée à l'ASPCA (*furfuracea*). JZT : *integrifolia* −6 °C (février 2012), non transposable. °C seulement.
- Divergences exposées : dimensions (protologue / *Flora de Colombia* / Segalla & Calonje 2019) ; holotype (WLoC) / lectotype (Flora) ; Pará (Flora) absent de WLoC ; volume 47/48.
- Non repris de l'EN : « reference taken from The World List of Cycads » (devenu « referencia dada por »).
- FAQ : 7 questions.
- Sources non relues le 02/11 (lectures EN/FR des 13-24/10) : protologue, Flora de Colombia, Segalla & Calonje 2019, Lindstrom 2024, WLoC, BGCI, Montgomery, Vannini ; Lavaud 2023 d'après la copie `zes09/lavaud.txt`. POWO, Liste rouge UICN : non retentés. Forums ES (InfoJardín, Club de Palmeras) : rien de connu pour l'espèce.

## Complément du 28/11/2026 (alignement ES sur le nettoyage Zamia EN/FR/IT : Q42, Q44)
- Lavaud / Cycadales.eu 2023 (Q42, Q44) : phrase des nuits de Montpellier (19 °C) retirée ; annotation de source sans « noches de verano en Montpellier » ; climat d'Iquitos gardé : 2 remplacement(s).
- Méthode : état en ligne vérifié (REST public = brouillon), simulation puis application (replace_in_content, page 39255), nombres conformes, contrôle REST après application = brouillon, brouillon aligné.
