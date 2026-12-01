<?php
/**
 * Test de la page « Gestion des réservations » et des conflits pendant la saisie. Crée et supprime son propre événement.
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/test-manage.php
 */

use Resatable\Events;
use Resatable\Shortcode;

require_once WP_PLUGIN_DIR . '/resatable/.dev/helpers.php';
global $wpdb;
wp_set_current_user( 0 );

$GLOBALS['rt_fail'] = 0;
function ok( $label, $cond, $extra = '' ) {
	$GLOBALS['rt_fail'] += $cond ? 0 : 1;
	echo ( $cond ? 'OK    ' : 'ÉCHEC ' ) . $label . ( $extra ? " ($extra)" : '' ) . "\n";
}
function call( $method, $path, $body = null, $headers = [] ) {
	$r = new WP_REST_Request( $method, $path );
	if ( null !== $body ) {
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( wp_json_encode( $body ) );
	}
	foreach ( $headers as $k => $v ) {
		$r->set_header( $k, $v );
	}
	$res = rest_do_request( $r );
	return [ $res->get_status(), $res->get_data() ];
}
$mails = [];
add_filter(
	'pre_wp_mail',
	function ( $short, $atts ) use ( &$mails ) {
		$mails[] = $atts['to'] . ' | ' . $atts['subject'];
		return true;
	},
	5,
	2
);

$old = Events::get_by_slug( 'test-manage' );
if ( $old ) {
	Events::delete( $old['id'] );
}
$d1 = wp_date( 'Y-m-d', strtotime( '+15 days' ) );
$d2 = wp_date( 'Y-m-d', strtotime( '+16 days' ) );
$ev = Events::save(
	[
		'name'     => 'Test manage',
		'slug'     => 'test-manage',
		'status'   => 'draft',
		'days'     => [ [ 'date' => $d1, 'start' => '10:00', 'end' => '23:00' ], [ 'date' => $d2, 'start' => '10:00', 'end' => '20:00' ] ],
		'settings' => [ 'players_min' => 1, 'players_max' => 4, 'cap_percent' => 25, 'cap_release' => 'manual' ],
		'spaces'   => [ [ 'name' => 'Salle', 'spot_count' => 2 ] ],
	]
);
$eid    = $ev['id'];
$space  = $ev['spaces'][0]['id'];
$public = '/resatable/v1/public/events/test-manage';
$base   = "$public/desk";
$tokens = $wpdb->get_row( $wpdb->prepare( 'SELECT gm_token, desk_token FROM ' . Events::table( 'events' ) . ' WHERE id = %d', $eid ) );
$desk   = [ 'X-Resatable-Desk' => $tokens->desk_token, 'X-Resatable-Actor' => rawurlencode( 'Chloé' ) ];
$person = fn( $d, $pseudo ) => array_values( array_filter( $d['people'], fn( $p ) => $p['pseudo'] === $pseudo ) )[0] ?? null;
$table  = fn( $extra = [] ) => array_merge( [ 'title' => 'La table', 'description' => 'Test.', 'themes' => [ 'horreur' ], 'duration' => 120, 'players_min' => 1, 'players_max' => 2, 'starts_at' => "$d1 14:00" ], $extra );

echo "== Accès\n";
foreach ( [ [ 'GET', '' ], [ 'POST', '/people' ], [ 'POST', '/games' ], [ 'POST', '/check' ], [ 'DELETE', '/people/1' ], [ 'DELETE', '/games/1' ], [ 'PUT', '/games/1' ] ] as [ $m, $p ] ) {
	ok( "$m $p sans lien : refusé", 403 === call( $m, $base . $p, 'GET' === $m ? null : [] )[0] );
}
ok( 'avec le lien MJ : refusé', 403 === call( 'GET', $base, null, [ 'X-Resatable-Desk' => $tokens->gm_token ] )[0] );
[ $st, $d ] = call( 'GET', $base, null, $desk );
ok( 'brouillon accessible avec le lien, pas au public', 200 === $st && 403 === call( 'GET', $public )[0] );

