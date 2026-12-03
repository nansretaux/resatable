<?php
/**
 * Test des espaces ouverts en plusieurs plages, des préréglages et des journées qui se chevauchent.
 * Crée et supprime son propre événement.
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/test-plages.php
 */

use Resatable\Events;
use Resatable\Placement;

require_once WP_PLUGIN_DIR . '/resatable/.dev/helpers.php';
wp_set_current_user( 0 );

$GLOBALS['rt_fail'] = 0;
function ok( $label, $cond, $extra = '' ) {
	$GLOBALS['rt_fail'] += $cond ? 0 : 1;
	echo ( $cond ? 'OK    ' : 'ÉCHEC ' ) . $label . ( $extra ? " ($extra)" : '' ) . "\n";
}

$old = Events::get_by_slug( 'test-plages' );
if ( $old ) {
	Events::delete( $old['id'] );
}
$d1   = wp_date( 'Y-m-d', strtotime( '+25 days' ) );
$d2   = wp_date( 'Y-m-d', strtotime( '+26 days' ) );
$base = [
	'name'   => 'Test plages',
	'slug'   => 'test-plages',
	'status' => 'open',
	'days'   => [ [ 'date' => $d1, 'start' => '10:00', 'end' => '23:00' ], [ 'date' => $d2, 'start' => '10:00', 'end' => '20:00' ] ],
];

echo "== Préréglages\n";
$d = Events::default_settings();
ok( 'nouveaux événements : 12h, 1 à 20, par défaut 4h et 3 à 5', [ 720, 1, 20, 240, 3, 5 ] === [ $d['max_duration'], $d['players_min'], $d['players_max'], $d['default_duration'], $d['default_min'], $d['default_max'] ] );
$e = Events::save( $base + [ 'spaces' => [ [ 'name' => 'A', 'spot_count' => 1 ] ], 'settings' => [ 'max_duration' => 180, 'players_min' => 2, 'players_max' => 4 ] ] );
$s = $e['settings'];
ok( 'valeurs par défaut ramenées dans les limites', 180 === $s['default_duration'] && 3 === $s['default_min'] && 4 === $s['default_max'], "{$s['default_duration']} min, {$s['default_min']} à {$s['default_max']}" );
$e2 = Events::save( array_merge( $e, [ 'settings' => array_merge( $s, [ 'max_duration' => 1440, 'default_duration' => 600, 'default_min' => 2, 'default_max' => 2 ] ) ] ), $e['id'] );
ok( 'jusqu’à 24h, valeurs par défaut gardées', 1440 === $e2['settings']['max_duration'] && 600 === $e2['settings']['default_duration'] && 2 === $e2['settings']['default_max'] );
Events::delete( $e['id'] );

echo "== Jours qui se chevauchent\n";
$bad = Events::save( array_merge( $base, [ 'days' => [ [ 'date' => $d1, 'start' => '14:00', 'end' => '08:00' ], [ 'date' => $d2, 'start' => '06:00', 'end' => '20:00' ] ], 'spaces' => [ [ 'name' => 'A', 'spot_count' => 1 ] ] ] ) );
ok( 'nocturne qui déborde sur le jour suivant : refusé', is_wp_error( $bad ), is_wp_error( $bad ) ? $bad->get_error_message() : '' );
$night = Events::save( array_merge( $base, [ 'days' => [ [ 'date' => $d1, 'start' => '14:00', 'end' => '08:00' ], [ 'date' => $d2, 'start' => '10:00', 'end' => '20:00' ] ], 'spaces' => [ [ 'name' => 'A', 'spot_count' => 1 ] ] ] ) );
ok( 'nocturne jusqu’à 8h, jour suivant dès 10h : accepté', ! is_wp_error( $night ) );
Events::delete( $night['id'] );

