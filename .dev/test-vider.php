<?php
/**
 * Test de « Supprimer toutes les joueureuses et MJs » : profils, tables et inscriptions partent, l'événement reste.
 * Crée et supprime son propre événement.
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/test-vider.php
 */

use Resatable\Events;

require_once WP_PLUGIN_DIR . '/resatable/.dev/helpers.php';

$GLOBALS['rt_fail'] = 0;
function ok( $label, $cond, $extra = '' ) {
	$GLOBALS['rt_fail'] += $cond ? 0 : 1;
	echo ( $cond ? 'OK    ' : 'ÉCHEC ' ) . $label . ( $extra ? " ($extra)" : '' ) . "\n";
}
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

global $wpdb;
$count = fn( $t, $id ) => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Events::table( $t ) . ' WHERE event_id = %d', $id ) );

foreach ( [ 'test-vider', 'test-vider-autre' ] as $slug ) {
	$old = Events::get_by_slug( $slug );
	if ( $old ) {
		Events::delete( $old['id'] );
	}
}
$d1    = wp_date( 'Y-m-d', strtotime( '+28 days' ) );
$event = fn( $slug ) => Events::save(
	[
		'name'   => 'Test vider',
		'slug'   => $slug,
		'status' => 'open',
		'days'   => [ [ 'date' => $d1, 'start' => '10:00', 'end' => '23:00' ] ],
		'spaces' => [ [ 'name' => 'Salle', 'spot_count' => 3 ] ],
	]
);
$ev    = $event( 'test-vider' );
$other = $event( 'test-vider-autre' );

$game = [ 'title' => 'Partie', 'universe' => 'Test', 'description' => 'Une partie de test.', 'themes' => [ 'horreur' ], 'duration' => 120, 'players_min' => 2, 'players_max' => 4, 'starts_at' => "$d1 14:00" ];
foreach ( [ 'test-vider', 'test-vider-autre' ] as $slug ) {
	[ , $g ] = call( 'POST', "/resatable/v1/public/events/$slug/games", $game, rt_login( $slug, 'Ana', true ) );
	call( 'POST', "/resatable/v1/public/events/$slug/games/{$g['saved']}/booking", null, rt_login( $slug, 'Bea' ) );
	call( 'POST', "/resatable/v1/public/events/$slug/games/{$g['saved']}/booking", null, rt_login( $slug, 'Cid' ) );
}
ok( 'préparation : 3 personnes, 1 table', 3 === $count( 'people', $ev['id'] ) && 1 === $count( 'games', $ev['id'] ) );
$log = $count( 'log', $ev['id'] );

wp_set_current_user( 0 );
[ $status ] = call( 'DELETE', "/resatable/v1/admin/events/{$ev['id']}/people" );
ok( 'sans compte WordPress : refusé', in_array( $status, [ 401, 403 ], true ), $status );
ok( 'rien n’a été supprimé', 3 === $count( 'people', $ev['id'] ) );

wp_set_current_user( get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0]->ID );
[ $status, $done ] = call( 'DELETE', "/resatable/v1/admin/events/{$ev['id']}/people" );
ok( 'chiffres renvoyés : 3 personnes, 1 table, 2 inscriptions', 200 === $status && [ 'people' => 3, 'games' => 1, 'bookings' => 2 ] === $done, wp_json_encode( $done ) );
foreach ( [ 'people', 'games', 'logins' ] as $t ) {
	ok( "$t : vide", 0 === $count( $t, $ev['id'] ) );
}
ok( 'inscriptions orphelines : aucune', 0 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Events::table( 'bookings' ) . ' b LEFT JOIN ' . Events::table( 'games' ) . ' g ON g.id = b.game_id WHERE g.id IS NULL' ) );
$kept = Events::get( $ev['id'] );
ok( 'événement, jours et espaces gardés', $kept && 1 === count( $kept['days'] ) && 'Salle' === $kept['spaces'][0]['name'] );
ok( 'journal gardé', $log === $count( 'log', $ev['id'] ), "$log lignes" );
ok( 'l’autre événement n’est pas touché', 3 === $count( 'people', $other['id'] ) && 1 === $count( 'games', $other['id'] ) );
ok( 'on peut se réinscrire avec le même pseudo', (bool) rt_login( 'test-vider', 'Ana', true ) );

[ $status ] = call( 'DELETE', '/resatable/v1/admin/events/999999/people' );
ok( 'événement inconnu : 404', 404 === $status );

Events::delete( $ev['id'] );
Events::delete( $other['id'] );
echo $GLOBALS['rt_fail'] ? "\n{$GLOBALS['rt_fail']} ÉCHEC(S)\n" : "\nTout est bon.\n";
