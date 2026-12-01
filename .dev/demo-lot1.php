<?php
/**
 * Réglages de billetterie sur la démo et jetons pour essayer l'interface (ne supprime rien).
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/demo-lot1.php
 */

use Resatable\Events;
use Resatable\Games;

require_once WP_PLUGIN_DIR . '/resatable/.dev/helpers.php';

$e                              = Events::get_by_slug( 'demo' );
$e['settings']['ticket_url']     = 'https://www.helloasso.com/demo';
$e['settings']['info_url']       = 'https://mimicfest.com';
$e['settings']['ticket_gms']     = true;
$e['settings']['ticket_players'] = true;
$e                              = Events::save( $e, $e['id'] );
$token                          = rt_login( 'demo', 'Morgane' );
$person                         = Resatable\People::by_pseudo( $e['id'], 'Morgane' );
foreach ( Games::public_list( $e ) as $g ) {
	if ( 'Fin du monde, saison 2' === $g['title'] ) {
		Games::book( $e, $person, $g['id'], [ 'orga' => true ] );
	}
}
echo "TK=$token\nDK=" . explode( 'inscription-rapide=', $e['links']['desk'] )[1] . "\nGM=" . $e['links']['gm'] . "\n";
