<?php
/**
 * Connexion par mail : un lien à usage unique et un code à 4 chiffres, sans mot de passe.
 *
 * - Un mail = une personne par événement. Le compte n'est créé qu'une fois le mail vérifié.
 * - Le code ne marche que dans la fenêtre qui l'a demandé (clé « request »). Il est court : ses essais
 *   sont limités par demande ET par mail sur 24 h. Le lien, lui, reste toujours utilisable.
 * - Seules des empreintes sont enregistrées : lire la base ne permet pas de se connecter.
 *
 * @package Resatable
 */

namespace Resatable;

use WP_Error;

defined( 'ABSPATH' ) || exit;

class Logins {

	const LINK_MINUTES  = 24 * 60;
	const CODE_MINUTES  = 15;
	const CODE_TRIES    = 5;  // Essais par demande.
	const TRIES_PER_DAY = 15; // Essais par mail sur 24 h, toutes demandes confondues.
	const SENDS_QUARTER = 5;  // Mails envoyés par adresse en 15 min.
	const SENDS_PER_DAY = 20;

	/**
	 * Demande de connexion. Mail inconnu et pas de pseudo : on demande le pseudo. Sinon le mail part.
	 *
	 * @return array|WP_Error { step: 'pseudo' } ou { step: 'sent', request, email }
	 */
	public static function request( array $event, string $email, string $pseudo, bool $as_gm ) {
		global $wpdb;
		$event_id = (int) $event['id'];
		$email    = strtolower( trim( $email ) );
		if ( ! is_email( $email ) || sanitize_email( $email ) !== $email || strlen( $email ) > 190 || str_ends_with( $email, '.invalid' ) ) {
			return new WP_Error( 'invalid_email', 'Ce mail ne semble pas valide.', [ 'status' => 400 ] );
		}

		$person = People::by_email( $event_id, $email );
		if ( ! $person ) {
			if ( '' === trim( $pseudo ) ) {
				return [ 'step' => 'pseudo' ];
			}
			$pseudo = People::check_pseudo( $pseudo );
			if ( is_wp_error( $pseudo ) ) {
				return $pseudo;
			}
			if ( People::pseudo_taken( $event_id, $pseudo ) ) {
				return People::pseudo_taken_error();
			}
		} else {
			$pseudo = $person->pseudo;
		}

		$now   = Schedule::now();
		$table = Events::table( 'logins' );
		$count = fn( int $minutes ) => (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE event_id = %d AND email = %s AND created_at > %s", $event_id, $email, Schedule::add_minutes( $now, -$minutes ) )
		);
		if ( $count( 15 ) >= self::SENDS_QUARTER || $count( 24 * 60 ) >= self::SENDS_PER_DAY ) {
			return new WP_Error( 'too_many', 'Plusieurs mails viennent déjà d’être envoyés à cette adresse. Regarde tes indésirables, ou réessaie plus tard.', [ 'status' => 429 ] );
		}

		$token   = self::secret();
		$request = self::secret();
		$code    = str_pad( (string) random_int( 0, 9999 ), 4, '0', STR_PAD_LEFT );
		$id      = self::insert( $event_id, $email, $pseudo, $as_gm, $token, $request, $code );
		if ( ! $id || ! Mailer::send_login( $event, $email, $pseudo, $token, $code, ! $person ) ) {
			$wpdb->delete( $table, [ 'id' => $id ] );
			return new WP_Error( 'mail_failed', 'Le mail n’a pas pu partir. Réessaie dans un instant ou préviens les orgas.', [ 'status' => 500 ] );
		}
		return [
			'step'    => 'sent',
			'request' => $request,
			'email'   => $email,
		];
	}

	/** Jeton de lien direct (sans code) pour une personne ajoutée par les orgas. */
	public static function link_token( int $event_id, object $person ): string {
		$token = self::secret();
		self::insert( $event_id, $person->email, $person->pseudo, false, $token, '', '' );
		return $token;
	}

