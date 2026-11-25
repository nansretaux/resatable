<?php
/**
 * Tables de jeu : liste publique, inscriptions, favoris.
 * (La création et le placement des tables arrivent à l'étape 3.)
 *
 * @package Resatable
 */

namespace Resatable;

use WP_Error;

defined( 'ABSPATH' ) || exit;

class Games {

	/**
	 * Tables actives d'un événement, au format public (aucun mail).
	 */
	public static function public_list( array $event ): array {
		global $wpdb;
		$g = Events::table( 'games' );
		$p = Events::table( 'people' );
		$s = Events::table( 'spaces' );
		$b = Events::table( 'bookings' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT g.*, p.pseudo AS gm_pseudo, s.name AS space_name, s.location AS space_location,
					(SELECT COUNT(*) FROM {$b} b WHERE b.game_id = g.id) AS booked
				FROM {$g} g
				LEFT JOIN {$p} p ON p.id = g.gm_id
				LEFT JOIN {$s} s ON s.id = g.space_id
				WHERE g.event_id = %d AND g.status = 'active'
				ORDER BY g.starts_at, g.title",
				$event['id']
			)
		);

		$now = Schedule::now();
		return array_map( fn( $row ) => self::to_public( $event, $row, $now ), $rows ? $rows : [] );
	}

	private static function to_public( array $event, object $row, string $now ): array {
		$booked   = (int) $row->booked;
		$max      = (int) $row->players_max;
		$capacity = Schedule::online_capacity( $event, $max, $row->starts_at );
		$ends_at  = Schedule::add_minutes( $row->starts_at, (int) $row->duration_min );

		return [
			'id'           => (int) $row->id,
			'title'        => $row->title,
			'universe'     => $row->universe,
			'description'  => (string) $row->description,
			'themes'       => json_decode( (string) $row->themes, true ) ?: [],
			'triggers'     => json_decode( (string) $row->triggers, true ) ?: [],
			'safety_tools' => json_decode( (string) $row->safety_tools, true ) ?: [],
			'starts_at'    => substr( $row->starts_at, 0, 16 ),
			'ends_at'      => substr( $ends_at, 0, 16 ),
			'duration'     => (int) $row->duration_min,
			'players_min'  => (int) $row->players_min,
			'players_max'  => $max,
			'booked'       => $booked,
			'capacity'     => $capacity,
			'fill'         => Schedule::fill_status( $booked, $capacity, $max ),
			'ended'        => $ends_at <= $now,
			'gm'           => [
				'id'     => (int) $row->gm_id,
				'pseudo' => (string) $row->gm_pseudo,
			],
			'space'        => [
				'name'     => (string) $row->space_name,
				'location' => (string) $row->space_location,
			],
			'spot'         => (int) $row->spot,
		];
	}

	public static function person_bookings( int $person_id ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT game_id FROM ' . Events::table( 'bookings' ) . ' WHERE person_id = %d', $person_id ) ) );
	}

	public static function person_favorites( int $person_id ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT game_id FROM ' . Events::table( 'favorites' ) . ' WHERE person_id = %d', $person_id ) ) );
	}

	private static function find( int $event_id, int $game_id, bool $lock = false ): ?object {
		global $wpdb;
		$sql = 'SELECT * FROM ' . Events::table( 'games' ) . " WHERE id = %d AND event_id = %d AND status = 'active'" . ( $lock ? ' FOR UPDATE' : '' );
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $game_id, $event_id ) );
		return $row ? $row : null;
	}

	/**
	 * @return true|WP_Error
	 */
	public static function book( array $event, object $person, int $game_id ) {
		global $wpdb;

		if ( 'open' !== $event['status'] ) {
			return new WP_Error( 'closed', 'Les inscriptions ne sont pas ouvertes.', [ 'status' => 403 ] );
		}

		$bookings = Events::table( 'bookings' );
		$games    = Events::table( 'games' );

		// Verrou sur la table de jeu : deux personnes ne peuvent pas prendre la dernière place en même temps.
		$wpdb->query( 'START TRANSACTION' );
		$fail = function ( WP_Error $e ) use ( $wpdb ) {
			$wpdb->query( 'ROLLBACK' );
			return $e;
		};

		$game = self::find( (int) $event['id'], $game_id, true );
		if ( ! $game ) {
			return $fail( new WP_Error( 'not_found', 'Cette table n’existe plus.', [ 'status' => 404 ] ) );
		}
		if ( (int) $game->gm_id === (int) $person->id ) {
			return $fail( new WP_Error( 'own_game', 'Tu es MJ de cette table.', [ 'status' => 409 ] ) );
		}
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$bookings} WHERE game_id = %d AND person_id = %d", $game_id, $person->id ) ) ) {
			$wpdb->query( 'COMMIT' );
			return true; // Déjà inscrit·e : rien à faire.
		}

		$ends_at = Schedule::add_minutes( $game->starts_at, (int) $game->duration_min );
		if ( $ends_at <= Schedule::now() ) {
			return $fail( new WP_Error( 'ended', 'Cette partie est terminée.', [ 'status' => 409 ] ) );
		}

		$booked   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$bookings} WHERE game_id = %d", $game_id ) );
		$capacity = Schedule::online_capacity( $event, (int) $game->players_max, $game->starts_at );
		if ( $booked >= (int) $game->players_max ) {
			return $fail( new WP_Error( 'full', 'Cette table est complète.', [ 'status' => 409 ] ) );
		}
		if ( $booked >= $capacity ) {
			return $fail( new WP_Error( 'full_online', 'Complète en ligne, places restantes sur place.', [ 'status' => 409 ] ) );
		}

		// Pas deux tables en même temps, y compris une table dont on est MJ.
		$clash = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT g.title, g.gm_id FROM {$games} g
				LEFT JOIN {$bookings} b ON b.game_id = g.id AND b.person_id = %d
				WHERE g.event_id = %d AND g.status = 'active' AND g.id <> %d
					AND ( g.gm_id = %d OR b.id IS NOT NULL )
					AND g.starts_at < %s
					AND DATE_ADD( g.starts_at, INTERVAL g.duration_min MINUTE ) > %s
				LIMIT 1",
				$person->id,
				$event['id'],
				$game_id,
				$person->id,
				$ends_at,
				$game->starts_at
			)
		);
		if ( $clash ) {
			$message = (int) $clash->gm_id === (int) $person->id
				? sprintf( 'Tu es MJ de « %s » sur ce créneau.', $clash->title )
				: sprintf( 'Tu es déjà inscrit·e à « %s » sur ce créneau.', $clash->title );
			return $fail( new WP_Error( 'overlap', $message, [ 'status' => 409 ] ) );
		}

		$wpdb->insert(
			$bookings,
			[
				'game_id'    => $game_id,
				'person_id'  => $person->id,
				'created_at' => current_time( 'mysql' ),
			]
		);
		$wpdb->query( 'COMMIT' );

		/** Pour les mails (étape 5). */
		do_action( 'resatable_booking_created', $game, $person, $event );
		return true;
	}

	/**
	 * @return true|WP_Error
	 */
	public static function unbook( array $event, object $person, int $game_id ) {
		global $wpdb;
		$game = self::find( (int) $event['id'], $game_id );
		if ( ! $game ) {
			return new WP_Error( 'not_found', 'Cette table n’existe plus.', [ 'status' => 404 ] );
		}
		$deleted = $wpdb->delete(
			Events::table( 'bookings' ),
			[
				'game_id'   => $game_id,
				'person_id' => $person->id,
			]
		);
		if ( $deleted ) {
			/** Pour prévenir le ou la MJ par mail (étape 5). */
			do_action( 'resatable_booking_cancelled', $game, $person, $event );
		}
		return true;
	}

	/**
	 * @return true|WP_Error
	 */
	public static function set_favorite( array $event, object $person, int $game_id, bool $on ) {
		global $wpdb;
		if ( ! self::find( (int) $event['id'], $game_id ) ) {
			return new WP_Error( 'not_found', 'Cette table n’existe plus.', [ 'status' => 404 ] );
		}
		$table = Events::table( 'favorites' );
		if ( $on ) {
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (person_id, game_id) VALUES (%d, %d)", $person->id, $game_id ) );
		} else {
			$wpdb->delete(
				$table,
				[
					'person_id' => $person->id,
					'game_id'   => $game_id,
				]
			);
		}
		return true;
	}
}
