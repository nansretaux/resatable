<?php
/**
 * Test du placement automatique et de la création / modification / annulation de tables.
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/mimicfest/.dev/test-placement.php
 */

use Resatable\Events;

wp_set_current_user( 0 );

$old = Events::get_by_slug( 'test-placement' );
if ( $old ) {
	Events::delete( $old['id'] );
}
$d1 = wp_date( 'Y-m-d', strtotime( '+20 days' ) );
$d2 = wp_date( 'Y-m-d', strtotime( '+21 days' ) );

$ev = Events::save(
	[
		'name'     => 'Test placement',
		'slug'     => 'test-placement',
		'status'   => 'gm_open',
		'days'     => [ [ 'date' => $d1, 'start' => '10:00', 'end' => '23:00' ], [ 'date' => $d2, 'start' => '10:00', 'end' => '23:00' ] ],
		'settings' => [ 'players_min' => 2, 'players_max' => 6, 'max_duration' => 300, 'gap_minutes' => 15, 'spread_spaces' => true ],
		'spaces'   => [
			[ 'name' => 'A', 'spot_count' => 2 ],
			[ 'name' => 'B', 'spot_count' => 1, 'hours' => [ $d1 => [ 'open' => true, 'start' => '10:00', 'end' => '18:00' ], $d2 => [ 'open' => false ] ] ],
		],
	]
);
$token = Events::get( $ev['id'] )['links'] ? '' : '';
global $wpdb;
$mj   = $wpdb->get_var( $wpdb->prepare( 'SELECT gm_token FROM ' . Events::table( 'events' ) . ' WHERE id = %d', $ev['id'] ) );
$base = '/resatable/v1/public/events/test-placement';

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
function where( $data ) {
	if ( ! isset( $data['saved'] ) ) {
		$alt = isset( $data['data']['alternatives'] ) ? ' alternatives=' . implode( ' | ', array_map( fn( $a ) => "{$a['kind']} {$a['starts_at']} {$a['duration']}min", $data['data']['alternatives'] ) ) : '';
		return ( $data['message'] ?? '?' ) . $alt;
	}
	$g = array_values( array_filter( $data['games'], fn( $g ) => $g['id'] === $data['saved'] ) )[0];
	return "{$g['space']['name']}#{$g['spot']} {$g['starts_at']}–" . substr( $g['ends_at'], 11 );
}
function gm( $base, $pseudo, $mj ) {
	return call( 'POST', "$base/identify", [ 'pseudo' => $pseudo, 'email' => strtolower( $pseudo ) . '@test.example', 'mj' => $mj ] )[1]['token'];
}

$gms  = array_map( fn( $p ) => gm( $base, $p, $mj ), [ 'Ana', 'Bea', 'Cid', 'Dan', 'Eve' ] );
$game = fn( $start, $duration = 240, $extra = [] ) => array_merge(
	[ 'title' => 'Partie test', 'universe' => 'Test', 'duration' => $duration, 'players_min' => 2, 'players_max' => 4, 'starts_at' => "$d1 $start", 'themes' => [ 'horreur', 'inconnu' ] ],
	$extra
);
$show = function ( $label, $res ) {
	echo str_pad( $label, 46 ) . " → {$res[0]} " . where( $res[1] ) . "\n";
};

$r1 = call( 'POST', "$base/games", $game( '14:00' ), $gms[0] );
$show( '1. Ana 14h (répartir : A vide)', $r1 );
$show( '2. Bea 14h (B moins chargé que A)', call( 'POST', "$base/games", $game( '14:00' ), $gms[1] ) );
$show( '3. Cid 14h (A#2)', call( 'POST', "$base/games", $game( '14:00' ), $gms[2] ) );
$show( '4. Dan 14h (complet)', call( 'POST', "$base/games", $game( '14:00' ), $gms[3] ) );
$show( '5. Dan 10h 4h (finit 14h + délai)', call( 'POST', "$base/games", $game( '10:00' ), $gms[3] ) );
$show( '6. Ana 15h (déjà MJ à 14h)', call( 'POST', "$base/games", $game( '15:00' ), $gms[0] ) );
$show( '7. joueureuse sans lien MJ', call( 'POST', "$base/games", $game( '19:00' ), call( 'POST', "$base/identify", [ 'pseudo' => 'Zoé', 'email' => 'zoe@test.example' ] )[1]['token'] ) );
$show( '8. durée trop longue', call( 'POST', "$base/games", $game( '19:00', 360 ), $gms[3] ) );
$show( '9. 22h 2h (dépasse la fermeture)', call( 'POST', "$base/games", $game( '22:00', 120 ), $gms[3] ) );

$id1 = $r1[1]['saved'];
echo 'thèmes gardés (inconnu retiré) : ' . implode( ',', array_values( array_filter( $r1[1]['games'], fn( $g ) => $g['id'] === $id1 ) )[0]['themes'] ) . "\n";

$show( '10. Ana déplace sa table à 19h (garde A#1)', call( 'PUT', "$base/games/$id1", $game( '19:00' ), $gms[0] ) );
$show( '11. Dan reprend 14h libéré', call( 'POST', "$base/games", $game( '14:00' ), $gms[3] ) );
$show( '12. Eve modifie la table d’Ana', call( 'PUT', "$base/games/$id1", $game( '19:00' ), $gms[4] ) );

// Inscriptions : passage en « open » puis 3 inscrit·es sur la table d'Ana.
$e = Events::get( $ev['id'] );
$e['status'] = 'open';
Events::save( $e, $e['id'] );
foreach ( [ 'p1', 'p2', 'p3' ] as $p ) {
	$t = call( 'POST', "$base/identify", [ 'pseudo' => $p, 'email' => "$p@test.example" ] )[1]['token'];
	call( 'POST', "$base/games/$id1/booking", null, $t );
}
$show( '13. Ana baisse le max à 2 (3 inscrit·es)', call( 'PUT', "$base/games/$id1", $game( '19:00', 240, [ 'players_max' => 2 ] ), $gms[0] ) );
[ , $st ] = call( 'GET', $base, null, $gms[0] );
echo '14. Ana voit ses inscrit·es : ' . implode( ', ', (array) $st['me']['gm_players']->{$id1} ) . "\n";
$show( '15. Ana annule sa table', call( 'DELETE', "$base/games/$id1", null, $gms[0] ) );
[ , $st ] = call( 'GET', $base );
echo '16. tables actives restantes : ' . count( $st['games'] ) . "\n";

Events::delete( $ev['id'] );
