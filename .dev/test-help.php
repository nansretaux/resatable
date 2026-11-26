<?php
/**
 * Test de l'aide / FAQ et du formulaire de contact (après seed.php).
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/mimicfest/.dev/test-help.php
 */

use Resatable\Catalog;
use Resatable\Help;

function call( $method, $path, $body = null ) {
	$r = new WP_REST_Request( $method, $path );
	if ( null !== $body ) {
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( wp_json_encode( $body ) );
	}
	$res = rest_do_request( $r );
	return [ $res->get_status(), $res->get_data() ];
}

$mails = [];
add_filter(
	'pre_wp_mail',
	function ( $short, $atts ) use ( &$mails ) {
		$mails[] = $atts['to'] . ' | ' . $atts['subject'] . ' | ' . implode( ' ; ', array_filter( (array) $atts['headers'], fn( $h ) => str_starts_with( $h, 'Reply-To' ) ) );
		return $short;
	},
	5,
	2
);

wp_set_current_user( get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0]->ID );
[ $st, $d ] = call( 'GET', '/resatable/v1/admin/help' );
echo "GET aide → $st : " . count( $d['help']['faq'] ) . ' questions, ' . count( $d['catalog']['triggers'] ) . " TW\n";

$catalog = $d['catalog'];
$catalog['triggers'][0]['label']       = 'Violence physique';           // renommage : l'id « violence » est gardé
$catalog['triggers'][]                  = [ 'label' => 'Clowns', 'description' => 'Présence de clowns.' ];
$catalog['triggers'][]                  = [ 'label' => 'Clowns', 'description' => 'Doublon.' ];
$catalog['themes']                      = array_slice( $catalog['themes'], 1 ); // retire « Fantastique »
$help                                   = $d['help'];
$help['faq'][]                          = [ 'q' => 'Où se garer ?', 'a' => 'Voir https://mimicfest.com/infos' ];
$help['faq'][]                          = [ 'q' => '', 'a' => 'réponse sans question, ignorée' ];
[ $st, $d ] = call( 'PUT', '/resatable/v1/admin/help', [ 'help' => $help, 'catalog' => $catalog ] );
$ids = array_column( $d['catalog']['triggers'], 'id' );
echo "PUT aide → $st : TW ids " . implode( ',', array_slice( $ids, 0, 1 ) ) . ' … ' . implode( ',', array_slice( $ids, -2 ) ) . ', ' . count( $d['help']['faq'] ) . " questions\n";

wp_set_current_user( 0 );
[ , $state ] = call( 'GET', '/resatable/v1/public/events/demo' );
$tw = array_column( $state['catalog']['triggers'], 'label', 'id' );
echo 'page publique : violence = « ' . $tw['violence'] . ' », thème fantasy présent ? ' . var_export( in_array( 'fantasy', array_column( $state['catalog']['themes'], 'id' ), true ), true ) . ', aide incluse ? ' . var_export( isset( $state['help']['faq'] ), true ) . "\n";

$base = '/resatable/v1/public/events/demo/contact';
echo 'contact invalide → ' . call( 'POST', $base, [ 'name' => 'A', 'email' => 'x', 'message' => 'court' ] )[1]['message'] . "\n";
echo 'contact robot (champ piège) → ' . call( 'POST', $base, [ 'name' => 'Bot', 'email' => 'bot@example.org', 'message' => 'Achetez mes pilules !!!', 'website' => 'http://spam' ] )[0] . ', mails : ' . count( $mails ) . "\n";
echo 'contact valide → ' . call( 'POST', $base, [ 'name' => 'Camille', 'email' => 'camille@example.org', 'message' => 'Bonjour, y a-t-il un vestiaire ?' ] )[0] . "\n";
foreach ( $mails as $m ) {
	echo "   $m\n";
}
$codes = [];
for ( $i = 0; $i < 4; $i++ ) {
	$codes[] = call( 'POST', $base, [ 'name' => 'Camille', 'email' => 'camille@example.org', 'message' => 'Message répété ' . $i ] )[0];
}
echo 'limite anti-abus (5 par 10 min) → ' . implode( ',', $codes ) . "\n";

Help::reset();
Catalog::reset();
echo 'remise à zéro → ' . count( Help::get()['faq'] ) . ' questions, violence = « ' . Catalog::get()['triggers']['violence'][0] . " »\n";
