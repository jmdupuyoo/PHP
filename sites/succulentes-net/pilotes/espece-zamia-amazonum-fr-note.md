# Note — *Zamia amazonum* (FR), id 22275

## Nettoyage FR du 13/10/2026

- Page : https://succulentes.net/cycadales/zamia/amazonum/ — id **22275**, slug `amazonum`, parent 3963, titre « Zamia amazonum » inchangés. Polylang : EN 20459 et IT 28006 toujours liées (get_content et hreflang fr/en/it vérifiés après publication). Aucune image (ni dans la page ni en image mise en avant). Rien commité.
- Choix : **réécriture complète** (fiche ancienne, sans encadré ni sections Étymologie, Noms communs, Statut, Toxicité, et une dizaine d'affirmations non sourcées). Publication par `update_content` (contenu seul). Gabarit des fiches FR récentes (*Zamia urep*, *Cycas semota*), faits repris de la fiche IT 28006 et de ses sources (Flora de Colombia en ligne = protologue Stevenson 2001, WLoC 438, GBIF/Catálogo de Colombia, Species+, ASPCA).
- Affirmations FR retirées (non vérifiées, cf. note IT) : forêts sur sable blanc / *campina* / *campinarana* et eaux noires ; altitude « du niveau de la mer à 300 m » (remplacée par 100-500 m, Catálogo de Colombia via GBIF) ; statut « Vulnérable » sur la liste rouge colombienne ; noms portugais *batata-de-paca* et *palmeirinha-espinhosa* (un spécimen INPA donne « batata de paca » pour *Zamia ulei*) ; jeunes feuilles orangées à rosées « remarquées par les pépiniéristes » ; zones USDA 11 ; humidité 75 % ; substrat sableux acide déduit du sable blanc ; « jamais en deçà de 12 à 15 °C » ; graines « réputées extrêmement difficiles à obtenir » ; étude transcriptomique 2024 (77 espèces, 7 clades) non vérifiée ; dates UICN « 2020, version corrigée 2022 » corrigées en « 2022, corrigée en 2023 » ; références non consultées (Osborne et al. 2012, Hokche et al. 2008) retirées ; liens POWO/IPNI/WFO non consultés retirés des Sites de référence.
- Ajouts vérifiés : encadré « L'essentiel », comparaison du protologue avec *Zamia ulei*, *Zamia lecointei*, *Zamia muricata* ; récoltes du Chocó ; spécimens anciens ; section Statut (UICN LC López-Gallego et Calonje 2022, errata 2023 ; CITES II annotation #4 ; annexe B UE) ; Toxicité (niveau genre, ASPCA) ; usages (Chayahuita, El-Seadaway et al. 2023 non lu ; plante alimentaire, Catálogo de Colombia).
- Liens internes conservés/ajoutés (200, curl 13/10/2026) : genre, ulei, lecointei, muricata, hymenophyllidia, macrochiera, restrepoi, furfuracea ; « À lire aussi » : semis de cycadales, cycas toxique. Retirés : urep, multidentata, melanorrhachis (comparaisons non sourcées).
- France : Fous de palmiers, recherche « zamia amazonum » (13/10/2026) : aucun résultat ; Tropicamente : aucun résultat (11/10/2026). Aucune observation du Jardin zoologique tropical.
- SEO Rank Math : titre « Zamia amazonum : la cycadale du sous-bois amazonien » (51 car.) ; meta 144 car. ; mot-clé `zamia amazonum`.
- Vérifications : URL 200 sans redirection ; aucun commentaire de bloc visible ; 94 blocs ouvrants/fermants appariés, balises équilibrées ; texte rendu identique au brouillon `pilotes/espece-zamia-amazonum-fr.html` (comparaison par script, sommaire Easy TOC exclu) ; 2364 mots.
- Points douteux : étymologie (WLoC/Haynes « haut bassin amazonien » vs protologue « département d'Amazonas », les deux données) ; POWO, Liste rouge UICN non consultés (Cloudflare) ; usage chayahuita connu par un résumé seulement.

## Retouche du 24/10/2026 (0c avant ZAM02)
- Noms communs (encadré, section, ligne GBIF des sources) : les deux noms portugais de Flora e Funga do Brasil pour l'Acre (« batata-de-paca », « palmeirinha-espinhosa », lus via l'API GBIF le 24/10, liste officielle non ouverte : protection Anubis) sont désormais présentés avec la même réserve que l'EN 20459 (application incertaine : WLoC ne cite pas l'Acre ; « batata de paca » aussi pour *Zamia ulei* sur une étiquette d'herbier), au lieu de « aucune source fiable ». 3 remplacements (simulation puis application) ; brouillon aligné.

## Complément du 03/11/2026 (nettoyage résiduel Zamia EN/FR/IT après lots ES)
- Species+ : fiche propre de l'espèce (au lieu de « couverte par le genre ») et annotation de source : 1 remplacement(s).
- Méthode : simulation puis application (replace_in_content, page 22275), REST contrôlé = brouillon, brouillon aligné.

## Complément du 28/11/2026 (nettoyage résiduel Zamia EN/FR/IT, suite)
- Species+ (API publique, consultée le 28/11/2026) : ajout signalé dans le texte (noms, note CoP17) : 2 remplacement(s).
- Méthode : état en ligne vérifié (marqueurs, dry_run), simulation puis application (replace_in_content, page 22275), nombres conformes, brouillon aligné.

## Complément du 28/11/2026 (Species+, après le nettoyage Zamia EN/FR/IT)
- ligne de source propre Species+ (taxon_concepts/20297) ajoutée après la ligne du genre : annexe II, UE B, noms espagnols « rabo de raya », « quiripa », « yuca de monte » (API publique, 28/11/2026) : 1 remplacement(s).
- Méthode : état en ligne vérifié (REST public = brouillon), simulation puis application (replace_in_content, page 22275), nombres conformes, contrôle REST après application = brouillon, brouillon aligné.