echo "== Plusieurs plages par jour\n";
$ranges = fn( ...$r ) => [ 'open' => true, 'ranges' => array_map( fn( $x ) => [ 'start' => $x[0], 'end' => $x[1] ], $r ) ];
$bad    = Events::save( $base + [ 'spaces' => [ [ 'name' => 'Salle', 'spot_count' => 1, 'hours' => [ $d1 => $ranges( [ '10:00', '14:00' ], [ '13:00', '20:00' ] ) ] ] ] ] );
ok( 'plages qui se chevauchent : refusé', is_wp_error( $bad ), is_wp_error( $bad ) ? $bad->get_error_message() : '' );
$ev = Events::save(
	$base + [
		'spaces' => [
			[ 'name' => 'Salle', 'spot_count' => 1, 'hours' => [ $d1 => $ranges( [ '15:00', '20:00' ], [ '10:00', '13:00' ] ), $d2 => [ 'open' => false ] ] ],
			// Ancien format (une seule plage) : toujours compris.
			[ 'name' => 'Cave', 'spot_count' => 1, 'hours' => [ $d1 => [ 'open' => true, 'start' => '18:00', 'end' => '23:00' ] ] ],
		],
	]
);
ok( 'enregistré, plages remises dans l’ordre', ! is_wp_error( $ev ) && '10:00' === $ev['spaces'][0]['hours'][ $d1 ]['ranges'][0]['start'] );
ok( 'ancien format lu comme une plage', [ [ 'start' => '18:00', 'end' => '23:00' ] ] === $ev['spaces'][1]['hours'][ $d1 ]['ranges'] );
$at = fn( $start, $duration ) => Placement::find( $ev, "$d1 $start:00", $duration );
$sp = array_column( $ev['spaces'], 'id', 'name' );
ok( '10h–13h : dans la première plage', $sp['Salle'] === ( $at( '10:00', 180 )['space_id'] ?? 0 ) );
ok( '15h–17h : dans la seconde plage', $sp['Salle'] === ( $at( '15:00', 120 )['space_id'] ?? 0 ) );
ok( '12h–16h : à cheval sur la pause, refusé', null === $at( '12:00', 240 ) );
[ $msg, $details ] = Placement::explain( $ev, "$d1 12:00:00", 240 );
ok( 'raison : les deux plages', str_contains( implode( ' ', $details ), 'Salle n’est ouvert que de 10h à 13h et de 15h à 20h' ), implode( ' | ', $details ) );
ok( '19h–21h : dans la Cave', $sp['Cave'] === ( $at( '19:00', 120 )['space_id'] ?? 0 ) );
$mj  = [ 'X-Resatable-Token' => rt_login( 'test-plages', 'Morgane', true ) ];
$r   = new WP_REST_Request( 'POST', '/resatable/v1/public/events/test-plages/check' );
$r->set_header( 'content-type', 'application/json' );
$r->set_header( 'X-Resatable-Token', $mj['X-Resatable-Token'] );
$r->set_body( wp_json_encode( [ 'starts_at' => "$d1 12:00", 'duration' => 240 ] ) );
$c   = rest_do_request( $r )->get_data();
$alt = array_map( fn( $a ) => substr( $a['starts_at'], 11 ) . " {$a['duration']}", $c['alternatives'] );
ok( 'solutions proposées dans les plages ouvertes', $c['conflicts'] && $alt, implode( ', ', $alt ) );
ok( 'jour fermé : rien', null === Placement::find( $ev, "$d2 11:00:00", 60 ) || $sp['Salle'] !== Placement::find( $ev, "$d2 11:00:00", 60 )['space_id'] );

Events::delete( $ev['id'] );

echo "== Plages horaires d'un jour de l'événement\n";
$bad = Events::save( array_merge( $base, [ 'days' => [ [ 'date' => $d1, 'ranges' => [ [ 'start' => '10:00', 'end' => '14:00' ], [ 'start' => '13:00', 'end' => '20:00' ] ] ] ], 'spaces' => [ [ 'name' => 'A', 'spot_count' => 1 ] ] ] ) );
ok( 'plages qui se chevauchent : refusé', is_wp_error( $bad ), is_wp_error( $bad ) ? $bad->get_error_message() : '' );
$ev = Events::save(
	array_merge(
		$base,
		[
			'days'   => [
				[ 'date' => $d1, 'start' => '00:00', 'end' => '00:00', 'ranges' => [ [ 'start' => '15:00', 'end' => '01:00' ], [ 'start' => '10:00', 'end' => '13:00' ] ] ],
				[ 'date' => $d2, 'start' => '10:00', 'end' => '20:00' ],
			],
			'spaces' => [
				[ 'name' => 'Salle', 'spot_count' => 1 ],
				[ 'name' => 'Cave', 'spot_count' => 1, 'hours' => [ $d1 => [ 'open' => true, 'ranges' => [ [ 'start' => '12:00', 'end' => '16:00' ] ] ] ] ],
			],
		]
	)
);
$day = $ev['days'][0];
ok( 'plages remises dans l’ordre, début et fin calculés', ! is_wp_error( $ev ) && '10:00' === $day['start'] && '01:00' === $day['end'] && '10:00' === $day['ranges'][0]['start'], is_wp_error( $ev ) ? $ev->get_error_message() : "{$day['start']}–{$day['end']}" );
ok( 'jour à une seule plage : pas de liste', ! isset( $ev['days'][1]['ranges'] ) );
$sp = array_column( $ev['spaces'], 'id', 'name' );
$at = fn( $start, $duration ) => Placement::find( $ev, "$d1 $start:00", $duration );
ok( '10h–13h : ouvert', $sp['Salle'] === ( $at( '10:00', 180 )['space_id'] ?? 0 ) );
ok( '13h–14h : pause, la Salle (horaires de l’événement) est fermée', $sp['Cave'] === ( $at( '13:00', 60 )['space_id'] ?? 0 ) );
ok( '12h–16h : seule la Cave, qui a ses propres horaires', $sp['Cave'] === ( $at( '12:00', 240 )['space_id'] ?? 0 ) );
ok( '23h–1h : la nuit suivante, dans la seconde plage', $sp['Salle'] === ( $at( '23:00', 120 )['space_id'] ?? 0 ) );
[ , $details ] = Placement::explain( $ev, "$d1 12:30:00", 60 );
ok( 'raison de la pause', str_contains( implode( ' ', $details ), 'Salle n’est ouvert que de 10h à 13h et de 15h à 1h' ), implode( ' | ', $details ) );
Events::delete( $ev['id'] );

echo $GLOBALS['rt_fail'] ? "\n{$GLOBALS['rt_fail']} ÉCHEC(S)\n" : "\nTout est bon.\n";
