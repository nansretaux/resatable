<?php
/**
 * Politique de confidentialité : parties (titre, texte) modifiables par les orgas, communes à tous les événements du site.
 * Dans les textes, {jours} devient le délai de suppression des mails de l'événement et {contact} son mail de contact.
 *
 * @package Resatable
 */

namespace Resatable;

defined( 'ABSPATH' ) || exit;

class Privacy {

	const OPTION = 'resatable_privacy';

	public static function defaults(): array {
		return [
			[
				'q' => 'Qui sommes-nous ?',
				'a' => 'Les orgas de l’événement. Tu peux nous écrire à {contact}.',
			],
			[
				'q' => 'Ce que nous enregistrons',
				'a' => 'Ton mail, ton pseudo, les tables que tu mènes, celles où tu es inscrit·e et tes favoris.',
			],
			[
				'q' => 'Pourquoi',
				'a' => 'Pour t’identifier et t’envoyer les infos sur tes tables (confirmations, changements, rappels). Les orgas peuvent voir ton mail pour te contacter au sujet d’une table. Il n’est jamais utilisé pour autre chose, ni transmis ou vendu à qui que ce soit.',
			],
			[
				'q' => 'Combien de temps',
				'a' => 'Ton mail est supprimé {jours} après la fin de l’événement. Ton pseudo et tes inscriptions restent jusqu’à ce que les orgas suppriment les infos de l’événement.',
			],
			[
				'q' => 'Dans ton navigateur',
				'a' => 'Un simple jeton de connexion, pour que tu restes identifié·e. Pas de cookie publicitaire ni de suivi.',
			],
			[
				'q' => 'Tes droits',
				'a' => 'Tu peux demander à voir, corriger ou supprimer tes données en écrivant à {contact}. Tu peux aussi saisir la CNIL : https://www.cnil.fr',
			],
		];
	}

	public static function get(): array {
		$saved = get_option( self::OPTION );
		if ( is_array( $saved ) ) {
			return $saved;
		}
		// v0.4.3 : la politique était enregistrée avec l'aide. On la reprend une fois pour toutes.
		$help = get_option( Help::OPTION );
		if ( is_array( $help ) && isset( $help['privacy'] ) && is_array( $help['privacy'] ) ) {
			$parts = self::clean( $help['privacy'] );
			update_option( self::OPTION, $parts, false );
			unset( $help['privacy'] );
			update_option( Help::OPTION, $help, false );
			return $parts;
		}
		return self::defaults();
	}

	/** Enregistre les parties ; une liste vide masque le lien « Politique de confidentialité ». */
	public static function save( array $parts ): array {
		$parts = self::clean( $parts );
		update_option( self::OPTION, $parts, false );
		return $parts;
	}

	public static function reset(): array {
		delete_option( self::OPTION );
		return self::defaults();
	}

	private static function clean( array $parts ): array {
		$out = [];
		foreach ( array_slice( $parts, 0, 30 ) as $item ) {
			$q = mb_substr( trim( sanitize_text_field( (string) ( $item['q'] ?? '' ) ) ), 0, 200 );
			$a = mb_substr( trim( sanitize_textarea_field( (string) ( $item['a'] ?? '' ) ) ), 0, 3000 );
			if ( '' !== $q && '' !== $a ) {
				$out[] = compact( 'q', 'a' );
			}
		}
		return $out;
	}
}