echo "== Personnes\n";
[ , $d ] = call( 'POST', "$base/people", [ 'pseudo' => 'Zoé' ], $desk );
$zoe     = $d['saved'];
ok( '⚡ sans mail', false === $person( $d, 'Zoé' )['has_email'] && 0 === count( $mails ) );
[ $st, $d ] = call( 'POST', "$base/people", [ 'pseudo' => 'Max', 'email' => 'max@example.org' ], $desk );
$max     = $d['saved'];
ok( 'avec mail : lien d’espace envoyé', true === $person( $d, 'Max' )['has_email'] && 1 === count( $mails ), end( $mails ) );
ok( 'aucun mail ni jeton renvoyé', false === strpos( wp_json_encode( $d ), '@' ) && false === strpos( wp_json_encode( $d ), $tokens->gm_token ) );
ok( 'mail mal tapé refusé', 400 === call( 'POST', "$base/people", [ 'pseudo' => 'Yan', 'email' => 'yan@' ], $desk )[0] );
ok( 'pseudo pris', 409 === call( 'POST', "$base/people", [ 'pseudo' => 'ZOÉ' ], $desk )[0] );
call( 'PUT', "$base/people/$max", [ 'email' => 'pirate@example.org', 'pseudo' => 'Maxime' ], $desk );
ok( 'renommer oui, changer un mail non', 'max@example.org' === $wpdb->get_var( $wpdb->prepare( 'SELECT email FROM ' . Events::table( 'people' ) . ' WHERE id = %d', $max ) ) );
ok( 'remplacer un mail sans le demander : refusé', 409 === call( 'POST', "$base/people/$max/email", [ 'email' => 'pirate@example.org' ], $desk )[0] );
$row     = fn( $id ) => $wpdb->get_row( $wpdb->prepare( 'SELECT email, token FROM ' . Events::table( 'people' ) . ' WHERE id = %d', $id ) );
$was     = $row( $max );
$n       = count( $mails );
[ $st, $d ] = call( 'POST', "$base/people/$max/email", [ 'email' => 'maxime@example.org', 'replace' => true ], $desk );
$now     = $row( $max );
ok( 'remplacer : nouveau mail, anciens appareils déconnectés, lien envoyé', 200 === $st && 'maxime@example.org' === $now->email && $was->token !== $now->token && count( $mails ) === $n + 1, end( $mails ) );
ok( 'remplacer : mail invalide refusé', 400 === call( 'POST', "$base/people/$max/email", [ 'email' => 'max@', 'replace' => true ], $desk )[0] && 'maxime@example.org' === $row( $max )->email );
ok( 'remplacer par le mail d’une autre personne : refusé', 409 === call( 'POST', "$base/people/$max/email", [ 'email' => $row( call( 'POST', "$base/people", [ 'pseudo' => 'Prise', 'email' => 'prise@example.org' ], $desk )[1]['saved'] )->email, 'replace' => true ], $desk )[0] );
[ $st, $d ] = call( 'POST', "$base/people/$zoe/email", [ 'email' => 'zoe@example.org' ], $desk );
ok( 'ajouter un mail manquant', 200 === $st && true === $person( $d, 'Zoé' )['has_email'] );
ok( 'voir un mail sans lien : refusé', 403 === call( 'POST', "$base/people/$zoe/reveal" )[0] && 403 === call( 'POST', "$base/people/$zoe/reveal", null, [ 'X-Resatable-Desk' => $tokens->gm_token ] )[0] );
[ $st, $seen ] = call( 'POST', "$base/people/$zoe/reveal", null, $desk );
ok( 'voir le mail d’une personne', 200 === $st && [ 'email' => 'zoe@example.org' ] === $seen );
$entry = $wpdb->get_row( $wpdb->prepare( 'SELECT actor, details FROM ' . Events::table( 'log' ) . " WHERE event_id = %d AND action = 'email_viewed' ORDER BY id DESC LIMIT 1", $eid ) );
ok( 'consultation notée, sans le mail', 'Gestion : Chloé' === $entry->actor && false === strpos( $entry->details, '@' ), $entry->details );
$quick = call( 'POST', "$base/people", [ 'pseudo' => 'Éclair' ], $desk )[1]['saved'];
ok( 'personne sans mail : rien à voir', 404 === call( 'POST', "$base/people/$quick/reveal", null, $desk )[0] );
$demo = Events::get_by_slug( 'demo' );
if ( $demo ) {
	$other = \Resatable\People::all( $demo['id'] )[0]['id'];
	ok( 'personne d’un autre événement : refusé', 404 === call( 'POST', "$base/people/$other/reveal", null, $desk )[0] );
}
$codes = [];
for ( $i = 0; $i < 60; $i++ ) {
	$codes[] = call( 'POST', "$base/people/$zoe/reveal", null, $desk )[0];
}
ok( '60 consultations par 10 min, puis bloqué', 200 === $codes[58] && 429 === $codes[59] );
[ , $d ] = call( 'PUT', "$base/people/$zoe", [ 'is_gm' => true ], $desk );
ok( 'passer MJ', true === $person( $d, 'Zoé' )['is_gm'] );

