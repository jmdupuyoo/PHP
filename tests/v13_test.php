<?php
/**
 * Tests de la version 1.3 : fiches dans un bloc Groupe, listes de liens, retrait d'un lien,
 * détection des domaines à vendre / détournés / hors sujet, remplacement par une chaîne vide.
 * Usage : php tests/v13_test.php (depuis le dossier qui contient wordpress/).
 */
$_SERVER['HTTP_HOST'] = 'localhost:8099';
require getcwd() . '/wordpress/wp-load.php';
wp_set_current_user( 1 );

$fail = 0;
function ok( $cond, $msg ) {
	global $fail;
	echo ( $cond ? 'OK   ' : 'ÉCHEC ' ) . $msg . "\n";
	if ( ! $cond ) {
		$fail++;
	}
}

$content = <<<'HTML'
<!-- wp:heading -->
<h2>Formations en apiculture de loisir</h2>
<!-- /wp:heading -->

<!-- wp:heading {"level":3} -->
<h3>Département de Loire-Atlantique (44)</h3>
<!-- /wp:heading -->

<!-- wp:heading {"level":4} -->
<h4>Mes Abeilles</h4>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Formation à Mesquer. <a href="https://mesabeilles.example/" target="_blank">https://mesabeilles.example</a></p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3} -->
<h3>Département de Maine-et-Loire (49)</h3>
<!-- /wp:heading -->

<!-- wp:group -->
<div class="wp-block-group"><!-- wp:heading {"level":4} -->
<h4>ASAD 49</h4>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>L'ASAD 49 gère plusieurs ruchers écoles. <a href="https://www.labeille49.fr/">https://www.labeille49.fr</a></p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":4} -->
<h4>Le Petit Rucher des Mauges</h4>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Stages courts. <a href="https://lepetitrucherdesmauges.net">https://lepetitrucherdesmauges.net</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:heading {"level":3} -->
<h3>Canton de Vaud</h3>
<!-- /wp:heading -->

<!-- wp:heading {"level":4} -->
<h4>Société d'apiculture de la côte vaudoise</h4>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>La SACV organise des cours. <a href="http://www.cotevaudoise.ch">http://www.cotevaudoise.ch</a></p>
<!-- /wp:paragraph -->

<!-- wp:list -->
<ul><!-- wp:list-item -->
<li><a href="http://www.alpesapiculture.ch/">Société d’apiculture des Alpes vaudoises</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="http://www.morgesapi.ch/">Société d’apiculture de Morges</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="http://www.pays-gourmand.ch/x">Société d’apiculture du Pays-d’Enhaut</a></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list -->

<!-- wp:group {"style":{"color":{"background":"#ffd000"}}} -->
<div class="wp-block-group has-background" style="background-color:#ffd000"><!-- wp:heading -->
<h2>Encart promotionnel</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->
HTML;

$id   = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Test v1.3', 'post_name' => 'formation-test-v13', 'post_content' => $content ) );
$post = get_post( $id );

/* 1. Fiches dans un bloc Groupe */
$dir = new PMCPP_Directory( $post );
$s   = $dir->analyse();
$names = wp_list_pluck( $s['entries'], 'name' );
ok( in_array( 'ASAD 49', $names, true ) && in_array( 'Le Petit Rucher des Mauges', $names, true ), 'fiches du bloc Groupe reconnues (' . implode( ', ', $names ) . ')' );
$mauges = null;
foreach ( $s['entries'] as $e ) {
	if ( 'Le Petit Rucher des Mauges' === $e['name'] ) {
		$mauges = $dir->describe_entry( $e, $s );
	}
}
ok( $mauges && 'Département de Maine-et-Loire (49)' === $mauges['department'] && array( 'https://lepetitrucherdesmauges.net' ) === $mauges['links'], 'département et lien de la fiche groupée' );
ok( 1 === $dir->unwrapped, 'seul le groupe sans mise en forme est retiré (l’encart coloré reste)' );

/* 2. Liens d'une liste : lus, remplacés, retirés un par un */
$sacv = null;
foreach ( $s['entries'] as $e ) {
	if ( 0 === strpos( $e['key'], 'societe-dapiculture-de-la-cote' ) ) {
		$sacv = $dir->describe_entry( $e, $s );
	}
}
ok( $sacv && 4 === count( $sacv['links'] ), 'les liens de la liste sont lus avec la fiche (' . ( $sacv ? count( $sacv['links'] ) : 0 ) . ')' );

