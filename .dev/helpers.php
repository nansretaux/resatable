<?php
/**
 * Outils communs aux scripts de test.
 */

use Resatable\Events;
use Resatable\People;

if ( ! function_exists( 'rt_login' ) ) {
	/** Jeton d'une personne de test (créée avec un mail fictif si besoin), sans passer par le mail de connexion. */
	function rt_login( string $slug, string $pseudo, bool $gm = false ): string {
		$id     = (int) Events::get_by_slug( $slug )['id'];
		$person = People::by_pseudo( $id, $pseudo );
		if ( ! $person ) {
			$person = People::insert( $id, $pseudo, '', $gm );
		}
		return People::connect( $person, $gm )->token;
	}
}
