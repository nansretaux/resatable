<?php
/**
 * Test de la politique de confidentialité : textes par défaut, reprise depuis l'aide (v0.4.3), enregistrement,
 * routes d'administration, données envoyées à la page. Remet l'aide et la politique du site comme elles étaient.
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/test-privacy.php
 */

use Resatable\Events;
use Resatable\Help;
use Resatable\Privacy;

$GLOBALS['rt_fail'] = 0;
function ok( $label, $cond, $extra = '' ) {
	$GLOBALS['rt_fail'] += $cond ? 0 : 1;
	echo ( $cond ? 'OK    ' : 'ÉCHEC ' ) . $label . ( $extra ? " ($extra)" : '' ) . "\n";
}
function call( $method, $path, $body = null ) {
	$r = new WP_REST_Request( $method, $path );
	if ( null !== $body ) {
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( wp_json_encode( $body ) );
	}
	$res = rest_do_request( $r );
	return [ $res->get_status(), $res->get_data() ];
}

$saved_help    = get_option( Help::OPTION );
$saved_privacy = get_option( Privacy::OPTION );

$d = Privacy::defaults();
ok( 'par défaut : 6 parties', 6 === count( $d ) && 'Qui sommes-nous ?' === $d[0]['q'] && 'Tes droits' === $d[5]['q'] );
$all = implode( ' ', array_column( $d, 'a' ) );
ok( 'par défaut : délai et contact à remplir', str_contains( $all, '{jours}' ) && str_contains( $all, '{contact}' ) );
ok( 'l’aide ne contient plus la politique', ! array_key_exists( 'privacy', Help::defaults() ) );

// Site resté en v0.4.3 : la politique modifiée était enregistrée avec l'aide.
delete_option( Privacy::OPTION );
update_option( Help::OPTION, [ 'tw_intro' => 'x', 'safety_intro' => 'y', 'faq' => [], 'contact_enabled' => true, 'privacy' => [ [ 'q' => 'Qui sommes-nous ?', 'a' => 'Association Test, 1 rue du Test.' ] ] ], false );
$p = Privacy::get();
ok( 'v0.4.3 : texte modifié repris', 1 === count( $p ) && 'Association Test, 1 rue du Test.' === $p[0]['a'] );
ok( 'v0.4.3 : retiré de l’aide', ! array_key_exists( 'privacy', get_option( Help::OPTION ) ) && 'x' === get_option( Help::OPTION )['tw_intro'] );
ok( 'v0.4.3 : enregistré à part', is_array( get_option( Privacy::OPTION ) ) );

// Aide jamais modifiée : texte par défaut.
delete_option( Privacy::OPTION );
delete_option( Help::OPTION );
ok( 'jamais modifiée : texte par défaut', 6 === count( Privacy::get() ) );

wp_set_current_user( 0 );
[ $status ] = call( 'PUT', '/resatable/v1/admin/privacy', [ 'parts' => [] ] );
ok( 'sans compte WordPress : refusé', in_array( $status, [ 401, 403 ], true ), $status );

wp_set_current_user( get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0]->ID );
[ $status, $got ] = call(
	'PUT',
	'/resatable/v1/admin/privacy',
	[
		'parts' => [
			[ 'q' => 'Qui sommes-nous ?', 'a' => "Association Test\n<script>alert(1)</script>Adresse" ],
			[ 'q' => '', 'a' => 'sans titre' ],
			[ 'q' => 'Vide', 'a' => '  ' ],
		],
	]
);
ok( 'enregistré : parties vides retirées', 200 === $status && 1 === count( $got ) );
ok( 'enregistré : pas de HTML', ! str_contains( $got[0]['a'], '<script' ) && str_contains( $got[0]['a'], "\n" ) );
[ , $got ] = call( 'GET', '/resatable/v1/admin/privacy' );
ok( 'relu', 1 === count( $got ) );

// Rétablir l'aide ne touche plus à la politique.
call( 'POST', '/resatable/v1/admin/help/reset' );
ok( 'rétablir l’aide : politique gardée', 1 === count( Privacy::get() ) );
[ , $got ] = call( 'POST', '/resatable/v1/admin/privacy/reset' );
ok( 'rétablir la politique : texte par défaut', 6 === count( $got ) && 6 === count( Privacy::get() ) );

call( 'PUT', '/resatable/v1/admin/privacy', [ 'parts' => [] ] );
ok( 'tout supprimé : liste vide (le lien disparaît)', [] === Privacy::get() );

// Données de la page de réservation.
call( 'POST', '/resatable/v1/admin/privacy/reset' );
$ev = Events::get_by_slug( 'reservation-demo' ) ?: Events::all()[0];
[ , $r ] = call( 'GET', "/resatable/v1/public/events/{$ev['slug']}" );
ok( 'page : politique, délai et mail de contact envoyés', 6 === count( $r['privacy'] ) && ! isset( $r['help']['privacy'] ) && isset( $r['event']['retention_days'], $r['event']['contact_email'] ) );

foreach ( [ Help::OPTION => $saved_help, Privacy::OPTION => $saved_privacy ] as $option => $value ) {
	if ( false === $value ) {
		delete_option( $option );
	} else {
		update_option( $option, $value, false );
	}
}
echo $GLOBALS['rt_fail'] ? "\n{$GLOBALS['rt_fail']} ÉCHEC(S)\n" : "\nTout est bon.\n";
