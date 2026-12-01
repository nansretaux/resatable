<?php
/**
 * Test des mails (après seed.php). En local, les mails sont capturés dans uploads/resatable-mails/.
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/test-mails.php
 */

use Resatable\Cron;
use Resatable\Dev_Mail;
use Resatable\Events;
use Resatable\Mailer;
use Resatable\Schedule;

require_once WP_PLUGIN_DIR . '/resatable/.dev/helpers.php';

$dir = Dev_Mail::dir();
array_map( 'unlink', glob( "$dir/*.html" ) ?: [] );

$mails = [];
add_filter(
	'pre_wp_mail',
	function ( $short, $atts ) use ( &$mails ) {
		$mails[] = $atts['to'] . ' | ' . $atts['subject'];
		return $short;
	},
	5,
	2
);
$flush = function ( $label ) use ( &$mails ) {
	echo "== $label : " . count( $mails ) . " mail(s)\n";
	foreach ( $mails as $m ) {
		echo "   $m\n";
	}
	$mails = [];
};

$ev   = Events::get_by_slug( 'demo' );
$ev['settings']['contact_email']     = 'orgas@example.test';
$ev['settings']['reminders_gm']      = [ '7d', '24h', '2h' ];
$ev['settings']['reminders_players'] = [ '24h', '2h' ];
$ev   = Events::save( $ev, $ev['id'] );
$base = '/resatable/v1/public/events/demo';

function call( $method, $path, $body = null, $token = '' ) {
	$r = new WP_REST_Request( $method, $path );
	if ( null !== $body ) {
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( wp_json_encode( $body ) );
	}
	if ( $token ) {
		$r->set_header( 'X-Resatable-Token', $token );
	}
	return rest_do_request( $r )->get_data();
}

global $wpdb;
$mj      = $wpdb->get_var( $wpdb->prepare( 'SELECT gm_token FROM ' . Events::table( 'events' ) . ' WHERE id = %d', $ev['id'] ) );
$state   = call( 'GET', $base );
$by      = array_column( $state['games'], null, 'title' );
$player  = rt_login( 'demo', 'Testeuse' );
$gm      = rt_login( 'demo', 'Morgane', true );
$fdm     = $by['Fin du monde, saison 2']['id'];

call( 'POST', "$base/games/$fdm/booking", null, $player );
$flush( '1. inscription (confirmation à la joueureuse)' );

call( 'DELETE', "$base/games/$fdm/booking", null, $player );
$flush( '2. désinscription (info au ou à la MJ)' );

$d1 = $ev['days'][0]['date'];
$r  = call( 'POST', "$base/games", [ 'title' => 'Nouvelle table de Morgane', 'universe' => 'Kult', 'description' => 'Une partie de test.', 'themes' => [ 'horreur' ], 'duration' => 120, 'players_min' => 3, 'players_max' => 5, 'starts_at' => "$d1 16:00", 'triggers' => [ 'gore' ], 'safety_tools' => [ 'carte-x' ] ], $gm );
$new = $r['saved'];
$flush( '3. création de table (récap au ou à la MJ)' );

call( 'POST', "$base/games/$new/booking", null, $player );
$mails = [];
$g = array_column( $r['games'], null, 'id' )[ $new ];
call( 'PUT', "$base/games/$new", [ 'title' => $g['title'], 'universe' => 'Kult', 'description' => 'Une partie de test.', 'themes' => [ 'horreur' ], 'duration' => 120, 'players_min' => 3, 'players_max' => 5, 'starts_at' => "$d1 21:00" ], $gm );
$flush( '4. MJ déplace sa table (info aux inscrit·es)' );

call( 'DELETE', "$base/games/$new", null, $gm );
$flush( '5. MJ annule sa table (info aux inscrit·es)' );

// Rappels : on se place 24 h avant le début de « Le manoir des brumes ».
$manoir = $by['Le manoir des brumes'];
$at     = Schedule::add_minutes( $manoir['starts_at'] . ':00', -24 * 60 + 5 );
echo 'rappels envoyés à ' . $at . ' : ' . Mailer::send_reminders( $at, $ev['id'] ) . "\n";
$flush( '6. rappels 24 h (un mail par personne, regroupé)' );
echo 'relance au même moment : ' . Mailer::send_reminders( $at, $ev['id'] ) . " (rien en double)\n";
$mails = [];
$at7 = Schedule::add_minutes( $manoir['starts_at'] . ':00', -3 * 24 * 60 );
echo 'rappel « 1 semaine » à 3 jours du début : ' . Mailer::send_reminders( $at7, $ev['id'] ) . " (trop tard, pas envoyé)\n";
$mails = [];

// Mail de test des orgas.
wp_set_current_user( get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0]->ID );
$r = rest_do_request( new WP_REST_Request( 'POST', "/resatable/v1/admin/events/{$ev['id']}/test-mail" ) );
echo '7. mail de test → ' . $r->get_status() . "\n";
$flush( '   ' );

// Suppression des données 30 jours après la fin (uniquement l'événement de démo).
$windows = Schedule::windows( $ev['days'] );
echo '8. purge avant le délai : ' . Cron::purge( Schedule::add_minutes( end( $windows )['end'], 29 * 24 * 60 ), $ev['id'] ) . " événement(s)\n";
echo '   purge après le délai  : ' . Cron::purge( Schedule::add_minutes( end( $windows )['end'], 31 * 24 * 60 ), $ev['id'] ) . " événement(s)\n";
echo '   mails restants : ' . $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Events::table( 'people' ) . " WHERE event_id = %d AND email NOT LIKE '%%.invalid'", $ev['id'] ) ) . "\n";
call( 'POST', "$base/games/{$manoir['id']}/booking", null, $player );
$flush( '   inscription après purge (jeton effacé, rien ne part)' );

echo 'fichiers capturés : ' . count( glob( "$dir/*.html" ) ) . " dans $dir\n";
