<?php
/**
 * Participant·es d'un événement (MJ et joueureuses), sans compte WordPress.
 * Identité = mail (unique par événement) ; le pseudo est le nom affiché (unique aussi).
 * Le navigateur garde un jeton qui évite de se réidentifier.
 *
 * @package Resatable
 */

namespace Resatable;

use WP_Error;

defined( 'ABSPATH' ) || exit;

class People {

	public static function by_token( int $event_id, string $token ): ?object {
		global $wpdb;
		if ( strlen( $token ) < 20 ) {
			return null;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . Events::table( 'people' ) . ' WHERE event_id = %d AND token = %s', $event_id, $token )
		);
		return $row ? $row : null;
	}

	public static function by_email( int $event_id, string $email ): ?object {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . Events::table( 'people' ) . ' WHERE event_id = %d AND email = %s', $event_id, $email )
		);
		return $row ? $row : null;
	}

	private static function pseudo_taken( int $event_id, string $pseudo, int $except_id = 0 ): bool {
		global $wpdb;
		// La collation de la base ignore la casse : « pierre » et « Pierre » sont le même pseudo.
		return (bool) $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM ' . Events::table( 'people' ) . ' WHERE event_id = %d AND pseudo = %s AND id <> %d', $event_id, $pseudo, $except_id )
		);
	}

	/**
	 * @param string $choice '' (premier essai), 'keep' (garder l'ancien pseudo) ou 'update' (prendre le nouveau).
	 * @param bool   $as_gm  Arrivé·e par un lien MJ valide.
	 * @return object|WP_Error La personne, avec son jeton.
	 */
	public static function identify( int $event_id, string $pseudo, string $email, string $choice, bool $as_gm ) {
		global $wpdb;
		$table = Events::table( 'people' );

		$pseudo = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( $pseudo ) ) );
		$email  = strtolower( trim( sanitize_email( $email ) ) );

		$errors = [];
		if ( mb_strlen( $pseudo ) < 2 || mb_strlen( $pseudo ) > 40 ) {
			$errors[] = 'Ton pseudo doit faire entre 2 et 40 caractères.';
		}
		if ( ! is_email( $email ) ) {
			$errors[] = 'Ton adresse mail ne semble pas valide.';
		}
		if ( $errors ) {
			return new WP_Error( 'invalid_identity', implode( ' ', $errors ), [ 'status' => 400 ] );
		}

		$person = self::by_email( $event_id, $email );

		if ( $person ) {
			if ( 0 !== strcasecmp( $person->pseudo, $pseudo ) ) {
				if ( '' === $choice ) {
					return new WP_Error(
						'pseudo_differs',
						sprintf( 'Avec ce mail, ton pseudo était « %s ».', $person->pseudo ),
						[
							'status'       => 409,
							'known_pseudo' => $person->pseudo,
						]
					);
				}
				if ( 'update' === $choice ) {
					if ( self::pseudo_taken( $event_id, $pseudo, (int) $person->id ) ) {
						return self::pseudo_taken_error();
					}
					$wpdb->update( $table, [ 'pseudo' => $pseudo ], [ 'id' => $person->id ] );
				}
			}
			$changes = [];
			if ( $as_gm && ! $person->is_gm ) {
				$changes['is_gm'] = 1;
			}
			if ( '' === $person->token ) {
				$changes['token'] = self::new_token();
			}
			if ( $changes ) {
				$wpdb->update( $table, $changes, [ 'id' => $person->id ] );
			}
			return self::by_email( $event_id, $email );
		}

		if ( self::pseudo_taken( $event_id, $pseudo ) ) {
			return self::pseudo_taken_error();
		}

		$ok = $wpdb->insert(
			$table,
			[
				'event_id'   => $event_id,
				'pseudo'     => $pseudo,
				'email'      => $email,
				'is_gm'      => $as_gm ? 1 : 0,
				'token'      => self::new_token(),
				'created_at' => current_time( 'mysql' ),
			]
		);
		if ( ! $ok ) {
			// Cas rare : deux identifications simultanées avec le même mail.
			$person = self::by_email( $event_id, $email );
			return $person ? $person : new WP_Error( 'db_error', 'Impossible de t’identifier, réessaie.', [ 'status' => 500 ] );
		}
		return self::by_email( $event_id, $email );
	}

	public static function make_gm( object $person ): void {
		global $wpdb;
		$wpdb->update( Events::table( 'people' ), [ 'is_gm' => 1 ], [ 'id' => $person->id ] );
	}

	private static function pseudo_taken_error(): WP_Error {
		return new WP_Error(
			'pseudo_taken',
			'Pseudo déjà pris ! Ajoute une initiale ou un chiffre (ex. Pierre.L).',
			[ 'status' => 409 ]
		);
	}

	private static function new_token(): string {
		return wp_generate_password( 40, false );
	}
}
