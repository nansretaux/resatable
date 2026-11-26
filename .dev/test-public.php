<?php
/**
 * Test manuel des routes publiques (après seed.php).
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/test-public.php
 */

use Resatable\Events;

wp_set_current_user( 0 );
$base = '/resatable/v1/public/events/demo';

function call( $method, $path, $body = null, $token = '' ) {
	$r = new WP_REST_Request( $method, $path );
	if ( $body !== null ) {
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( wp_json_encode( $body ) );
	}
	if ( $token ) {
		$r->set_header( 'X-Resatable-Token', $token );
	}
	$res = rest_do_request( $r );
	return [ $res->get_status(), $res->get_data() ];
}
function show( $label, $res ) {
	$d = $res[1];
	$msg = $d['message'] ?? ( isset( $d['me'] ) ? 'me=' . wp_json_encode( $d['me'] ? [ $d['me']['pseudo'], 'gm=' . (int) $d['me']['is_gm'], 'b=' . implode( ',', $d['me']['bookings'] ), 'f=' . implode( ',', $d['me']['favorites'] ) ] : null, JSON_UNESCAPED_UNICODE ) : '' );
	echo str_pad( $label, 42 ) . " → {$res[0]} $msg\n";
}

[ $st, $state ] = call( 'GET', $base );
echo "GET anonyme → $st, " . count( $state['games'] ) . " tables, aucun mail exposé : " . ( false === strpos( wp_json_encode( $state ), '@example' ) ? 'oui' : 'NON' ) . "\n";
$games = array_column( $state['games'], null, 'title' );
foreach ( [ 'Le manoir des brumes', 'Intrigues à la cour', 'Néon & Chrome', 'Fin du monde, saison 2' ] as $title ) {
	$g = $games[ $title ];
	echo "  $title : {$g['booked']}/{$g['players_max']} capacité {$g['capacity']} → {$g['fill']}\n";
}

show( 'identification invalide', call( 'POST', "$base/identify", [ 'pseudo' => 'x' ] ) );
show( 'pseudo existant (casse ignorée)', call( 'POST', "$base/identify", [ 'pseudo' => 'pierre.l' ] ) );
[ $st, $me ] = call( 'POST', "$base/identify", [ 'pseudo' => '  Alix  ' ] );
show( 'nouvelle personne', [ $st, $me ] );
$token = $me['token'];
echo '  mail exposé à la personne : ' . var_export( $me['me']['email'], true ) . "\n";
show( 'même pseudo, autre appareil → même jeton', [ 200, [ 'message' => var_export( call( 'POST', "$base/identify", [ 'pseudo' => 'ALIX' ] )[1]['token'] === $token, true ) ] ] );
show( 'lien MJ invalide', call( 'POST', "$base/identify", [ 'pseudo' => 'Alix', 'mj' => 'faux' ] ) );

$id = fn( $t ) => $games[ $t ]['id'];
show( 'inscription sans jeton', call( 'POST', "$base/games/{$id('Néon & Chrome')}/booking" ) );
show( 'inscription table complète (4/4)', call( 'POST', "$base/games/{$id('Néon & Chrome')}/booking", null, $token ) );
show( 'inscription Pirates (14:00)', call( 'POST', "$base/games/{$id('Les pirates du lagon')}/booking", null, $token ) );
show( 'inscription Thé (15:00, chevauche)', call( 'POST', "$base/games/{$id('Thé chez les fées')}/booking", null, $token ) );
show( 'réinscription (idempotent)', call( 'POST', "$base/games/{$id('Les pirates du lagon')}/booking", null, $token ) );
show( 'favori Manoir', call( 'POST', "$base/games/{$id('Le manoir des brumes')}/favorite", null, $token ) );
show( 'désinscription Pirates', call( 'DELETE', "$base/games/{$id('Les pirates du lagon')}/booking", null, $token ) );
show( 'inscription Thé (maintenant libre)', call( 'POST', "$base/games/{$id('Thé chez les fées')}/booking", null, $token ) );

// Plafond 33 % avec levée à l'ouverture : 5 places → 2 en ligne.
$ev = Events::get_by_slug( 'demo' );
$ev['settings']['cap_percent'] = 33;
$ev['settings']['cap_release'] = 'event_start';
Events::save( $ev, $ev['id'] );
[ , $state ] = call( 'GET', $base );
$games = array_column( $state['games'], null, 'title' );
$g = $games['Le dernier train'];
echo "plafond 33 % : Le dernier train {$g['booked']}/{$g['players_max']} capacité {$g['capacity']} → {$g['fill']}\n";
show( 'inscription au-delà du plafond', call( 'POST', "$base/games/{$id('Le dernier train')}/booking", null, $token ) );
Events::set_cap_released( $ev['id'], true );
show( 'après levée manuelle', call( 'POST', "$base/games/{$id('Le dernier train')}/booking", null, $token ) );

// MJ : Morgane passe par le lien MJ, et ne peut pas s'inscrire pendant sa propre table.
[ , $m ] = call( 'POST', "$base/identify", [ 'pseudo' => 'Morgane' ] );
show( 'MJ s’inscrit pendant sa table', call( 'POST', "$base/games/{$id('La couronne brisée')}/booking", null, $m['token'] ) );
show( 'MJ s’inscrit à sa propre table', call( 'POST', "$base/games/{$id('Le manoir des brumes')}/booking", null, $m['token'] ) );

// Table annulée : Alix, inscrite à « Thé chez les fées », le voit sur la page.
global $wpdb;
$wpdb->update( Events::table( 'games' ), [ 'status' => 'cancelled' ], [ 'id' => $id( 'Thé chez les fées' ) ] );
[ , $st ] = call( 'GET', $base, null, $token );
echo 'tables annulées signalées à Alix : ' . implode( ', ', array_column( $st['me']['cancelled'], 'title' ) ) . "\n";

// Remise en état.
$ev = Events::get_by_slug( 'demo' );
$ev['settings']['cap_percent'] = 0;
Events::save( $ev, $ev['id'] );
Events::set_cap_released( $ev['id'], false );
