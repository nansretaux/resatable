<?php
/**
 * Test des retours du 26/11 : préréglages, couleurs, lien du lieu, page détectée, duplication,
 * suppression de personnes, raisons précises des refus, shortcode « liste ».
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/test-retours.php
 */

use Resatable\Events;
use Resatable\People;
use Resatable\Shortcode;

require_once WP_PLUGIN_DIR . '/resatable/.dev/helpers.php';

function call( $method, $path, $body = null, $token = '' ) {
	$r = new WP_REST_Request( $method, $path );
	if ( null !== $body ) {
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( wp_json_encode( $body ) );
	}
	if ( $token ) {
		$r->set_header( 'X-Resatable-Token', $token );
	}
	$res = rest_do_request( $r );
	return [ $res->get_status(), $res->get_data() ];
}
function line( $label, $value ) {
	echo str_pad( $label, 52 ) . ' → ' . ( is_string( $value ) ? $value : wp_json_encode( $value, JSON_UNESCAPED_UNICODE ) ) . "\n";
}

wp_set_current_user( get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0]->ID );
foreach ( [ 'test-retours', 'test-retours-copie' ] as $slug ) {
	$old = Events::get_by_slug( $slug );
	if ( $old ) {
		Events::delete( $old['id'] );
	}
}
$d1 = wp_date( 'Y-m-d', strtotime( '+30 days' ) );
$d2 = wp_date( 'Y-m-d', strtotime( '+31 days' ) );

// 1. Préréglages par défaut et nouveaux réglages.
$defaults = Events::default_settings();
line( '1. préréglages par défaut', "{$defaults['max_duration']} min, {$defaults['players_min']} à {$defaults['players_max']} joueureuses" );

[ $st, $bad ] = call(
	'POST',
	'/resatable/v1/admin/events',
	[
		'name'     => 'Test retours',
		'slug'     => 'test-retours',
		'days'     => [ [ 'date' => $d1, 'start' => '10:00', 'end' => '23:00' ] ],
		'spaces'   => [ [ 'name' => 'A', 'spot_count' => 1 ] ],
		'settings' => [ 'location_url' => 'pas une adresse' ],
	]
);
line( '2. lien du lieu invalide', "$st " . ( $bad['message'] ?? '' ) );

[ $st, $ev ] = call(
	'POST',
	'/resatable/v1/admin/events',
	[
		'name'     => 'Test retours',
		'slug'     => 'test-retours',
		'status'   => 'gm_open',
		'location' => 'Salle des fêtes',
		'days'     => [ [ 'date' => $d1, 'start' => '10:00', 'end' => '23:00' ], [ 'date' => $d2, 'start' => '10:00', 'end' => '20:00' ] ],
		'settings' => [ 'location_url' => 'maps.google.com/?q=salle', 'color_bg' => '#FAFAFA', 'color_text' => '#111', 'gap_minutes' => 15, 'spread_spaces' => true ],
		'spaces'   => [
			[ 'name' => 'Grande salle', 'spot_count' => 1 ],
			[ 'name' => 'Cave', 'spot_count' => 1, 'hours' => [ $d1 => [ 'open' => true, 'start' => '10:00', 'end' => '13:00' ], $d2 => [ 'open' => false ] ] ],
		],
	]
);
line( '3. événement créé', "$st lien={$ev['settings']['location_url']} fond={$ev['settings']['color_bg']} texte={$ev['settings']['color_text']} (codes courts complétés)" );
line( '   page détectée (aucune pour l’instant)', var_export( $ev['page'], true ) . ', liens ' . var_export( $ev['links'], true ) );

