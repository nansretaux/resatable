<?php
/**
 * Identification par mail, sans mot de passe.
 *
 * - Mail connu : connexion directe (choix assumé : une appli de réservation de tables, pas de données sensibles).
 * - Mail inconnu : on demande un pseudo, puis un mail de vérification part ; le compte est créé au clic sur le lien.
 * - Un mail = une personne par événement.
 *
 * @package Resatable
 */

namespace Resatable;

use WP_Error;

defined( 'ABSPATH' ) || exit;

class Logins {

	const LINK_MINUTES  = 24 * 60;
	const SENDS_QUARTER = 5; // Mails envoyés par adresse en 15 min.
	const SENDS_PER_DAY = 20;

	/**
	 * @param bool $check Vérifie seulement si le lien du mail a été cliqué (sur un autre appareil), sans rien envoyer.
	 * @return array|WP_Error { step: 'in', person } | { step: 'pseudo' } | { step: 'sent', email } | { step: 'waiting' }
	 */
	public static function request( array $event, string $email, string $pseudo, bool $as_gm, bool $check = false ) {
		global $wpdb;
		$event_id = (int) $event['id'];
		$email    = strtolower( trim( $email ) );
		if ( ! is_email( $email ) || sanitize_email( $email ) !== $email || strlen( $email ) > 190 || str_ends_with( $email, '.invalid' ) ) {
			return new WP_Error( 'invalid_email', 'Ce mail ne semble pas valide.', [ 'status' => 400 ] );
		}

		$person = People::by_email( $event_id, $email );
		if ( $person ) {
			return [
				'step'   => 'in',
				'person' => People::connect( $person, $as_gm ),
			];
		}
		if ( $check ) {
			return [ 'step' => 'waiting' ];
		}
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

		$now   = Schedule::now();
		$table = Events::table( 'logins' );
		$count = fn( int $minutes ) => (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE event_id = %d AND email = %s AND created_at > %s", $event_id, $email, Schedule::add_minutes( $now, -$minutes ) )
		);
		if ( $count( 15 ) >= self::SENDS_QUARTER || $count( 24 * 60 ) >= self::SENDS_PER_DAY ) {
			return new WP_Error( 'too_many', 'Plusieurs mails viennent déjà d’être envoyés à cette adresse. Regarde tes indésirables, ou réessaie plus tard.', [ 'status' => 429 ] );
		}

		$token = self::secret();
		$id    = self::insert( $event_id, $email, $pseudo, $as_gm, $token );
		if ( ! $id || ! Mailer::send_verification( $event, $email, $pseudo, $token ) ) {
			$wpdb->delete( $table, [ 'id' => $id ] );
			return new WP_Error( 'mail_failed', 'Le mail n’a pas pu partir. Réessaie dans un instant ou préviens les orgas.', [ 'status' => 500 ] );
		}
		return [
			'step'  => 'sent',
			'email' => $email,
		];
	}

	/** Jeton de lien direct pour une personne ajoutée par les orgas. */
	public static function link_token( int $event_id, object $person ): string {
		$token = self::secret();
		self::insert( $event_id, $person->email, $person->pseudo, false, $token );
		return $token;
	}

	/**
	 * Lien du mail : retrouve la personne, ou crée son compte.
	 *
	 * @param string $pseudo Nouveau pseudo, si le premier a été pris entre-temps.
	 * @return object|WP_Error La personne connectée.
	 */
	public static function verify_token( array $event, string $token, string $pseudo = '' ) {
		global $wpdb;
		$event_id = (int) $event['id'];
		$expired  = new WP_Error( 'link_expired', 'Ce lien a déjà servi ou n’est plus valable. Identifie-toi avec ton mail.', [ 'status' => 403 ] );
		$row      = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . Events::table( 'logins' ) . ' WHERE event_id = %d AND token_hash = %s AND used_at IS NULL AND expires_at > %s',
				$event_id,
				self::hash( $token ),
				Schedule::now()
			)
		);
		if ( ! $row ) {
			return $expired;
		}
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
				return $expired;
			}
			$person = $person
				? People::connect( $person, (bool) $row->as_gm )
				: People::insert( $event_id, $name, $row->email, (bool) $row->as_gm );
		} finally {
			People::unlock( $event_id );
		}
		return $person ? $person : new WP_Error( 'db_error', 'Impossible de t’identifier, réessaie.', [ 'status' => 500 ] );
	}

	/** Efface les demandes périmées (cron). */
	public static function clean(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Events::table( 'logins' ) . ' WHERE created_at < %s', Schedule::add_minutes( Schedule::now(), -2 * 24 * 60 ) ) );
	}

	private static function insert( int $event_id, string $email, string $pseudo, bool $as_gm, string $token ): int {
		global $wpdb;
		$now = Schedule::now();
		$wpdb->insert(
			Events::table( 'logins' ),
			[
				'event_id'   => $event_id,
				'email'      => $email,
				'pseudo'     => $pseudo,
				'as_gm'      => $as_gm ? 1 : 0,
				'token_hash' => self::hash( $token ), // Empreinte seulement : lire la base ne donne pas le lien.
				'created_at' => $now,
				'expires_at' => Schedule::add_minutes( $now, self::LINK_MINUTES ),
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
}
