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

	/** Les personnes inscrites sur place sans mail reçoivent une adresse fictive, jamais utilisée. */
	const NO_EMAIL_DOMAIN = 'sans-mail.resatable.invalid';

	public static function public_email( string $email ): string {
		return str_ends_with( $email, '@' . self::NO_EMAIL_DOMAIN ) ? '' : $email;
	}

	public static function get( int $event_id, int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Events::table( 'people' ) . ' WHERE event_id = %d AND id = %d', $event_id, $id ) );
		return $row ? $row : null;
	}

	/**
	 * Toutes les personnes de l'événement, avec leurs tables (pour les listes des orgas).
	 */
	public static function all( int $event_id ): array {
		global $wpdb;
		$rows     = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Events::table( 'people' ) . ' WHERE event_id = %d ORDER BY pseudo', $event_id ) );
		$bookings = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT b.person_id, b.game_id FROM ' . Events::table( 'bookings' ) . ' b
				INNER JOIN ' . Events::table( 'games' ) . " g ON g.id = b.game_id
				WHERE g.event_id = %d AND g.status = 'active'",
				$event_id
			)
		);
		$gm_games = $wpdb->get_results(
			$wpdb->prepare( 'SELECT gm_id, id FROM ' . Events::table( 'games' ) . " WHERE event_id = %d AND status = 'active' ORDER BY starts_at", $event_id )
		);

		$by_person = [];
		foreach ( $bookings ? $bookings : [] as $b ) {
			$by_person[ (int) $b->person_id ][] = (int) $b->game_id;
		}
		$by_gm = [];
		foreach ( $gm_games ? $gm_games : [] as $g ) {
			$by_gm[ (int) $g->gm_id ][] = (int) $g->id;
		}

		return array_map(
			fn( $p ) => [
				'id'       => (int) $p->id,
				'pseudo'   => $p->pseudo,
				'email'    => self::public_email( $p->email ),
				'is_gm'    => (bool) $p->is_gm,
				'bookings' => $by_person[ (int) $p->id ] ?? [],
				'gm_games' => $by_gm[ (int) $p->id ] ?? [],
				'created'  => substr( $p->created_at, 0, 16 ),
			],
			$rows ? $rows : []
		);
	}

	/**
	 * Personne ajoutée par les orgas (sur place notamment) : le mail est facultatif.
	 * Si le mail existe déjà, on renvoie la personne existante.
	 *
	 * @return object|WP_Error
	 */
	public static function create_by_orga( int $event_id, string $pseudo, string $email, bool $is_gm ) {
		global $wpdb;
		$pseudo = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( $pseudo ) ) );
		$email  = strtolower( trim( sanitize_email( $email ) ) );

		if ( mb_strlen( $pseudo ) < 2 || mb_strlen( $pseudo ) > 40 ) {
			return new WP_Error( 'invalid_identity', 'Le pseudo doit faire entre 2 et 40 caractères.', [ 'status' => 400 ] );
		}
		if ( '' !== $email && ! is_email( $email ) ) {
			return new WP_Error( 'invalid_identity', 'Ce mail ne semble pas valide (laisse vide si la personne n’en donne pas).', [ 'status' => 400 ] );
		}
		if ( '' !== $email ) {
			$existing = self::by_email( $event_id, $email );
			if ( $existing ) {
				if ( $is_gm && ! $existing->is_gm ) {
					self::make_gm( $existing );
				}
				return self::get( $event_id, (int) $existing->id );
			}
		}
		if ( self::pseudo_taken( $event_id, $pseudo ) ) {
			return new WP_Error( 'pseudo_taken', sprintf( 'Le pseudo « %s » est déjà pris : choisis la personne dans la liste ou ajoute une initiale.', $pseudo ), [ 'status' => 409 ] );
		}

		$wpdb->insert(
			Events::table( 'people' ),
			[
				'event_id'   => $event_id,
				'pseudo'     => $pseudo,
				'email'      => '' !== $email ? $email : wp_generate_password( 16, false ) . '@' . self::NO_EMAIL_DOMAIN,
				'is_gm'      => $is_gm ? 1 : 0,
				'token'      => self::new_token(),
				'created_at' => current_time( 'mysql' ),
			]
		);
		$id = (int) $wpdb->insert_id;
		return $id ? self::get( $event_id, $id ) : new WP_Error( 'db_error', 'Impossible d’ajouter cette personne.', [ 'status' => 500 ] );
	}

	/**
	 * Modification par les orgas : pseudo, mail, statut MJ.
	 *
	 * @return object|WP_Error
	 */
	public static function update_by_orga( int $event_id, int $id, array $data ) {
		global $wpdb;
		$person = self::get( $event_id, $id );
		if ( ! $person ) {
			return new WP_Error( 'not_found', 'Personne introuvable.', [ 'status' => 404 ] );
		}
		$changes = [];
		if ( isset( $data['pseudo'] ) ) {
			$pseudo = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $data['pseudo'] ) ) );
			if ( mb_strlen( $pseudo ) < 2 || mb_strlen( $pseudo ) > 40 ) {
				return new WP_Error( 'invalid_identity', 'Le pseudo doit faire entre 2 et 40 caractères.', [ 'status' => 400 ] );
			}
			if ( self::pseudo_taken( $event_id, $pseudo, $id ) ) {
				return self::pseudo_taken_error();
			}
			$changes['pseudo'] = $pseudo;
		}
		if ( isset( $data['email'] ) && '' !== trim( (string) $data['email'] ) ) {
			$email = strtolower( trim( sanitize_email( (string) $data['email'] ) ) );
			if ( ! is_email( $email ) ) {
				return new WP_Error( 'invalid_identity', 'Ce mail ne semble pas valide.', [ 'status' => 400 ] );
			}
			$other = self::by_email( $event_id, $email );
			if ( $other && (int) $other->id !== $id ) {
				return new WP_Error( 'email_taken', sprintf( 'Ce mail est déjà utilisé par « %s ».', $other->pseudo ), [ 'status' => 409 ] );
			}
			$changes['email'] = $email;
		}
		if ( isset( $data['is_gm'] ) ) {
			$is_gm = rest_sanitize_boolean( $data['is_gm'] );
			if ( ! $is_gm && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Events::table( 'games' ) . " WHERE gm_id = %d AND status = 'active' LIMIT 1", $id ) ) ) {
				return new WP_Error( 'has_games', sprintf( '%s mène encore des tables : annule-les ou change leur MJ d’abord.', $person->pseudo ), [ 'status' => 409 ] );
			}
			$changes['is_gm'] = $is_gm ? 1 : 0;
		}
		if ( $changes ) {
			$wpdb->update( Events::table( 'people' ), $changes, [ 'id' => $id ] );
			Log::add( $event_id, Log::orga(), 'person_updated', $id, array_diff_key( $changes, [ 'email' => 1 ] ) );
		}
		return self::get( $event_id, $id );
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
