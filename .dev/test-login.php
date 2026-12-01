<?php
/**
 * Test de l'identification par mail (vérification, retour direct, limites) et de l'Inscription Rapide ⚡. Crée et supprime son propre événement.
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/test-login.php
 */

use Resatable\Cron;
use Resatable\Events;
use Resatable\People;
use Resatable\Schedule;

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
		preg_match( '/#connexion=(\w+)/', $atts['message'], $l );
		$mails[] = [ 'to' => $atts['to'], 'subject' => $atts['subject'], 'link' => $l[1] ?? '', 'html' => $atts['message'] ];
		return true; // Rien ne part, rien n'est capturé.
	},
	5,
	2
);
$last = function () use ( &$mails ) {
	return end( $mails );
};

$old = Events::get_by_slug( 'test-login' );
if ( $old ) {
	Events::delete( $old['id'] );
}
$day = wp_date( 'Y-m-d', strtotime( '+15 days' ) );
$ev  = Events::save(
	[
		'name'     => 'Test login',
		'slug'     => 'test-login',
		'status'   => 'open',
		'days'     => [ [ 'date' => $day, 'start' => '10:00', 'end' => '23:00' ] ],
		'settings' => [ 'players_min' => 1, 'cap_percent' => 25, 'cap_release' => 'manual' ],
		'spaces'   => [ [ 'name' => 'A', 'spot_count' => 3 ] ],
	]
);
$eid    = $ev['id'];
$base   = '/resatable/v1/public/events/test-login';
$tokens = $wpdb->get_row( $wpdb->prepare( 'SELECT gm_token, desk_token FROM ' . Events::table( 'events' ) . ' WHERE id = %d', $eid ) );
$logins = Events::table( 'logins' );
$people = fn() => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Events::table( 'people' ) . ' WHERE event_id = %d', $eid ) );

echo "== Joueureuse\n";
ok( 'ancienne route /identify supprimée', 404 === call( 'POST', "$base/identify", [ 'pseudo' => 'Alix' ] )[0] );
ok( 'mail invalide refusé', 400 === call( 'POST', "$base/login", [ 'email' => 'pas-un-mail' ] )[0] );
[ $st, $d ] = call( 'POST', "$base/login", [ 'email' => 'Alix@Example.org' ] );
ok( 'mail inconnu : demande le pseudo, aucun mail', 'pseudo' === $d['step'] && 0 === count( $mails ) );
ok( 'pseudo avec adresse web refusé', 400 === call( 'POST', "$base/login", [ 'email' => 'alix@example.org', 'pseudo' => 'va sur spam.com' ] )[0] );
ok( 'pseudo « Pierre.L » accepté', 'Pierre.L' === People::check_pseudo( 'Pierre.L' ) );
[ $st, $d ] = call( 'POST', "$base/login", [ 'email' => 'alix@example.org', 'pseudo' => ' Alix ' ] );
ok( 'mail de vérification envoyé', 'sent' === $d['step'] && $last()['link'], $last()['subject'] );
ok( 'le lien n’est pas dans la réponse', false === strpos( wp_json_encode( $d ), $last()['link'] ) && ! isset( $d['token'] ) );
$n = count( $mails );
[ , $d ] = call( 'POST', "$base/login", [ 'email' => 'alix@example.org', 'check' => true ] );
ok( '« J’ai cliqué » trop tôt : pas connecté·e, aucun mail de plus', 'waiting' === $d['step'] && count( $mails ) === $n );
ok( 'le compte n’existe pas avant vérification', 0 === $people() );
ok( 'lien non lisible en base', 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$logins} WHERE token_hash = %s", $last()['link'] ) ) );
$link = $last()['link'];
[ $st, $d ] = call( 'POST', "$base/login/verify", [ 'token' => $link ] );
ok( 'lien : compte créé et connecté', 200 === $st && 'Alix' === $d['me']['pseudo'] && 'alix@example.org' === $d['me']['email'] && $d['token'] );
$alix = $d['token'];
ok( 'lien réutilisé refusé', 403 === call( 'POST', "$base/login/verify", [ 'token' => $link ] )[0] );
ok( 'lien vide ou inventé refusé', 403 === call( 'POST', "$base/login/verify", [ 'token' => 'x' ] )[0] && 403 === call( 'POST', "$base/login/verify", [ 'token' => '' ] )[0] );

