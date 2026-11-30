<?php
// Test manuel des routes admin : wp eval-file .dev/test-rest.php
function call( $method, $path, $body = null ) {
	$r = new WP_REST_Request( $method, $path );
	if ( $body !== null ) { $r->set_header( 'content-type', 'application/json' ); $r->set_body( wp_json_encode( $body ) ); }
	$res = rest_do_request( $r );
	return [ $res->get_status(), $res->get_data() ];
}
$out = function ( $label, $res ) { echo "== $label → {$res[0]}\n"; echo substr( wp_json_encode( $res[1], JSON_UNESCAPED_UNICODE ), 0, 400 ), "\n"; };

wp_set_current_user( 0 );
$out( 'anonyme GET', call( 'GET', '/resatable/v1/admin/events' ) );

wp_set_current_user( 1 );
$page = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'private', 'post_title' => 'Réservation test', 'post_content' => '[resatable event="test-rest"]' ] );

$out( 'invalide', call( 'POST', '/resatable/v1/admin/events', [ 'name' => '', 'days' => [ [ 'date' => '2027-02-30', 'start' => '10:00', 'end' => '10:00' ] ], 'settings' => [ 'players_min' => 6, 'players_max' => 4 ], 'spaces' => [ [ 'name' => '', 'spot_count' => 0 ] ] ] ) );

$ev = [
	'name' => 'Test REST', 'location' => 'Lyon', 'page_id' => $page, 'status' => 'open',
	'days' => [ [ 'date' => '2027-03-13', 'start' => '14:00', 'end' => '02:00' ], [ 'date' => '2027-03-12', 'start' => '18:00', 'end' => '23:30' ] ],
	'settings' => [ 'cap_percent' => 33, 'cap_release' => 'day_start', 'gap_minutes' => 30, 'reminders_gm' => [ '2h', '7d', 'bogus' ] ],
	'spaces' => [ [ 'name' => 'Grande salle', 'spot_count' => 10 ], [ 'name' => 'Chapiteau', 'spot_count' => 4, 'hours' => [ '2027-03-12' => [ 'open' => false ], '2027-03-13' => [ 'open' => true, 'start' => '15:00', 'end' => '20:00' ] ] ] ],
];
[ $st, $created ] = call( 'POST', '/resatable/v1/admin/events', $ev );
$out( 'création', [ $st, $created ] );
$id = $created['id'];
echo 'jours triés: ', implode( ',', wp_list_pluck( $created['days'], 'date' ) ), "\n";
echo 'rappels MJ: ', implode( ',', $created['settings']['reminders_gm'] ), "\n";
echo 'liens: ', wp_json_encode( $created['links'] ), ' shortcode ok: ', var_export( $created['page'], true ), "\n";

// Simule une table placée dans le chapiteau, emplacement 4.
global $wpdb;
$chap = $created['spaces'][1]['id'];
$wpdb->insert( $wpdb->prefix . 'rt_games', [ 'event_id' => $id, 'space_id' => $chap, 'spot' => 4, 'gm_id' => 1, 'title' => 'Test', 'starts_at' => '2027-03-13 15:00:00', 'duration_min' => 180, 'players_min' => 3, 'players_max' => 5, 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ] );

$upd = $created; $upd['spaces'][1]['spot_count'] = 2;
$out( 'réduire chapiteau occupé', call( 'PUT', "/resatable/v1/admin/events/$id", $upd ) );
$upd = $created; unset( $upd['spaces'][1] );
$out( 'supprimer chapiteau occupé', call( 'PUT', "/resatable/v1/admin/events/$id", $upd ) );
$upd = $created; $upd['spaces'] = array_reverse( $upd['spaces'] ); $upd['spaces'][] = [ 'name' => 'Bar', 'spot_count' => 2 ];
[ $st, $u ] = call( 'PUT', "/resatable/v1/admin/events/$id", $upd );
echo "== réordonner + ajouter → $st : ", implode( ' | ', array_map( fn( $s ) => "{$s['id']}:{$s['name']}", $u['spaces'] ) ), "\n";

[ $st, $t ] = call( 'POST', "/resatable/v1/admin/events/$id/token" );
echo "== nouveau token → $st, lien changé: ", var_export( $t['links']['gm'] !== $created['links']['gm'], true ), "\n";
[ $st, $c ] = call( 'POST', "/resatable/v1/admin/events/$id/cap", [ 'released' => true ] );
echo "== lever plafond → $st, cap_released=", var_export( $c['cap_released'], true ), "\n";

[ $st, $dup ] = call( 'POST', '/resatable/v1/admin/events', array_merge( $ev, [ 'page_id' => 0 ] ) );
echo "== doublon de nom → $st slug={$dup['slug']}\n";
echo '== shortcode: ', do_shortcode( '[resatable event="test-rest"]' ), "\n";

$out( 'suppression', call( 'DELETE', "/resatable/v1/admin/events/{$dup['id']}" ) );
$out( 'GET supprimé', call( 'GET', "/resatable/v1/admin/events/{$dup['id']}" ) );
echo 'tables restantes pour event test: ', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rt_games WHERE event_id=$id" ), "\n";

// Nettoyage.
call( "DELETE", "/resatable/v1/admin/events/$id" );
wp_delete_post( $page, true );