echo "== Tables et conflits\n";
$check = fn( $body ) => call( 'POST', "$base/check", $body, $desk )[1];
ok( 'créneau libre : aucun conflit', [] === $check( [ 'starts_at' => "$d1 14:00", 'duration' => 120, 'gm' => [ 'id' => $zoe ] ] )['conflicts'] );
ok( 'sans description ni thème : refusé', 400 === call( 'POST', "$base/games", $table( [ 'gm' => [ 'id' => $zoe ], 'description' => '', 'themes' => [] ] ), $desk )[0] );
[ $st, $d ] = call( 'POST', "$base/games", $table( [ 'gm' => [ 'id' => $zoe ], 'place' => [ 'space_id' => $space, 'spot' => 1 ] ] ), $desk );
$game = $d['saved'];
ok( 'table créée à l’emplacement choisi', 200 === $st && 1 === $d['games'][0]['spot'] && $zoe === $d['games'][0]['gm']['id'] );
$c = $check( [ 'starts_at' => "$d1 15:00", 'duration' => 60, 'gm' => [ 'id' => $zoe ] ] );
ok( 'conflit MJ', 1 === count( $c['conflicts'] ), $c['conflicts'][0] );
ok( 'solutions proposées', count( $c['alternatives'] ) > 0 );
$c = $check( [ 'starts_at' => "$d1 15:00", 'duration' => 60, 'place' => [ 'space_id' => $space, 'spot' => 1 ] ] );
ok( 'conflit d’emplacement, autre emplacement proposé', 2 === count( $c['conflicts'] ) && 'other_place' === $c['alternatives'][0]['kind'], $c['conflicts'][1] );
$c = $check( [ 'starts_at' => "$d1 22:00", 'duration' => 120 ] );
ok( 'conflit d’horaire', 1 === count( $c['conflicts'] ), $c['conflicts'][0] );
ok( 'table inchangée : pas de conflit avec elle-même', [] === $check( [ 'starts_at' => "$d1 14:00", 'duration' => 120, 'game' => $game, 'gm' => [ 'id' => $zoe ], 'place' => [ 'space_id' => $space, 'spot' => 1 ] ] )['conflicts'] );
ok( 'allonger la table : pas de conflit avec elle-même', [] === $check( [ 'starts_at' => "$d1 14:00", 'duration' => 180, 'game' => $game, 'gm' => [ 'id' => $zoe ], 'place' => [ 'space_id' => $space, 'spot' => 1 ] ] )['conflicts'] );
ok( 'saisie incomplète : pas d’erreur', [] === $check( [ 'starts_at' => '', 'duration' => 0 ] )['conflicts'] );
$n = count( $d['people'] );
[ $st ] = call( 'POST', "$base/games", $table( [ 'gm' => [ 'pseudo' => 'Nouvelle' ], 'place' => [ 'space_id' => $space, 'spot' => 1 ] ] ), $desk );
[ , $d ] = call( 'GET', $base, null, $desk );
ok( 'table refusée : la nouvelle personne MJ n’est pas ajoutée', 409 === $st && count( $d['people'] ) === $n );
[ $st, $d ] = call( 'POST', "$base/games", $table( [ 'title' => 'Autre', 'gm' => [ 'pseudo' => 'Nouvelle' ] ] ), $desk );
ok( 'nouvelle personne MJ', 200 === $st && true === $person( $d, 'Nouvelle' )['is_gm'] );
[ $st, $d ] = call( 'PUT', "$base/games/$game", $table( [ 'title' => 'Renommée', 'starts_at' => "$d1 18:00", 'gm' => [ 'id' => $zoe ] ] ), $desk );
ok( 'modification', 200 === $st && 'Renommée' === array_column( $d['games'], 'title', 'id' )[ $game ] );