// 4. Une page « liste » ne compte pas comme page de réservation ; la vraie page est retrouvée toute seule.
$list_page = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Programme', 'post_content' => '[resatable event="test-retours" affichage="liste"]' ] );
line( '4. page « liste » seule', var_export( Events::get( $ev['id'] )['page'], true ) );
[ $st, $ev ] = call( 'POST', "/resatable/v1/admin/events/{$ev['id']}/page" );
line( '   « Créer la page »', "$st « {$ev['page']['title']} » ({$ev['page']['status']}), lien joueureuses : " . ( $ev['links']['players'] ? 'oui' : 'non' ) );
line( '   « Créer la page » une 2e fois', call( 'POST', "/resatable/v1/admin/events/{$ev['id']}/page" )[1]['message'] );

// 5. Shortcode : variables de couleur et mode liste.
$html = Shortcode::render( [ 'event' => 'test-retours', 'affichage' => 'liste' ] );
preg_match( '/data-mode="(\w+)" style="([^"]+)"/', $html, $m );
line( '5. shortcode liste', "mode={$m[1]} style=" . html_entity_decode( $m[2] ) );

// 6. Page publique : couleurs et lien du lieu transmis.
wp_set_current_user( 0 );
[ , $state ] = call( 'GET', '/resatable/v1/public/events/test-retours' );
line( '6. état public', [ $state['event']['location_url'], $state['event']['color_bg'], $state['event']['color_text'] ] );

$e2 = Events::get( $ev['id'] );
$e2['settings'] = array_merge( $e2['settings'], [ 'info_url' => 'mimicfest.com/infos', 'ticket_url' => 'https://www.helloasso.com/x', 'ticket_players' => true ] );
Events::save( $e2, $ev['id'] );
[ , $state ] = call( 'GET', '/resatable/v1/public/events/test-retours' );
line( '6b. liens et billets', array_intersect_key( $state['event'], array_flip( [ 'info_url', 'ticket_url', 'ticket_players', 'ticket_gms', 'page_url' ] ) ) );
$e2['settings']['ticket_url'] = 'javascript:alert(1)';
$bad = Events::save( $e2, $ev['id'] );
line( '6c. lien dangereux refusé', is_wp_error( $bad ) ? $bad->get_error_message() : 'ACCEPTÉ : ' . $bad['settings']['ticket_url'] );

// 7. Raisons précises des refus.
global $wpdb;
$mj   = $wpdb->get_var( $wpdb->prepare( 'SELECT gm_token FROM ' . Events::table( 'events' ) . ' WHERE id = %d', $ev['id'] ) );
$base = '/resatable/v1/public/events/test-retours';
$gm   = fn( $p ) => rt_login( 'test-retours', $p, true );
$game = fn( $day, $start, $dur, $title = 'Partie' ) => [ 'title' => $title, 'universe' => 'Test', 'description' => 'Une partie de test.', 'themes' => [ 'horreur' ], 'duration' => $dur, 'players_min' => 2, 'players_max' => 4, 'starts_at' => "$day $start" ];
$why  = function ( $res ) {
	$d = $res[1];
	return $res[0] . ' ' . ( $d['message'] ?? 'ok' ) . ( ! empty( $d['data']['details'] ) ? ' | ' . implode( ' | ', $d['data']['details'] ) : '' );
};
call( 'POST', "$base/games", $game( $d1, '10:00', 180, 'Matinée' ), $gm( 'Ana' ) ); // Cave 10h–13h ou Grande salle
call( 'POST', "$base/games", $game( $d1, '10:00', 180, 'Matinée bis' ), $gm( 'Bea' ) );
$bad = call( 'POST', "$base/games", array_merge( $game( $d1, '10:00', 60 ), [ 'description' => ' ', 'themes' => [ 'inconnu' ] ] ), $gm( 'Cid' ) );
line( '7. description et thème obligatoires', $bad[0] . ' ' . $bad[1]['message'] );
line( '7a. 10h–13h, tout est pris', $why( call( 'POST', "$base/games", $game( $d1, '10:00', 180 ), $gm( 'Cid' ) ) ) );
line( '7b. 13h juste après (délai de 15 min)', $why( call( 'POST', "$base/games", $game( $d1, '13:00', 60 ), $gm( 'Cid' ) ) ) );
line( '7c. jour 2 à 19h, 2h (fin de l’événement)', $why( call( 'POST', "$base/games", $game( $d2, '19:00', 120 ), $gm( 'Cid' ) ) ) );
line( '7d. jour 1 à 22h, 2h (fermeture)', $why( call( 'POST', "$base/games", $game( $d1, '22:00', 120 ), $gm( 'Cid' ) ) ) );

