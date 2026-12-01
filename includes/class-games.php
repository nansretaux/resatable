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
				'id'       => (int) $row->space_id,
				'name'     => (string) $row->space_name,
				'location' => (string) $row->space_location,
			],
			'spot'         => (int) $row->spot,
		];
	}

	/**
	 * Liste complète pour les orgas : tables actives avec MJ et inscrit·es (mails compris).
	 */
	public static function admin_list( array $event ): array {
		global $wpdb;
		$games = self::public_list( $event );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT b.game_id, p.id, p.pseudo, p.email FROM ' . Events::table( 'bookings' ) . ' b
				INNER JOIN ' . Events::table( 'games' ) . ' g ON g.id = b.game_id
				INNER JOIN ' . Events::table( 'people' ) . " p ON p.id = b.person_id
				WHERE g.event_id = %d AND g.status = 'active'
				ORDER BY b.id",
				$event['id']
			)
		);
		$players = [];
		foreach ( $rows ? $rows : [] as $row ) {
			$players[ (int) $row->game_id ][] = [
				'id'     => (int) $row->id,
				'pseudo' => $row->pseudo,
				'email'  => People::public_email( $row->email ),
			];
		}
		foreach ( $games as &$game ) {
			$game['players'] = $players[ $game['id'] ] ?? [];
		}
		unset( $game );
		return $games;
	}

	/**
	 * Pseudos des inscrit·es de chaque table menée par cette personne (visible d'elle seule).
	 *
	 * @return array<int, string[]> game_id => pseudos
	 */
	public static function players_of_gm( int $person_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT b.game_id, p.pseudo FROM ' . Events::table( 'bookings' ) . ' b
				INNER JOIN ' . Events::table( 'games' ) . ' g ON g.id = b.game_id
				INNER JOIN ' . Events::table( 'people' ) . " p ON p.id = b.person_id
				WHERE g.gm_id = %d AND g.status = 'active'
				ORDER BY b.id",
				$person_id
			)
		);
		$out = [];
		foreach ( $rows ? $rows : [] as $row ) {
			$out[ (int) $row->game_id ][] = $row->pseudo;
		}
		return $out;
	}

	/**
	 * Vérifie et nettoie le formulaire de création / modification d'une table.
	 *
	 * @return array|WP_Error
	 */
	public static function sanitize_input( array $event, array $in ) {
		$s       = $event['settings'];
		$catalog = Catalog::get();
		$errors  = [];

		$title = trim( sanitize_text_field( (string) ( $in['title'] ?? '' ) ) );
		if ( mb_strlen( $title ) < 3 ) {
			$errors[] = 'Donne un nom à ta table (3 caractères minimum).';
		}

		$duration = (int) ( $in['duration'] ?? 0 );
		if ( $duration < 30 || $duration > $s['max_duration'] || $duration % Placement::STEP ) {
			$errors[] = sprintf( 'La durée doit être comprise entre 30 min et %s.', self::format_minutes( (int) $s['max_duration'] ) );
		}

		$min = (int) ( $in['players_min'] ?? 0 );
		$max = (int) ( $in['players_max'] ?? 0 );
		if ( $min < $s['players_min'] || $max > $s['players_max'] || $min > $max ) {
			$errors[] = sprintf( 'Le nombre de joueureuses doit être compris entre %d et %d, minimum inférieur ou égal au maximum.', $s['players_min'], $s['players_max'] );
		}

		$starts_at = (string) ( $in['starts_at'] ?? '' );
		if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})$/', $starts_at, $m ) || ! Events::is_date( $m[1] ) || ! Events::is_time( $m[2] ) ) {
			$errors[] = 'Choisis un jour et une heure de début.';
		} else {
			$starts_at .= ':00';
			$window     = Schedule::window_for( $event['days'], $starts_at );
			if ( ! $window || $starts_at < $window['start'] || $starts_at >= $window['end'] ) {
				$errors[] = 'L’heure de début doit être pendant les horaires de l’événement.';
			}
		}

		if ( '' === trim( sanitize_textarea_field( (string) ( $in['description'] ?? '' ) ) ) ) {
			$errors[] = 'Écris une description.';
		}
		$pick = fn( $key, $list ) => array_values( array_intersect( array_map( 'strval', (array) ( $in[ $key ] ?? [] ) ), array_keys( $list ) ) );
		if ( $catalog['themes'] && ! $pick( 'themes', $catalog['themes'] ) ) {
			$errors[] = 'Choisis au moins un thème.';
		}

		if ( $errors ) {
			return new WP_Error(
				'invalid_game',
				implode( ' ', $errors ),
				[
					'status'   => 400,
					'messages' => $errors,
				]
			);
		}

		return [
			'title'        => mb_substr( $title, 0, 120 ),
			'universe'     => mb_substr( trim( sanitize_text_field( (string) ( $in['universe'] ?? '' ) ) ), 0, 120 ),
			'description'  => mb_substr( trim( sanitize_textarea_field( (string) ( $in['description'] ?? '' ) ) ), 0, 3000 ),
			'themes'       => $pick( 'themes', $catalog['themes'] ),
			'triggers'     => $pick( 'triggers', $catalog['triggers'] ),
			'safety_tools' => $pick( 'safety_tools', $catalog['safety'] ),
			'starts_at'    => $starts_at,
			'duration_min' => $duration,
			'players_min'  => $min,
			'players_max'  => $max,
		];
	}

	private static function format_minutes( int $m ): string {
		$h = intdiv( $m, 60 );
		$r = $m % 60;
		return $r ? sprintf( '%dh%02d', $h, $r ) : $h . 'h';
	}

	private static function no_slot( array $event, array $data, int $person_id, int $exclude = 0 ): WP_Error {
		[ $message, $details ] = Placement::explain( $event, $data['starts_at'], $data['duration_min'], $exclude );
		return new WP_Error(
			'no_slot',
			$message,
			[
				'status'       => 409,
				'details'      => $details,
				'alternatives' => Placement::alternatives( $event, $data['starts_at'], $data['duration_min'], $person_id, $exclude ),
			]
		);
	}

	/**
	 * Un seul placement à la fois par événement, pour que deux MJ ne prennent pas le même emplacement.
	 */
	private static function lock( int $event_id ): bool {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', 'resatable_place_' . $event_id ) );
	}

	private static function unlock( int $event_id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'resatable_place_' . $event_id ) );
	}

	public static function can_create( array $event ): bool {
		return in_array( $event['status'], [ 'gm_open', 'open' ], true );
	}

	/**
	 * Message de conflit d'horaire, à la 2e personne pour le ou la MJ, à la 3e pour les orgas.
	 */
	private static function overlap_error( string $clash, bool $orga, object $person ): WP_Error {
		$message = $orga
			? sprintf( '%s est déjà sur « %s » à ce moment-là.', $person->pseudo, $clash )
			: sprintf( 'Tu es déjà sur « %s » à ce moment-là. Choisis un autre horaire.', $clash );
		return new WP_Error( 'overlap', $message, [ 'status' => 409 ] );
	}

	/**
	 * Emplacement choisi à la main par les orgas : [space_id, spot] ou null pour le placement automatique.
	 */
	private static function manual_place( array $opts ): ?array {
		if ( empty( $opts['place']['space_id'] ) || empty( $opts['place']['spot'] ) ) {
			return null;
		}
		return [
			'space_id' => (int) $opts['place']['space_id'],
			'spot'     => (int) $opts['place']['spot'],
		];
	}

	private static function spot_taken( array $event, array $data, array $place, int $exclude = 0 ): WP_Error {
		[ $message, $details ] = Placement::explain( $event, $data['starts_at'], $data['duration_min'], $exclude, [ $place['space_id'], $place['spot'] ] );
		return new WP_Error(
			'spot_taken',
			trim( $message . ' ' . implode( ' ', $details ) ),
			[
				'status'  => 409,
				'details' => $details,
			]
		);
	}

	/**
	 * Conflits d'une table avant de l'enregistrer (horaires, emplacement, MJ), sans rien modifier.
	 *
	 * @param object|null $gm      MJ, s'il ou elle est déjà connu·e.
	 * @param int         $game_id Table modifiée (0 pour une création).
	 * @return array{conflicts: string[], alternatives: array}
	 */
	public static function check( array $event, ?object $gm, array $in, array $opts = [], int $game_id = 0 ): array {
		$start    = (string) ( $in['starts_at'] ?? '' );
		$duration = (int) ( $in['duration'] ?? 0 );
		$out      = [
			'conflicts'    => [],
			'alternatives' => [],
		];
		if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})$/', $start, $m ) || ! Events::is_date( $m[1] ) || ! Events::is_time( $m[2] ) || $duration < 15 || $duration > 1440 ) {
			return $out;
		}
		$start .= ':00';
		$game   = $game_id ? self::find( (int) $event['id'], $game_id ) : null;
		$moved  = ! $game || $start !== $game->starts_at || $duration !== (int) $game->duration_min;
		$manual = self::manual_place( $opts );
		$same   = $game && ( ! $manual || ( $manual['space_id'] === (int) $game->space_id && $manual['spot'] === (int) $game->spot ) );

		if ( $gm && ( $moved || (int) $gm->id !== (int) $game->gm_id ) ) {
			$clash = Placement::person_conflict( (int) $event['id'], (int) $gm->id, $start, $duration, $game_id );
			if ( $clash ) {
				$out['conflicts'][] = self::overlap_error( $clash, ! empty( $opts['orga'] ), $gm )->get_error_message();
			}
		}

		if ( $moved || ! $same ) {
			$prefer = $game ? [ (int) $game->space_id, (int) $game->spot ] : null;
			$auto   = Placement::find( $event, $start, $duration, $game_id, $prefer );
			$free   = $manual ? Placement::is_free( $event, $manual['space_id'], $manual['spot'], $start, $duration, $game_id ) : (bool) $auto;
			if ( ! $free ) {
				[ $message, $details ] = Placement::explain( $event, $start, $duration, $game_id, $manual ? [ $manual['space_id'], $manual['spot'] ] : null );
				array_push( $out['conflicts'], $message, ...$details );
				if ( $manual && $auto && 1 + count( $details ) === count( $out['conflicts'] ) ) {
					$out['alternatives'][] = [
						'starts_at' => substr( $start, 0, 16 ),
						'duration'  => $duration,
						'kind'      => 'other_place',
					];
				}
			}
		}
		if ( $out['conflicts'] ) {
			$out['alternatives'] = array_slice( array_merge( $out['alternatives'], Placement::alternatives( $event, $start, $duration, $gm ? (int) $gm->id : 0, $game_id ) ), 0, 6 );
		}
		return $out;
	}

	/**
	 * @param array $opts orga (bool) : action d'un·e orga ; place : emplacement choisi à la main.
	 * @return int|WP_Error Identifiant de la table créée.
	 */
	public static function create( array $event, object $gm, array $input, array $opts = [] ) {
		global $wpdb;
		$orga = ! empty( $opts['orga'] );

		if ( ! $orga && ! self::can_create( $event ) ) {
			return new WP_Error( 'closed', 'La création de tables est fermée pour cet événement.', [ 'status' => 403 ] );
		}
		if ( ! $orga && ! $gm->is_gm ) {
			return new WP_Error( 'not_gm', 'Seul·es les MJ peuvent créer une table. Utilise le lien MJ donné par les orgas.', [ 'status' => 403 ] );
		}
		$data = self::sanitize_input( $event, $input );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$clash = Placement::person_conflict( (int) $event['id'], (int) $gm->id, $data['starts_at'], $data['duration_min'] );
		if ( $clash ) {
			return self::overlap_error( $clash, $orga, $gm );
		}

		if ( ! self::lock( (int) $event['id'] ) ) {
			return new WP_Error( 'busy', 'Beaucoup de monde en même temps, réessaie dans un instant.', [ 'status' => 503 ] );
		}
		$place = self::manual_place( $opts );
		if ( $place ) {
			if ( ! Placement::is_free( $event, $place['space_id'], $place['spot'], $data['starts_at'], $data['duration_min'] ) ) {
				self::unlock( (int) $event['id'] );
				return self::spot_taken( $event, $data, $place );
			}
		} else {
			$place = Placement::find( $event, $data['starts_at'], $data['duration_min'] );
		}
		if ( ! $place ) {
			self::unlock( (int) $event['id'] );
			return self::no_slot( $event, $data, (int) $gm->id );
		}

		$now = current_time( 'mysql' );
		$wpdb->insert(
			Events::table( 'games' ),
			self::encode( $data ) + [
				'event_id'   => $event['id'],
				'space_id'   => $place['space_id'],
				'spot'       => $place['spot'],
				'gm_id'      => $gm->id,
				'status'     => 'active',
				'created_at' => $now,
				'updated_at' => $now,
			]
		);
		$id = (int) $wpdb->insert_id;
		self::unlock( (int) $event['id'] );

		if ( ! $id ) {
			return new WP_Error( 'db_error', 'Impossible d’enregistrer ta table, réessaie.', [ 'status' => 500 ] );
		}
		if ( $orga && ! $gm->is_gm ) {
			People::make_gm( $gm ); // Une joueureuse à qui les orgas créent une table devient MJ.
		}
		Log::add( (int) $event['id'], $orga ? Log::orga() : $gm->pseudo, 'game_created', $id, [ 'title' => $data['title'] ] );
		/** Pour le mail récapitulatif au ou à la MJ (étape 5). */
		do_action( 'resatable_game_created', $id, $event, $orga );
		return $id;
	}

	/**
	 * Modifie une table. Si l'horaire change, elle garde son emplacement quand c'est possible, sinon elle est replacée.
	 *
	 * @param object|null $person MJ de la table (null pour les orgas).
	 * @param array       $opts   orga (bool), place (emplacement choisi à la main), gm (nouvelle personne MJ).
	 * @return true|WP_Error
	 */
	public static function update( array $event, ?object $person, int $game_id, array $input, array $opts = [] ) {
		global $wpdb;
		$orga = ! empty( $opts['orga'] );

		$game = self::find( (int) $event['id'], $game_id );
		if ( ! $game || ( ! $orga && ( ! $person || (int) $game->gm_id !== (int) $person->id ) ) ) {
			return new WP_Error( 'not_found', 'Cette table n’existe pas ou n’est pas la tienne.', [ 'status' => 404 ] );
		}
		if ( ! $orga && 'closed' === $event['status'] ) {
			return new WP_Error( 'closed', 'Les modifications sont fermées pour cet événement.', [ 'status' => 403 ] );
		}
		$gm = ! empty( $opts['gm'] ) ? $opts['gm'] : ( $person ? $person : People::get( (int) $event['id'], (int) $game->gm_id ) );
		$data = self::sanitize_input( $event, $input );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$booked = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Events::table( 'bookings' ) . ' WHERE game_id = %d', $game_id ) );
		if ( $data['players_max'] < $booked ) {
			return new WP_Error( 'too_many_players', sprintf( '%d joueureuses sont déjà inscrit·es : le maximum ne peut pas être plus bas.', $booked ), [ 'status' => 409 ] );
		}

		$manual    = self::manual_place( $opts );
		$gm_change = (int) $gm->id !== (int) $game->gm_id;
		$moved     = $data['starts_at'] !== $game->starts_at || $data['duration_min'] !== (int) $game->duration_min;
		$place     = [
			'space_id' => (int) $game->space_id,
			'spot'     => (int) $game->spot,
		];

		if ( $moved || $gm_change ) {
			$clash = Placement::person_conflict( (int) $event['id'], (int) $gm->id, $data['starts_at'], $data['duration_min'], $game_id );
			if ( $clash ) {
				return self::overlap_error( $clash, $orga, $gm );
			}
		}

		$locked = false;
		if ( $moved || ( $manual && $manual !== $place ) ) {
			if ( ! self::lock( (int) $event['id'] ) ) {
				return new WP_Error( 'busy', 'Beaucoup de monde en même temps, réessaie dans un instant.', [ 'status' => 503 ] );
			}
			$locked = true;
			if ( $manual ) {
				if ( ! Placement::is_free( $event, $manual['space_id'], $manual['spot'], $data['starts_at'], $data['duration_min'], $game_id ) ) {
					self::unlock( (int) $event['id'] );
					return self::spot_taken( $event, $data, $manual, $game_id );
				}
				$place = $manual;
			} else {
				$place = Placement::find( $event, $data['starts_at'], $data['duration_min'], $game_id, [ (int) $game->space_id, (int) $game->spot ] );
				if ( ! $place ) {
					self::unlock( (int) $event['id'] );
					return self::no_slot( $event, $data, (int) $gm->id, $game_id );
				}
			}
		}

		$wpdb->update(
			Events::table( 'games' ),
			self::encode( $data ) + [
				'space_id'   => $place['space_id'],
				'spot'       => $place['spot'],
				'gm_id'      => $gm->id,
				'updated_at' => current_time( 'mysql' ),
			],
			[ 'id' => $game_id ]
		);
		if ( $locked ) {
			self::unlock( (int) $event['id'] );
		}
		if ( $gm_change && ! $gm->is_gm ) {
			People::make_gm( $gm );
		}

		$relocated = $moved || $place['space_id'] !== (int) $game->space_id || $place['spot'] !== (int) $game->spot;
		Log::add(
			(int) $event['id'],
			$orga ? Log::orga() : $gm->pseudo,
			'game_updated',
			$game_id,
			[
				'title' => $data['title'],
				'from'  => $relocated ? [ $game->starts_at, (int) $game->space_id, (int) $game->spot ] : null,
			]
		);
		if ( $relocated && $booked ) {
			/** Pour prévenir les inscrit·es par mail (étape 5). */
			do_action( 'resatable_game_moved', $game, $game_id, $event, $orga );
		}
		do_action( 'resatable_game_updated', $game_id, $event, $orga );
		return true;
	}

	/**
	 * @param object|null $person MJ de la table (null pour les orgas).
	 * @return true|WP_Error
	 */
	public static function cancel( array $event, ?object $person, int $game_id, array $opts = [] ) {
		global $wpdb;
		$orga = ! empty( $opts['orga'] );
		$game = self::find( (int) $event['id'], $game_id );
		if ( ! $game || ( ! $orga && ( ! $person || (int) $game->gm_id !== (int) $person->id ) ) ) {
			return new WP_Error( 'not_found', 'Cette table n’existe pas ou n’est pas la tienne.', [ 'status' => 404 ] );
		}
		Log::add( (int) $event['id'], $orga ? Log::orga() : $person->pseudo, 'game_cancelled', $game_id, [ 'title' => $game->title ] );
		$wpdb->update(
			Events::table( 'games' ),
			[
				'status'     => 'cancelled',
				'updated_at' => current_time( 'mysql' ),
			],
			[ 'id' => $game_id ]
		);
		/** Pour prévenir les inscrit·es par mail (étape 5). Les inscriptions sont gardées pour ça. */
		do_action( 'resatable_game_cancelled', $game, $event, $orga );
		return true;
	}

	private static function encode( array $data ): array {
		foreach ( [ 'themes', 'triggers', 'safety_tools' ] as $key ) {
			$data[ $key ] = wp_json_encode( $data[ $key ] );
		}
		return $data;
	}

	/**
	 * Tables annulées auxquelles la personne était inscrite (pour l'avertir sur la page, faute de mail).
	 */
	public static function person_cancelled( int $person_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT g.id, g.title, g.starts_at FROM ' . Events::table( 'bookings' ) . ' b
				INNER JOIN ' . Events::table( 'games' ) . " g ON g.id = b.game_id
				WHERE b.person_id = %d AND g.status = 'cancelled'
				ORDER BY g.starts_at",
				$person_id
			)
		);
		return array_map(
			fn( $r ) => [
				'id'        => (int) $r->id,
				'title'     => $r->title,
				'starts_at' => substr( $r->starts_at, 0, 16 ),
			],
			$rows ? $rows : []
		);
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
	 * @param array $opts orga (bool) : les orgas inscrivent même hors ouverture et au-delà du plafond en ligne.
	 * @return true|WP_Error
	 */
	public static function book( array $event, object $person, int $game_id, array $opts = [] ) {
		global $wpdb;
		$orga = ! empty( $opts['orga'] );
		$who  = $orga ? $person->pseudo . ' est' : 'Tu es';

		if ( ! $orga && 'open' !== $event['status'] ) {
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
			return $fail( new WP_Error( 'own_game', $who . ' MJ de cette table.', [ 'status' => 409 ] ) );
		}
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$bookings} WHERE game_id = %d AND person_id = %d", $game_id, $person->id ) ) ) {
			$wpdb->query( 'COMMIT' );
			return true; // Déjà inscrit·e : rien à faire.
		}

		$ends_at = Schedule::add_minutes( $game->starts_at, (int) $game->duration_min );
		if ( ! $orga && $ends_at <= Schedule::now() ) {
			return $fail( new WP_Error( 'ended', 'Cette partie est terminée.', [ 'status' => 409 ] ) );
		}

		$booked   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$bookings} WHERE game_id = %d", $game_id ) );
		$capacity = Schedule::online_capacity( $event, (int) $game->players_max, $game->starts_at );
		if ( $booked >= (int) $game->players_max ) {
			return $fail( new WP_Error( 'full', 'Cette table est complète.', [ 'status' => 409 ] ) );
		}
		if ( ! $orga && $booked >= $capacity ) {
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
				? sprintf( '%s MJ de « %s » sur ce créneau.', $who, $clash->title )
				: sprintf( '%s déjà inscrit·e à « %s » sur ce créneau.', $who, $clash->title );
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
		Log::add( (int) $event['id'], $orga ? Log::orga() : $person->pseudo, 'booking_created', $game_id, [ 'person' => $person->pseudo ] );

		/** Pour les mails (étape 5). */
		do_action( 'resatable_booking_created', $game, $person, $event, $orga );
		return true;
	}

	/**
	 * @return true|WP_Error
	 */
	public static function unbook( array $event, object $person, int $game_id, array $opts = [] ) {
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
			Log::add( (int) $event['id'], ! empty( $opts['orga'] ) ? Log::orga() : $person->pseudo, 'booking_cancelled', $game_id, [ 'person' => $person->pseudo ] );
			/** Pour prévenir le ou la MJ par mail (étape 5). */
			do_action( 'resatable_booking_cancelled', $game, $person, $event, ! empty( $opts['orga'] ) );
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
