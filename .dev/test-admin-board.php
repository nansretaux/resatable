<?php
/**
 * Test des actions des orgas (après seed.php).
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/test-admin-board.php
 */

use Resatable\Events;

$admin = get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0];
wp_set_current_user( $admin->ID );

$ev   = Events::get_by_slug( 'demo' );
$base = "/resatable/v1/admin/events/{$ev['id']}";

function call( $method, $path, $body = null ) {
	$r = new WP_REST_Request( $method, $path );
	if ( null !== $body ) {
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( wp_json_encode( $body ) );
	}
	$res = rest_do_request( $r );
	return [ $res->get_status(), $res->get_data() ];
}
function out( $label, $res, $extra = '' ) {
	echo str_pad( $label, 52 ) . " → {$res[0]} " . ( $res[1]['message'] ?? '' ) . $extra . "\n";
}

[ $st, $board ] = call( 'GET', "$base/board" );
echo "board → $st : " . count( $board['games'] ) . ' tables, ' . count( $board['people'] ) . " personnes\n";
$by     = array_column( $board['games'], null, 'title' );
$people = array_column( $board['people'], null, 'pseudo' );
$d1     = $ev['days'][0]['date'];
$space  = $ev['spaces'][2]['id']; // Chapiteau

$table = [ 'title' => 'Table créée sur place', 'universe' => 'Mörk Borg', 'description' => 'Une partie de test.', 'themes' => [ 'horreur' ], 'duration' => 120, 'players_min' => 3, 'players_max' => 5, 'starts_at' => "$d1 17:00" ];

$r = call( 'POST', "$base/games", $table + [ 'gm' => [ 'id' => $people['Lou']['id'] ] ] );
$new = $r[1]['saved'] ?? 0;
$g   = array_values( array_filter( $r[1]['games'] ?? [], fn( $x ) => $x['id'] === $new ) );
out( '1. table pour Lou (joueureuse → devient MJ)', $r, $g ? " {$g[0]['space']['name']}#{$g[0]['spot']}, Lou MJ = " . var_export( array_column( $r[1]['people'], null, 'pseudo' )['Lou']['is_gm'], true ) : '' );

out( '2. table pour une nouvelle personne sans mail', call( 'POST', "$base/games", array_merge( $table, [ 'starts_at' => "$d1 18:00" ] ) + [ 'gm' => [ 'pseudo' => 'Gaston', 'email' => '' ] ] ) );
out( '3. placement manuel Chapiteau#1 à 14h (libre ?)', call( 'POST', "$base/games", array_merge( $table, [ 'starts_at' => "$d1 14:00" ] ) + [ 'gm' => [ 'pseudo' => 'Hélène', 'email' => 'helene@example.test' ], 'place' => [ 'space_id' => $space, 'spot' => 1 ] ] ) );
out( '4. placement manuel Chapiteau#2 à 14h', call( 'POST', "$base/games", array_merge( $table, [ 'starts_at' => "$d1 14:00" ] ) + [ 'gm' => [ 'pseudo' => 'Hélène', 'email' => 'helene@example.test' ], 'place' => [ 'space_id' => $space, 'spot' => 2 ] ] ) );

$full = $by['Intrigues à la cour']['id'];
out( '5. inscrire Rémi sur une table complète', call( 'POST', "$base/games/$full/players", [ 'id' => $people['Rémi']['id'] ] ) );
$fdm = $by['Fin du monde, saison 2']['id'];
out( '6. inscrire une personne sur place sans mail', call( 'POST', "$base/games/$fdm/players", [ 'pseudo' => 'Visiteur·se 1', 'email' => '' ] ) );
[ $st, $b ] = call( 'GET', "$base/board" );
$players = array_column( array_column( $b['games'], null, 'id' )[ $fdm ]['players'], 'pseudo' );
echo '   inscrit·es Fin du monde : ' . implode( ', ', $players ) . "\n";
$visitor = array_column( $b['people'], null, 'pseudo' )['Visiteur·se 1'];
out( '7. retirer cette personne', call( 'DELETE', "$base/games/$fdm/players/{$visitor['id']}" ) );
out( '8. décocher MJ pour Morgane (mène des tables)', call( 'PUT', "$base/people/{$people['Morgane']['id']}", [ 'is_gm' => false ] ) );
out( '9. cocher MJ pour Jade', call( 'PUT', "$base/people/{$people['Jade']['id']}", [ 'is_gm' => true ] ) );

$manoir = $by['Le manoir des brumes'];
out(
	'10. déplacer Le manoir en Chapiteau#3',
	call(
		'PUT',
		"$base/games/{$manoir['id']}",
		[ 'title' => $manoir['title'], 'universe' => $manoir['universe'], 'description' => $manoir['description'], 'themes' => $manoir['themes'], 'duration' => $manoir['duration'], 'players_min' => $manoir['players_min'], 'players_max' => $manoir['players_max'], 'starts_at' => $manoir['starts_at'], 'place' => [ 'space_id' => $space, 'spot' => 3 ] ]
	)
);
out( '11. annuler la table de Lou', call( 'DELETE', "$base/games/$new" ) );
[ , $b ] = call( 'GET', "$base/board" );
echo "journal :\n";
foreach ( array_slice( $b['log'], 0, 6 ) as $l ) {
	echo "   {$l['at']} {$l['actor']} {$l['action']} " . wp_json_encode( $l['details'], JSON_UNESCAPED_UNICODE ) . "\n";
}
echo 'Gaston a un mail affiché ? ' . var_export( array_column( $b['people'], null, 'pseudo' )['Gaston']['email'], true ) . "\n";

wp_set_current_user( 0 );
out( '12. anonyme', call( 'GET', "$base/board" ) );