echo "== Retour sur un autre appareil\n";
$n = count( $mails );
[ $st, $d ] = call( 'POST', "$base/login", [ 'email' => ' ALIX@example.org ' ] );
ok( 'mail connu : connexion directe, sans mail ni pseudo', 200 === $st && $alix === $d['token'] && 'Alix' === $d['me']['pseudo'] && count( $mails ) === $n && 1 === $people() );
[ , $d ] = call( 'POST', "$base/login", [ 'email' => 'alix@example.org', 'pseudo' => 'Autre', 'check' => true ] );
ok( '« J’ai cliqué » après validation : connecté·e, pseudo inchangé', $alix === $d['token'] && 'Alix' === $d['me']['pseudo'] );

$sends = [];
for ( $i = 0; $i < 6; $i++ ) {
	$sends[] = call( 'POST', "$base/login", [ 'email' => 'spam@example.org', 'pseudo' => 'Spam' ] )[0];
}
ok( '5 mails par quart d’heure et par adresse', [ 200, 200, 200, 200, 200, 429 ] === $sends, implode( ',', $sends ) );
$wpdb->query( $wpdb->prepare( "UPDATE {$logins} SET expires_at = %s WHERE event_id = %d", Schedule::add_minutes( Schedule::now(), -1 ), $eid ) );
ok( 'lien périmé après 24 h', 403 === call( 'POST', "$base/login/verify", [ 'token' => $last()['link'] ] )[0] );

echo "== Pseudo pris entre-temps\n";
call( 'POST', "$base/login", [ 'email' => 'lou1@example.org', 'pseudo' => 'Lou' ] );
$l1 = $last()['link'];
call( 'POST', "$base/login", [ 'email' => 'lou2@example.org', 'pseudo' => 'lou' ] );
$l2 = $last()['link'];
call( 'POST', "$base/login/verify", [ 'token' => $l1 ] );
[ $st, $d ] = call( 'POST', "$base/login/verify", [ 'token' => $l2 ] );
ok( 'second « lou » : on demande un autre pseudo', 409 === $st && 'pseudo_taken' === $d['code'] );
[ $st, $d ] = call( 'POST', "$base/login/verify", [ 'token' => $l2, 'pseudo' => 'Lou.B' ] );
ok( 'le lien reste valable avec un autre pseudo', 200 === $st && 'Lou.B' === $d['me']['pseudo'] );

echo "== MJ\n";
ok( 'lien MJ faux refusé', 403 === call( 'POST', "$base/login", [ 'email' => 'mj@example.org', 'pseudo' => 'Morgane', 'mj' => 'faux' ] )[0] );
call( 'POST', "$base/login", [ 'email' => 'mj@example.org', 'pseudo' => 'Morgane', 'mj' => $tokens->gm_token ] );
[ , $d ] = call( 'POST', "$base/login/verify", [ 'token' => $last()['link'] ] );
ok( 'le lien MJ est gardé jusqu’à la validation', true === $d['me']['is_gm'] );
$gm = $d['token'];
[ , $d ] = call( 'POST', "$base/login", [ 'email' => 'lou1@example.org', 'mj' => $tokens->gm_token ] );
ok( 'joueureuse connue qui revient par le lien MJ : devient MJ', true === $d['me']['is_gm'] && 'valid' === $d['gm_link'] );
[ , $d ] = call( 'POST', "$base/games", [ 'title' => 'La table', 'universe' => 'Test', 'description' => 'Une partie de test.', 'themes' => [ 'horreur' ], 'duration' => 120, 'players_min' => 1, 'players_max' => 2, 'starts_at' => "$day 14:00" ], [ 'X-Resatable-Token' => $gm ] );
$game = $d['saved'];