$r = pmcpp_directory_apply( $id, array(
	array( 'action' => 'update', 'key' => $sacv['key'], 'old_url' => 'http://www.pays-gourmand.ch/x', 'new_url' => 'http://www.alpesapiculture.ch/' ),
	array( 'action' => 'update', 'key' => $sacv['key'], 'remove_url' => 'http://www.morgesapi.ch/' ),
	array( 'action' => 'update', 'key' => 'le-petit-rucher-des-mauges', 'old_url' => 'https://lepetitrucherdesmauges.net', 'new_url' => '' ),
), false, 'test' );
ok( ! empty( $r['changed'] ), 'enregistrement : ' . implode( ' | ', $r['done'] ) );
$c = get_post( $id )->post_content;
ok( false === strpos( $c, 'pays-gourmand' ) && 2 === substr_count( $c, 'alpesapiculture.ch' ), 'lien de liste remplacé' );
ok( false === strpos( $c, 'morgesapi' ) && false !== strpos( $c, '<li>Société d’apiculture de Morges</li>' ), 'lien de liste retiré, nom conservé' );
ok( false === strpos( $c, 'lepetitrucherdesmauges.net' ) && false !== strpos( $c, '<p>Stages courts.</p>' ), 'adresse affichée retirée avec son espace (new_url vide)' );
ok( false !== strpos( $c, 'has-background' ) && false !== strpos( $c, 'Encart promotionnel' ), 'encart coloré intact' );
$again = new PMCPP_Directory( get_post( $id ) );
ok( 4 === count( $again->analyse()['entries'] ) && 0 === $again->unwrapped, 'structure relue après enregistrement (groupe déjà retiré)' );

/* 2 bis. Nouvelle adresse qui prolonge l'ancienne : pas de doublement (1.3.3) */
pmcpp_directory_apply( $id, array(
	array( 'action' => 'update', 'key' => 'mes-abeilles', 'old_url' => 'https://mesabeilles.example/', 'new_url' => 'https://mesabeilles.example/index.php/formation/' ),
	array( 'action' => 'update', 'key' => 'asad-49', 'old_url' => 'https://www.labeille49.fr/', 'new_url' => 'https://www.labeille49.fr/ruchers-ecoles' ),
), false, 'test' );
$c = get_post( $id )->post_content;
ok( false !== strpos( $c, 'href="https://mesabeilles.example/index.php/formation/"' ) && false !== strpos( $c, '>https://mesabeilles.example/index.php/formation</a>' ) && false === strpos( $c, 'formation/index.php' ), 'adresse prolongée (avec /) : lien et texte remplacés une seule fois' );
ok( 2 === substr_count( $c, 'https://www.labeille49.fr/ruchers-ecoles' ) && false === strpos( $c, 'ruchers-ecolesruchers' ) && false === strpos( $c, 'ruchers-ecoles/ruchers' ), 'adresse prolongée (sans / final) : pas de doublement' );
ok( 'https://x.fr/a' === PMCPP_Directory::replace_rest( 'https://x.fr/a/b', 'https://x.fr/a/b', 'https://x.fr/a' ), 'adresse raccourcie : remplacement normal' );
ok( 'voir https://x.fr/a/b et https://x.fr/a/b' === PMCPP_Directory::replace_rest( 'voir https://x.fr/a et https://x.fr/a/b', 'https://x.fr/a', 'https://x.fr/a/b' ), 'replace_rest : ancienne remplacée, nouvelle déjà présente intacte' );

/* 3. Une description ne doit pas effacer une liste sans accord */
$err = '';
try {
	pmcpp_directory_apply( $id, array( array( 'action' => 'update', 'key' => $sacv['key'], 'description' => 'Nouveau texte.' ) ), true, 'test' );
} catch ( PMCPP_Tool_Error $e ) {
	$err = $e->getMessage();
}
ok( false !== strpos( $err, 'replace_body' ), 'description refusée sur une fiche avec liste' );
$dry = pmcpp_directory_apply( $id, array( array( 'action' => 'update', 'key' => $sacv['key'], 'description' => 'Nouveau texte.', 'replace_body' => true ) ), true, 'test' );
ok( ! empty( $dry['dry_run'] ), 'acceptée avec replace_body' );

/* 4. Verdicts des liens */
$m = new ReflectionMethod( 'PMCPP_Links', 'analyse' );
$m->setAccessible( true );
$page = function ( $title, $text ) {
	return array( 'status' => 200, 'final_url' => 'https://x.example/', 'body' => '<html><head><title>' . $title . '</title></head><body><p>' . $text . '</p></body></html>', 'redirects' => 0 );
};
$long = str_repeat( 'Contenu de la page avec beaucoup de texte. ', 20 );
$v = function ( $title, $text, $kw = array() ) use ( $m, $page ) {
	return $m->invoke( null, 'https://x.example/', $page( $title, $text ), $kw )['verdict'];
};
ok( 'detourne' === $v( 'WinAirlines - Casino et Paris Sportifs en Ligne', $long, PMCPP_Links::keywords( 'Abeilles et sagesse' ) ), 'casino : detourne' );
ok( 'ok' === $v( 'Campus agro-environnemental 62', 'Certificat de spécialisation, formations spécialisées, escorte du troupeau. ' . $long ), '« spécialisation » / « escorte » : pas de faux detourne (1.3.1)' );
ok( 'detourne' === $v( 'Pharmacie', 'Acheter du cialis et du viagra sans ordonnance. ' . $long, PMCPP_Links::keywords( 'Abeilles et sagesse' ) ), 'cialis en mot entier : detourne' );
ok( 'suspect' === $v( 'abeille-finisterienne.fr est à vendre', $long, PMCPP_Links::keywords( 'L’abeille finistérienne' ) ), '« est à vendre » dans le titre : suspect' );
ok( 'suspect' === $v( 'Domain for sale', 'Buy now' ), '« Domain for sale » : suspect' );
ok( 'suspect' === $v( 'Mon blog', 'Bonjour tout le monde ! Bienvenue sur WordPress.' ), 'WordPress vide : suspect' );
ok( 'hors_sujet' === $v( 'Facta et verba', 'Cybersécurité et conseil aux entreprises. ' . $long, PMCPP_Links::keywords( 'L’abeille au naturel' ) ), 'page sans rapport : hors_sujet' );
ok( 'ok' === $v( 'Domaine des Peyriès', 'Les ruchers du sud-ouest, stages. ' . $long, PMCPP_Links::keywords( 'Les ruchers du sud-ouest' ) ), '« Domaine » dans un titre légitime : ok' );
ok( 'ok' === $v( 'Accueil', '', PMCPP_Links::keywords( 'Union apicole 70' ) ), 'page sans texte (site JavaScript) : pas de faux hors_sujet' );
ok( in_array( 'api82', PMCPP_Links::keywords( 'API82 - Association apicole de Tarn-et-Garonne' ), true ), 'mots-clés : sigle avec chiffres retenu' );