// 8. Placement à la main par les orgas : raison précise.
wp_set_current_user( get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0]->ID );
$board  = call( 'GET', "/resatable/v1/admin/events/{$ev['id']}/board" )[1];
$spaces = array_column( $board['event']['spaces'], 'id', 'name' );
$cid    = array_values( array_filter( $board['people'], fn( $p ) => 'Cid' === $p['pseudo'] ) )[0]['id'];
$manual = fn( $space, $day, $start ) => call( 'POST', "/resatable/v1/admin/events/{$ev['id']}/games", $game( $day, $start, 60 ) + [ 'gm' => [ 'id' => $cid ], 'place' => [ 'space_id' => $spaces[ $space ], 'spot' => 1 ] ] );
line( '8a. orga : Cave le jour 2', $why( $manual( 'Cave', $d2, '14:00' ) ) );
line( '8b. orga : Cave à 15h le jour 1', $why( $manual( 'Cave', $d1, '15:00' ) ) );
line( '8c. orga : Grande salle à 11h', $why( $manual( 'Grande salle', $d1, '11:00' ) ) );

// 9. Suppression de personnes.
$player = rt_login( 'test-retours', 'Zoé' );
$e      = Events::get( $ev['id'] );
$e['status'] = 'open';
Events::save( $e, $e['id'] );
$first = $board['games'][0]['id'];
call( 'POST', "$base/games/$first/booking", null, $player );
$people = array_column( call( 'GET', "/resatable/v1/admin/events/{$ev['id']}/board" )[1]['people'], null, 'pseudo' );
line( '9a. supprimer Ana (mène une table)', call( 'DELETE', "/resatable/v1/admin/events/{$ev['id']}/people/{$people['Ana']['id']}" )[1]['message'] );
[ $st, $after ] = call( 'DELETE', "/resatable/v1/admin/events/{$ev['id']}/people/{$people['Zoé']['id']}" );
$games = array_column( $after['games'], null, 'id' );
line( '9b. supprimer Zoé (inscrite)', "$st, reste " . count( $after['people'] ) . " personnes, inscrit·es sur « {$games[ $first ]['title']} » : {$games[ $first ]['booked']}" );
line( '   journal', $after['log'][0]['action'] . ' ' . wp_json_encode( $after['log'][0]['details'], JSON_UNESCAPED_UNICODE ) );

// 10. Duplication : jours, espaces, options ; ni tables ni personnes ; en brouillon.
[ $st, $copy ] = call( 'POST', "/resatable/v1/admin/events/{$ev['id']}/duplicate" );
$copy_board    = call( 'GET', "/resatable/v1/admin/events/{$copy['id']}/board" )[1];
line(
	'10. duplication',
	"$st « {$copy['name']} » slug={$copy['slug']} statut={$copy['status']} espaces=" . implode( ',', array_column( $copy['spaces'], 'name' ) )
	. ' horaires cave gardés=' . var_export( ! empty( $copy['spaces'][1]['hours'] ), true )
	. ' tables=' . count( $copy_board['games'] ) . ' personnes=' . count( $copy_board['people'] )
	. ' lien lieu=' . $copy['settings']['location_url'] . ' page=' . var_export( $copy['page'], true )
);

// Nettoyage.
Events::delete( $ev['id'] );
Events::delete( $copy['id'] );
wp_delete_post( $list_page, true );
wp_delete_post( (int) $ev['page']['id'], true );
echo "nettoyé\n";