	/**
	 * Lien du mail.
	 *
	 * @param string $pseudo Nouveau pseudo, si le premier a été pris entre-temps.
	 * @return object|WP_Error La personne connectée.
	 */
	public static function verify_token( array $event, string $token, string $pseudo = '' ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . Events::table( 'logins' ) . ' WHERE event_id = %d AND token_hash = %s AND used_at IS NULL AND expires_at > %s',
				$event['id'],
				self::hash( $token ),
				Schedule::now()
			)
		);
		if ( ! $row ) {
			return new WP_Error( 'link_expired', 'Ce lien a déjà servi ou n’est plus valable. Redemande un mail de connexion.', [ 'status' => 403 ] );
		}
		return self::complete( $event, $row, $pseudo );
	}

	/**
	 * Code à 4 chiffres, dans la fenêtre qui l'a demandé.
	 *
	 * @return object|WP_Error
	 */
	public static function verify_code( array $event, string $request, string $code, string $pseudo = '' ) {
		global $wpdb;
		$table = Events::table( 'logins' );
		$now   = Schedule::now();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE event_id = %d AND request_hash = %s AND code_hash <> '' AND used_at IS NULL AND created_at > %s",
				$event['id'],
				self::hash( $request ),
				Schedule::add_minutes( $now, -self::CODE_MINUTES )
			)
		);
		if ( ! $row ) {
			return new WP_Error( 'code_expired', 'Ce code n’est plus valable. Redemande un mail de connexion.', [ 'status' => 403 ] );
		}

		$today = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT SUM(tries) FROM {$table} WHERE event_id = %d AND email = %s AND created_at > %s", $event['id'], $row->email, Schedule::add_minutes( $now, -24 * 60 ) )
		);
		// L'essai est compté avant la comparaison : des requêtes simultanées n'en gagnent pas.
		$counted = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET tries = tries + 1 WHERE id = %d AND tries < %d", $row->id, self::CODE_TRIES ) );
		if ( ! $counted || $today >= self::TRIES_PER_DAY ) {
			return new WP_Error( 'code_locked', 'Trop d’essais avec ce code. Clique plutôt sur le lien reçu par mail.', [ 'status' => 429 ] );
		}
		if ( ! hash_equals( $row->code_hash, self::code_hash( $code, $request ) ) ) {
			return new WP_Error( 'wrong_code', 'Ce n’est pas le bon code. Vérifie le dernier mail reçu.', [ 'status' => 400 ] );
		}
		return self::complete( $event, $row, $pseudo );
	}

	/** Efface les demandes périmées (cron). */
	public static function clean(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Events::table( 'logins' ) . ' WHERE created_at < %s', Schedule::add_minutes( Schedule::now(), -2 * 24 * 60 ) ) );
	}

	/**
	 * Mail vérifié : retrouve la personne, ou crée son compte.
	 */
	private static function complete( array $event, object $row, string $pseudo ) {
		global $wpdb;
		$event_id = (int) $event['id'];
		if ( ! People::lock( $event_id ) ) {
			return new WP_Error( 'busy', 'Beaucoup de monde en même temps, réessaie dans un instant.', [ 'status' => 503 ] );
		}
		try {
			$person = People::by_email( $event_id, $row->email );
			$name   = $row->pseudo;
			if ( ! $person ) {
				if ( '' !== trim( $pseudo ) ) {
					$name = People::check_pseudo( $pseudo );
					if ( is_wp_error( $name ) ) {
						return $name;
					}
				}
				if ( People::pseudo_taken( $event_id, $name ) ) {
					return People::pseudo_taken_error(); // Le lien reste valable : la personne choisit un autre pseudo.
				}
			}

			$used = $wpdb->query(
				$wpdb->prepare( 'UPDATE ' . Events::table( 'logins' ) . ' SET used_at = %s WHERE id = %d AND used_at IS NULL', Schedule::now(), $row->id )
			);
			if ( ! $used ) {
				return new WP_Error( 'link_expired', 'Ce lien a déjà servi. Redemande un mail de connexion.', [ 'status' => 403 ] );
			}
			if ( ! $person ) {
				$person = People::insert( $event_id, $name, $row->email, (bool) $row->as_gm );
			} else {
				$person = People::connect( $person, (bool) $row->as_gm );
			}
		} finally {
			People::unlock( $event_id );
		}
		return $person ? $person : new WP_Error( 'db_error', 'Impossible de t’identifier, réessaie.', [ 'status' => 500 ] );
	}

	private static function insert( int $event_id, string $email, string $pseudo, bool $as_gm, string $token, string $request, string $code ): int {
		global $wpdb;
		$now = Schedule::now();
		$wpdb->insert(
			Events::table( 'logins' ),
			[
				'event_id'     => $event_id,
				'email'        => $email,
				'pseudo'       => $pseudo,
				'as_gm'        => $as_gm ? 1 : 0,
				'token_hash'   => self::hash( $token ),
				'request_hash' => '' === $request ? '' : self::hash( $request ),
				'code_hash'    => '' === $code ? '' : self::code_hash( $code, $request ),
				'created_at'   => $now,
				'expires_at'   => Schedule::add_minutes( $now, self::LINK_MINUTES ),
			]
		);
		return (int) $wpdb->insert_id;
	}

	private static function secret(): string {
		return wp_generate_password( 40, false );
	}

	private static function hash( string $secret ): string {
		return hash( 'sha256', $secret );
	}

	private static function code_hash( string $code, string $request ): string {
		return hash_hmac( 'sha256', trim( $code ) . '|' . $request, wp_salt() );
	}
}
