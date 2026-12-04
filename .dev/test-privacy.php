<?php
/**
 * Test de la politique de confidentialité : textes par défaut, enregistrement, données envoyées à la page.
 * Remet l'aide du site comme elle était.
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/test-privacy.php
 */

use Resatable\Events;
use Resatable\Help;

$GLOBALS['rt_fail'] = 0;
function ok( $label, $cond, $extra = '' ) {
	$GLOBALS['rt_fail'] += $cond ? 0 : 1;
	echo ( $cond ? 'OK    ' : 'ÉCHEC ' ) . $label . ( $extra ? " ($extra)" : '' ) . "\n";
}

$saved = get_option( Help::OPTION );

$d = Help::defaults()['privacy'];
ok( 'par défaut : 6 parties', 6 === count( $d ) && 'Qui sommes-nous ?' === $d[0]['q'] && 'Tes droits' === $d[5]['q'] );
$all = implode( ' ', array_column( $d, 'a' ) );
ok( 'par défaut : délai et contact à remplir', str_contains( $all, '{jours}' ) && str_contains( $all, '{contact}' ) );

// Ancienne aide enregistrée sans politique : les textes par défaut s'ajoutent.
update_option( Help::OPTION, [ 'tw_intro' => 'x', 'safety_intro' => 'y', 'faq' => [], 'contact_enabled' => true ], false );
ok( 'aide enregistrée avant la v0.4.3 : politique par défaut', 6 === count( Help::get()['privacy'] ) );

$h = Help::save(
	array_merge(
		Help::get(),
		[
			'privacy' => [
				[ 'q' => 'Qui sommes-nous ?', 'a' => "Association Test\n<script>alert(1)</script>Adresse" ],
				[ 'q' => '', 'a' => 'sans titre' ],
				[ 'q' => 'Vide', 'a' => '  ' ],
			],
		]
	)
);
ok( 'enregistré : parties vides retirées', 1 === count( $h['privacy'] ) );
ok( 'enregistré : pas de HTML', ! str_contains( $h['privacy'][0]['a'], '<script' ) && str_contains( $h['privacy'][0]['a'], "\n" ), $h['privacy'][0]['a'] );
Help::save( array_merge( Help::get(), [ 'privacy' => [] ] ) );
ok( 'tout supprimé : liste vide (le lien disparaît)', [] === Help::get()['privacy'] );

// Données de la page de réservation.
$ev = Events::get_by_slug( 'reservation-demo' ) ?: Events::all()[0];
$r  = rest_do_request( new WP_REST_Request( 'GET', "/resatable/v1/public/events/{$ev['slug']}" ) )->get_data();
ok( 'page : délai et mail de contact envoyés', isset( $r['event']['retention_days'], $r['event']['contact_email'] ) && array_key_exists( 'privacy', $r['help'] ), "{$r['event']['retention_days']} j, « {$r['event']['contact_email']} »" );

if ( false === $saved ) {
	delete_option( Help::OPTION );
} else {
	update_option( Help::OPTION, $saved, false );
}
echo $GLOBALS['rt_fail'] ? "\n{$GLOBALS['rt_fail']} ÉCHEC(S)\n" : "\nTout est bon.\n";