echo "== Inscriptions\n";
[ $st, $d ] = call( 'POST', "$base/games/$game/players/$max", null, $desk );
call( 'POST', "$base/people", [ 'pseudo' => 'Lia' ], $desk );
[ , $d ] = call( 'GET', $base, null, $desk );
$lia     = $person( $d, 'Lia' )['id'];
[ $st, $d ] = call( 'POST', "$base/games/$game/players/$lia", null, $desk );
$g = array_column( $d['games'], null, 'id' )[ $game ];
ok( 'au-delà du plafond en ligne, avec la liste des inscrit·es', 200 === $st && 2 === $g['booked'] && [ 'Maxime', 'Lia' ] === array_column( $g['players'], 'pseudo' ) );
call( 'POST', "$base/people", [ 'pseudo' => 'Trop' ], $desk );
[ , $d ] = call( 'GET', $base, null, $desk );
ok( 'jamais au-delà du maximum', 409 === call( 'POST', "$base/games/$game/players/{$person( $d, 'Trop' )['id']}", null, $desk )[0] );
ok( 'désinscription', 200 === call( 'DELETE', "$base/games/$game/players/$lia", null, $desk )[0] );
ok( 'supprimer une MJ qui mène une table : refusé', 409 === call( 'DELETE', "$base/people/$zoe", null, $desk )[0] );
[ $st, $d ] = call( 'DELETE', "$base/people/$lia", null, $desk );
ok( 'supprimer une joueureuse', 200 === $st && null === $person( $d, 'Lia' ) );
[ $st, $d ] = call( 'DELETE', "$base/games/$game", null, $desk );
ok( 'annuler une table', 200 === $st && ! in_array( $game, array_column( $d['games'], 'id' ), true ) );
$actors = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT actor FROM ' . Events::table( 'log' ) . ' WHERE event_id = %d', $eid ) );
ok( 'journal signé du prénom', [ 'Gestion : Chloé' ] === $actors, implode( ', ', $actors ) );
ok( 'aucun mail dans les listes', false === strpos( wp_json_encode( $d ), 'example.org' ) );

echo "== Conflits côté MJ\n";
$e           = Events::get( $eid );
$e['status'] = 'open';
Events::save( $e, $eid );
$mj  = [ 'X-Resatable-Token' => rt_login( 'test-manage', 'Morgane', true ) ];
ok( 'sans identification : refusé', 401 === call( 'POST', "$public/check", [ 'starts_at' => "$d1 14:00", 'duration' => 60 ] )[0] );
[ $st, $c ] = call( 'POST', "$public/check", [ 'starts_at' => "$d2 19:00", 'duration' => 120 ], $mj );
ok( 'fin d’événement', 200 === $st && 1 === count( $c['conflicts'] ), $c['conflicts'][0] );
[ , $c ] = call( 'POST', "$public/check", [ 'starts_at' => "$d1 14:00", 'duration' => 60, 'place' => [ 'space_id' => $space, 'spot' => 1 ] ], $mj );
ok( 'une MJ ne choisit pas l’emplacement', [] === $c['conflicts'] );

echo "== Page\n";
$_GET['gestion'] = 'x';
ok( 'shortcode en mode gestion', false !== strpos( Shortcode::render( [ 'event' => 'test-manage' ] ), 'data-mode="manage"' ) && wp_script_is( 'resatable-manage', 'enqueued' ) && ! wp_script_is( 'resatable-front', 'enqueued' ) );
ok( 'la liste seule n’ouvre jamais la gestion', false !== strpos( Shortcode::render( [ 'event' => 'test-manage', 'affichage' => 'liste' ] ), 'data-mode="list"' ) );
ok( 'page non indexée', ! empty( apply_filters( 'wp_robots', [] )['noindex'] ) );
unset( $_GET['gestion'] );
Events::regenerate_token( $eid, 'desk_token' );
ok( 'lien régénéré : l’ancien est refusé', 403 === call( 'GET', $base, null, $desk )[0] && Events::check_gm_token( $eid, $tokens->gm_token ) );

Events::delete( $eid );
echo $GLOBALS['rt_fail'] ? "\n{$GLOBALS['rt_fail']} ÉCHEC(S)\n" : "\nTout est bon.\n";