echo "== Inscription Rapide\n";
$desk = [ 'X-Resatable-Desk' => $tokens->desk_token ];
ok( 'sans lien ou avec le lien MJ : refusé', 403 === call( 'GET', "$base/desk" )[0] && 403 === call( 'GET', "$base/desk", null, [ 'X-Resatable-Desk' => $tokens->gm_token ] )[0] );
ok( 'écriture sans lien refusée', 403 === call( 'POST', "$base/desk/people", [ 'pseudo' => 'Pirate' ] )[0] );
[ $st, $d ] = call( 'GET', "$base/desk", null, $desk );
$json = wp_json_encode( $d );
ok( 'aucun mail ni jeton dans les réponses', 200 === $st && false === strpos( $json, '@' ) && false === strpos( $json, $alix ) && false === strpos( $json, $tokens->gm_token ) );
$n = count( $mails );
[ , $d ] = call( 'POST', "$base/desk/people", [ 'pseudo' => 'Zoé' ], $desk );
$zoe = $d['saved'];
$z   = array_column( $d['people'], null, 'id' )[ $zoe ];
ok( '⚡ sans mail : créée, rien envoyé', false === $z['has_email'] && count( $mails ) === $n );
ok( 'mail mal tapé refusé (pas de ⚡ par erreur)', 400 === call( 'POST', "$base/desk/people", [ 'pseudo' => 'Yan', 'email' => 'yan@' ], $desk )[0] );
ok( 'pseudo déjà pris', 409 === call( 'POST', "$base/desk/people", [ 'pseudo' => 'ZOÉ' ], $desk )[0] );
[ $st, $d ] = call( 'POST', "$base/games/$game/booking", null, [ 'X-Resatable-Token' => $alix ] );
ok( 'Alix prend la seule place en ligne (25 % de 2)', 200 === $st );
[ $st, $d ] = call( 'POST', "$base/desk/games/$game/players/$zoe", null, $desk );
ok( 'l’accueil prend la place gardée', 200 === $st && 2 === $d['games'][0]['booked'] );
[ , $d ] = call( 'POST', "$base/desk/people", [ 'pseudo' => 'Max' ], $desk );
ok( 'jamais au-delà du maximum', 409 === call( 'POST', "$base/desk/games/$game/players/{$d['saved']}", null, $desk )[0] );
$n = count( $mails );
[ $st, $d ] = call( 'POST', "$base/desk/people/$zoe/email", [ 'email' => 'zoe@example.org' ], $desk );
ok( 'mail ajouté : lien d’espace envoyé', 200 === $st && true === array_column( $d['people'], null, 'id' )[ $zoe ]['has_email'] && count( $mails ) === $n + 1 && $last()['link'], $last()['subject'] );
[ $st, $d2 ] = call( 'POST', "$base/login/verify", [ 'token' => $last()['link'] ] );
ok( 'ce lien connecte Zoé, avec sa table', 200 === $st && 'Zoé' === $d2['me']['pseudo'] && [ $game ] === $d2['me']['bookings'] );
ok( 'l’accueil ne peut pas remplacer un mail', 409 === call( 'POST', "$base/desk/people/$zoe/email", [ 'email' => 'pirate@example.org' ], $desk )[0] );
[ $st, $d ] = call( 'DELETE', "$base/desk/games/$game/players/$zoe", null, $desk );
ok( 'annulation à l’accueil', 200 === $st && 1 === $d['games'][0]['booked'] );
ok( 'journal signé « Inscription Rapide »', 'Inscription Rapide' === $wpdb->get_var( $wpdb->prepare( 'SELECT actor FROM ' . Events::table( 'log' ) . " WHERE event_id = %d AND action = 'booking_cancelled' ORDER BY id DESC LIMIT 1", $eid ) ) );
$other = Events::get_by_slug( 'demo' );
if ( $other ) {
	ok( 'le lien ne marche pas sur un autre événement', 403 === call( 'GET', '/resatable/v1/public/events/demo/desk', null, $desk )[0] );
}
Events::regenerate_token( $eid, 'desk_token' );
ok( 'lien régénéré : l’ancien est refusé, le lien MJ ne change pas', 403 === call( 'GET', "$base/desk", null, $desk )[0] && Events::check_gm_token( $eid, $tokens->gm_token ) );

echo "== Page publique et données\n";
$state = wp_json_encode( call( 'GET', $base )[1] );
ok( 'ni mail ni lien Inscription Rapide côté public', false === strpos( $state, 'example.org' ) && false === strpos( $state, 'desk' ) );
[ , $d ] = call( 'GET', $base, null, [ 'X-Resatable-Token' => $alix ] );
ok( 'chacun·e ne voit que son propre mail', 'alix@example.org' === $d['me']['email'] && 1 === substr_count( wp_json_encode( $d ), 'example.org' ) );
Cron::purge( Schedule::add_minutes( "$day 23:00:00", 31 * 24 * 60 ), $eid );
ok( 'purge : plus aucun mail, demandes effacées', 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$logins} WHERE event_id = %d", $eid ) ) && 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Events::table( 'people' ) . " WHERE event_id = %d AND email NOT LIKE '%%.invalid'", $eid ) ) );

Events::delete( $eid );
echo $GLOBALS['rt_fail'] ? "\n{$GLOBALS['rt_fail']} ÉCHEC(S)\n" : "\nTout est bon.\n";