/* 4 bis. Version 1.3.1 : pages lourdes et erreurs serveur affichées */
$wix  = '<html><head><title>Accueil | apiculture berloz</title><script>' . str_repeat( 'var a="x";', 40000 ) . '</script><style>' . str_repeat( '.c{}', 20000 ) . '</style></head><body><svg><path d="' . str_repeat( 'M0 0', 10000 ) . '"/></svg><p>Les Divines Abeilles ASBL. ' . $long . '</p></body></html>';
$slim = PMCPP_Links::slim_body( $wix );
ok( strlen( $wix ) > 500000 && strlen( $slim ) < 5000 && false !== strpos( $slim, 'Divines Abeilles' ) && false !== strpos( $slim, '<title>' ), 'slim_body : scripts, styles et SVG retirés, texte et titre gardés (' . strlen( $slim ) . ' octets)' );
$wv = $m->invoke( null, 'https://apicultureberloz.wixsite.com/apicultureberloz', array( 'status' => 200, 'final_url' => '', 'body' => $slim, 'redirects' => 0 ), PMCPP_Links::keywords( 'Les Divines Abeilles Asbl' ) );
ok( 'ok' === $wv['verdict'], 'page Wix lourde : plus de faux hors_sujet (' . $wv['verdict'] . ')' );
ok( false !== strpos( PMCPP_Links::slim_body( '<p>avant</p><script>non fermé' ), 'avant' ) && false === strpos( PMCPP_Links::slim_body( '<p>avant</p><script>non fermé' ), 'non fermé' ), 'slim_body : script non fermé ignoré' );
ok( false !== strpos( PMCPP_Links::slim_body( '<scripture>texte</scripture>' ), 'texte' ), 'slim_body : balise au nom proche conservée' );
$e500 = function ( $title, $text, $kw ) use ( $m ) {
	return $m->invoke( null, 'https://uibie.com/', array( 'status' => 500, 'final_url' => '', 'body' => '<html><head><title>' . $title . '</title></head><body><p>' . $text . '</p></body></html>', 'redirects' => 0 ), $kw )['verdict'];
};
ok( 'erreur_serveur' === $e500( 'Uibie : apiculture urbaine', 'Formation apicole Uibie. ' . $long, PMCPP_Links::keywords( 'Uibie' ) ), 'page affichée malgré un code 500 : erreur_serveur' );
ok( 'casse' === $e500( '', 'Internal Server Error', PMCPP_Links::keywords( 'Uibie' ) ), 'vraie erreur 500 : casse' );
ok( 'casse' === $e500( 'Autre site', 'Tout autre chose. ' . $long, PMCPP_Links::keywords( 'Rucher des Mauges' ) ), 'code 500 sur une page sans rapport : casse' );

/* 5. replace_in_content avec chaîne vide */
$res = PMCPP_Tools::call( 'replace_in_content', array( 'id' => $id, 'search' => '<p>Stages courts.</p>', 'replace' => '<p></p>' ) );
ok( empty( $res['isError'] ), 'remplacement effectué' );
$res = PMCPP_Tools::call( 'replace_in_content', array( 'id' => $id, 'search' => 'Formation à Mesquer. ', 'replace' => '' ) );
ok( empty( $res['isError'] ) && false === strpos( get_post( $id )->post_content, 'Formation à Mesquer' ), 'remplacement par une chaîne vide accepté' );
$res = PMCPP_Tools::call( 'replace_in_content', array( 'id' => $id, 'search' => 'ASAD' ) );
ok( ! empty( $res['isError'] ), 'replace absent : refusé' );

wp_delete_post( $id, true );
echo $fail ? "FIN : $fail échec(s)\n" : "FIN : tous les tests 1.3 sont passés\n";
exit( $fail ? 1 : 0 );
