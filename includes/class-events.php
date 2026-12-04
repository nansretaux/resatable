<?php
/**
 * Événements : lecture, validation, enregistrement.
 *
 * @package Resatable
 */

namespace Resatable;

use WP_Error;

defined( 'ABSPATH' ) || exit;

class Events {

	const REMINDERS = [ '7d', '24h', '2h' ];
	const GAPS      = [ 0, 15, 30 ];
	const CAPS      = [ 0, 25, 33, 50, 66, 75 ];
	const RELEASES  = [ 'manual', 'event_start', 'day_start' ];
	const STATUSES  = [ 'draft', 'gm_open', 'open', 'closed' ];

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'rt_' . $name;
	}

	public static function default_settings(): array {
		return [
			'max_duration'      => 720,
			'players_min'       => 1,
			'players_max'       => 20,
			'default_duration'  => 240,
			'default_min'       => 3,
			'default_max'       => 5,
			'spread_spaces'     => true,
			'gap_minutes'       => 15,
			'reminders_gm'      => [ '24h' ],
			'reminders_players' => [ '24h' ],
			'cap_percent'       => 0,
			'cap_release'       => 'event_start',
			'contact_email'     => '',
			'retention_days'    => 30,
			'location_url'      => '',
			'info_url'          => '',
			'ticket_url'        => '',
			'ticket_players'    => false,
			'ticket_gms'        => false,
			'color_bg'          => '#110713',
			'color_text'        => '#ffffff',
		];
	}

	/**
	 * Valeurs d'un nouvel événement, utilisées par le formulaire d'admin.
	 */
	public static function default_event(): array {
		return [
			'id'              => null,
			'name'            => '',
			'slug'            => '',
			'location'        => '',
			'days'            => [
				[
					'date'  => wp_date( 'Y-m-d' ),
					'start' => '10:00',
					'end'   => '23:00',
				],
			],
			'color_primary'   => '#7237fa',
			'color_secondary' => '#ffb41f',
			'settings'        => self::default_settings(),
			'page_id'         => 0,
			'status'          => 'draft',
			'cap_released'    => false,
			'spaces'          => [
				[
					'id'         => 0,
					'name'       => 'Espace 1',
					'location'   => '',
					'spot_count' => 5,
					'hours'      => null,
				],
			],
			'links'           => null,
		];
	}

	public static function all(): array {
		global $wpdb;
		$rows   = $wpdb->get_results( 'SELECT * FROM ' . self::table( 'events' ) . ' ORDER BY id DESC' );
		$counts = $wpdb->get_results( 'SELECT event_id, COUNT(*) AS n FROM ' . self::table( 'spaces' ) . ' GROUP BY event_id', OBJECT_K );

		return array_map(
			function ( $row ) use ( $counts ) {
				$event                = self::hydrate( $row );
				$event['space_count'] = isset( $counts[ $row->id ] ) ? (int) $counts[ $row->id ]->n : 0;
				return $event;
			},
			$rows ? $rows : []
		);
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'events' ) . ' WHERE id = %d', $id ) );
		if ( ! $row ) {
			return null;
		}
		$event           = self::hydrate( $row );
		$event['spaces'] = Spaces::for_event( $id );
		return $event;
	}

	public static function get_by_slug( string $slug ): ?array {
		global $wpdb;
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table( 'events' ) . ' WHERE slug = %s', $slug ) );
		return $id ? self::get( $id ) : null;
	}

	private static function hydrate( object $row ): array {
		$page     = self::page_for( $row );
		$page_url = $page ? get_permalink( $page ) : '';

		return [
			'id'                 => (int) $row->id,
			'name'               => $row->name,
			'slug'               => $row->slug,
			'location'           => $row->location,
			'days'               => json_decode( $row->days, true ) ?: [],
			'color_primary'      => $row->color_primary,
			'color_secondary'    => $row->color_secondary,
			'settings'           => self::fit_defaults( array_merge( self::default_settings(), json_decode( $row->settings, true ) ?: [] ) ),
			'page_id'            => $page ? (int) $page->ID : 0,
			'page'               => $page ? [
				'id'       => (int) $page->ID,
				'title'    => get_the_title( $page ),
				'status'   => $page->post_status,
				'password' => '' !== $page->post_password,
				'edit_url' => (string) get_edit_post_link( $page->ID, 'raw' ),
			] : null,
			'status'             => $row->status,
			'cap_released'       => (bool) $row->cap_released,
			'purged_at'          => $row->purged_at ?? null,
			'shortcode'          => '[resatable event="' . $row->slug . '"]',
			'shortcode_list'     => '[resatable event="' . $row->slug . '" affichage="liste"]',
			'links'              => $page_url ? [
				'players' => $page_url,
				'gm'      => add_query_arg( 'mj', $row->gm_token, $page_url ),
				'desk'    => add_query_arg( 'gestion', $row->desk_token, $page_url ),
			] : null,
		];
	}

	/**
	 * Crée ($id null) ou met à jour un événement et ses espaces.
	 *
	 * @return array|WP_Error L'événement enregistré.
	 */
	public static function save( array $data, ?int $id = null ) {
		global $wpdb;

		if ( $id && ! self::exists( $id ) ) {
			return new WP_Error( 'not_found', 'Événement introuvable.', [ 'status' => 404 ] );
		}

		$clean = self::sanitize( $data, $id );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		[ $event, $spaces ] = $clean;

		if ( $id ) {
			$check = Spaces::check_changes( $id, $spaces );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
		} else {
			// Un nouvel événement ne peut pas reprendre les espaces d'un autre.
			$spaces = array_map( fn( $s ) => array_merge( $s, [ 'id' => 0 ] ), $spaces );
		}

		$now = current_time( 'mysql' );
		$row = [
			'name'            => $event['name'],
			'slug'            => $event['slug'],
			'location'        => $event['location'],
			'days'            => wp_json_encode( $event['days'] ),
			'color_primary'   => $event['color_primary'],
			'color_secondary' => $event['color_secondary'],
			'settings'        => wp_json_encode( $event['settings'] ),
			'status'          => $event['status'],
			'updated_at'      => $now,
		];

		if ( $id ) {
			$ok = $wpdb->update( self::table( 'events' ), $row, [ 'id' => $id ] );
		} else {
			$row['gm_token']     = self::new_token();
			$row['desk_token']   = self::new_token();
			$row['cap_released'] = 0;
			$row['created_at']   = $now;
			$ok                  = $wpdb->insert( self::table( 'events' ), $row );
			$id                  = (int) $wpdb->insert_id;
		}

		if ( false === $ok || ! $id ) {
			return new WP_Error( 'db_error', 'Impossible d’enregistrer l’événement.', [ 'status' => 500 ] );
		}

		Spaces::sync( $id, $spaces );
		return self::get( $id );
	}

	/**
	 * Supprime l'événement et tout ce qui en dépend (espaces, tables, inscriptions, favoris, participant·es).
	 */
	public static function delete( int $id ): bool {
		global $wpdb;
		if ( ! self::exists( $id ) ) {
			return false;
		}
		self::remove_people( $id );
		foreach ( [ 'spaces', 'log' ] as $t ) {
			$wpdb->delete( self::table( $t ), [ 'event_id' => $id ] );
		}
		return (bool) $wpdb->delete( self::table( 'events' ), [ 'id' => $id ] );
	}

	/**
	 * Supprime toutes les joueureuses et MJs (mails, pseudos), leurs tables, inscriptions, favoris et connexions.
	 * Garde l'événement, ses jours, ses espaces, ses réglages et son journal : il peut resservir.
	 *
	 * @return array|null Nombre de personnes, tables et inscriptions supprimées.
	 */
	public static function clear_people( int $id ): ?array {
		global $wpdb;
		if ( ! self::exists( $id ) ) {
			return null;
		}
		$games  = self::table( 'games' );
		$counts = [
			'people'   => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table( 'people' ) . ' WHERE event_id = %d', $id ) ),
			'games'    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$games} WHERE event_id = %d", $id ) ),
			'bookings' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table( 'bookings' ) . " b INNER JOIN {$games} g ON g.id = b.game_id WHERE g.event_id = %d", $id ) ),
		];
		self::remove_people( $id );
		return $counts;
	}

	/** Personnes, tables et tout ce qui en dépend. */
	private static function remove_people( int $id ): void {
		global $wpdb;
		$games = self::table( 'games' );
		foreach ( [ 'bookings', 'favorites', 'sent' ] as $t ) {
			$wpdb->query(
				$wpdb->prepare(
					'DELETE x FROM ' . self::table( $t ) . " x INNER JOIN {$games} g ON g.id = x.game_id WHERE g.event_id = %d",
					$id
				)
			);
		}
		foreach ( [ 'games', 'people', 'logins' ] as $t ) {
			$wpdb->delete( self::table( $t ), [ 'event_id' => $id ] );
		}
	}

	/**
	 * Copie d'un événement : jours, espaces, préréglages et options, sans tables ni personnes. La copie est en brouillon.
	 *
	 * @return array|WP_Error|null
	 */
	public static function duplicate( int $id ) {
		$event = self::get( $id );
		if ( ! $event ) {
			return null;
		}
		$copy           = $event;
		$copy['name']   = mb_substr( $event['name'] . ' (copie)', 0, 190 );
		$copy['slug']   = '';
		$copy['status'] = 'draft';
		$copy['spaces'] = array_map( fn( $s ) => array_merge( $s, [ 'id' => 0 ] ), $event['spaces'] );
		$saved          = self::save( $copy );
		if ( ! is_wp_error( $saved ) ) {
			Log::add( (int) $saved['id'], Log::orga(), 'event_duplicated', $id, [ 'from' => $event['name'] ] );
		}
		return $saved;
	}

	/**
	 * Crée la page de réservation (en brouillon) avec le shortcode de l'événement.
	 *
	 * @return array|WP_Error|null
	 */
	public static function create_page( int $id ) {
		$event = self::get( $id );
		if ( ! $event ) {
			return null;
		}
		if ( $event['page'] ) {
			return new WP_Error( 'page_exists', 'La page de réservation existe déjà.', [ 'status' => 409 ] );
		}
		$page_id = wp_insert_post(
			[
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => 'Réservation – ' . $event['name'],
				'post_content' => '<!-- wp:shortcode -->' . $event['shortcode'] . '<!-- /wp:shortcode -->',
			],
			true
		);
		if ( is_wp_error( $page_id ) ) {
			return new WP_Error( 'page_failed', 'Impossible de créer la page.', [ 'status' => 500 ] );
		}
		global $wpdb;
		$wpdb->update( self::table( 'events' ), [ 'page_id' => $page_id ], [ 'id' => $id ] );
		return self::get( $id );
	}

	/**
	 * Page du site qui affiche la réservation de l'événement (shortcode complet, pas la liste seule).
	 * Retrouvée automatiquement, puis mémorisée.
	 */
	private static function page_for( object $row ): ?\WP_Post {
		$page = $row->page_id ? get_post( (int) $row->page_id ) : null;
		if ( $page && 'trash' !== $page->post_status && 'full' === self::shortcode_mode( $page->post_content, $row->slug ) ) {
			return $page;
		}
		global $wpdb;
		$found = 0;
		$rows  = $wpdb->get_results(
			"SELECT ID, post_content FROM {$wpdb->posts}
			WHERE post_type = 'page' AND post_status IN ( 'publish', 'private', 'draft', 'pending', 'future' )
				AND post_content LIKE '%[resatable%'
			ORDER BY post_status = 'publish' DESC, ID"
		);
		foreach ( $rows ? $rows : [] as $candidate ) {
			if ( 'full' === self::shortcode_mode( $candidate->post_content, $row->slug ) ) {
				$found = (int) $candidate->ID;
				break;
			}
		}
		if ( $found !== (int) $row->page_id ) {
			$wpdb->update( self::table( 'events' ), [ 'page_id' => $found ], [ 'id' => $row->id ] );
		}
		return $found ? get_post( $found ) : null;
	}

	/**
	 * Le contenu contient-il le shortcode de cet événement ? 'full' (réservation), 'list' (liste seule) ou null.
	 */
	public static function shortcode_mode( string $content, string $slug ): ?string {
		if ( false === strpos( $content, '[resatable' ) ) {
			return null;
		}
		$mode = null;
		preg_match_all( '/' . get_shortcode_regex( [ 'resatable' ] ) . '/', $content, $matches, PREG_SET_ORDER );
		foreach ( $matches as $m ) {
			$atts = shortcode_parse_atts( $m[3] );
			if ( ! is_array( $atts ) || sanitize_title( (string) ( $atts['event'] ?? '' ) ) !== $slug ) {
				continue;
			}
			if ( 'liste' !== ( $atts['affichage'] ?? '' ) ) {
				return 'full';
			}
			$mode = 'list';
		}
		return $mode;
	}

	/** @param string $column gm_token (lien MJ) ou desk_token (lien de gestion). */
	public static function regenerate_token( int $id, string $column = 'gm_token' ): ?array {
		global $wpdb;
		if ( ! self::exists( $id ) ) {
			return null;
		}
		$wpdb->update( self::table( 'events' ), [ 'desk_token' === $column ? 'desk_token' : 'gm_token' => self::new_token() ], [ 'id' => $id ] );
		return self::get( $id );
	}

	public static function set_cap_released( int $id, bool $released ): ?array {
		global $wpdb;
		if ( ! self::exists( $id ) ) {
			return null;
		}
		$wpdb->update( self::table( 'events' ), [ 'cap_released' => $released ? 1 : 0 ], [ 'id' => $id ] );
		return self::get( $id );
	}

	public static function check_gm_token( int $id, string $token ): bool {
		return self::check_token( 'gm_token', $id, $token );
	}

	public static function check_desk_token( int $id, string $token ): bool {
		return self::check_token( 'desk_token', $id, $token );
	}

	private static function check_token( string $column, int $id, string $token ): bool {
		global $wpdb;
		if ( '' === $token ) {
			return false;
		}
		$real = (string) $wpdb->get_var( $wpdb->prepare( "SELECT {$column} FROM " . self::table( 'events' ) . ' WHERE id = %d', $id ) );
		return '' !== $real && hash_equals( $real, $token );
	}

	public static function exists( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table( 'events' ) . ' WHERE id = %d', $id ) );
	}

	public static function is_date( string $date ): bool {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	public static function is_time( string $time ): bool {
		return (bool) preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time );
	}

	private static function new_token(): string {
		return wp_generate_password( 32, false );
	}

	/**
	 * @return array{0: array, 1: array}|WP_Error [événement, espaces] nettoyés.
	 */
	private static function sanitize( array $data, ?int $id ) {
		$errors = [];

		$name = trim( sanitize_text_field( (string) ( $data['name'] ?? '' ) ) );
		if ( '' === $name ) {
			$errors[] = 'Le nom de l’événement est obligatoire.';
		}

		$days     = self::sanitize_days( $data['days'] ?? [], $errors );
		$settings = self::sanitize_settings( (array) ( $data['settings'] ?? [] ), $errors );
		$spaces   = Spaces::sanitize( (array) ( $data['spaces'] ?? [] ), $days, $errors );

		$status = (string) ( $data['status'] ?? 'draft' );

		if ( $errors ) {
			return new WP_Error(
				'invalid_event',
				implode( ' ', $errors ),
				[
					'status'   => 400,
					'messages' => $errors,
				]
			);
		}

		$slug = sanitize_title( (string) ( $data['slug'] ?? '' ) );

		$event = [
			'name'            => mb_substr( $name, 0, 190 ),
			'slug'            => self::unique_slug( $slug ? $slug : sanitize_title( $name ), $id ),
			'location'        => mb_substr( sanitize_text_field( (string) ( $data['location'] ?? '' ) ), 0, 255 ),
			'days'            => $days,
			'color_primary'   => self::hex( (string) ( $data['color_primary'] ?? '' ) ) ?: '#7237fa',
			'color_secondary' => self::hex( (string) ( $data['color_secondary'] ?? '' ) ) ?: '#ffb41f',
			'settings'        => $settings,
			'status'          => in_array( $status, self::STATUSES, true ) ? $status : 'draft',
		];

		return [ $event, $spaces ];
	}

	private static function sanitize_days( $days, array &$errors ): array {
		$out = [];
		foreach ( (array) $days as $day ) {
			$date   = (string) ( $day['date'] ?? '' );
			$start  = (string) ( $day['start'] ?? '' );
			$end    = (string) ( $day['end'] ?? '' );
			$ranges = null;
			// Plusieurs plages (ex. 10h–13h puis 15h–20h) : début et fin du jour viennent de la première et de la dernière.
			if ( ! empty( $day['ranges'] ) && is_array( $day['ranges'] ) && count( $day['ranges'] ) > 1 ) {
				$ranges = self::sanitize_day_ranges( $day['ranges'], $date, $errors );
				if ( null === $ranges ) {
					continue;
				}
				$start = $ranges[0]['start'];
				$end   = end( $ranges )['end'];
			}

			if ( ! self::is_date( $date ) ) {
				$errors[] = 'Chaque jour doit avoir une date valide.';
				continue;
			}
			if ( isset( $out[ $date ] ) ) {
				$errors[] = sprintf( 'Le %s est présent deux fois.', $date );
				continue;
			}
			if ( ! self::is_time( $start ) || ! self::is_time( $end ) || $start === $end ) {
				$errors[] = sprintf( 'Horaires invalides pour le %s.', $date );
				continue;
			}
			// Une fin plus tôt que le début signifie que la journée finit le lendemain (ex. 14:00 → 02:00).
			$out[ $date ] = $ranges ? compact( 'date', 'start', 'end', 'ranges' ) : compact( 'date', 'start', 'end' );
		}

		if ( ! $out && ! $errors ) {
			$errors[] = 'Ajoute au moins un jour à l’événement.';
		}

		ksort( $out );
		$out     = array_values( $out );
		$windows = Schedule::windows( $out );
		for ( $i = 1; $i < count( $windows ); $i++ ) {
			if ( $windows[ $i ]['start'] < $windows[ $i - 1 ]['end'] ) {
				$errors[] = sprintf( 'Le %s se termine après le début du %s : avance la fin ou retarde le début.', $out[ $i - 1 ]['date'], $out[ $i ]['date'] );
			}
		}
		return $out;
	}

	/**
	 * Valeurs de départ d'une nouvelle table, toujours dans les limites (les événements existants n'en ont pas).
	 */
	public static function fit_defaults( array $s ): array {
		$s['default_duration'] = max( 30, min( (int) $s['max_duration'], (int) round( (int) $s['default_duration'] / 15 ) * 15 ) );
		$s['default_min']      = max( (int) $s['players_min'], min( (int) $s['players_max'], (int) $s['default_min'] ) );
		$s['default_max']      = max( $s['default_min'], min( (int) $s['players_max'], (int) $s['default_max'] ) );
		return $s;
	}

	/**
	 * Plages d'un jour, dans l'ordre, sans chevauchement. Une heure plus tôt que la première plage tombe le lendemain.
	 *
	 * @return array|null null si invalide (l'erreur est ajoutée).
	 */
	private static function sanitize_day_ranges( array $list, string $date, array &$errors ): ?array {
		$out = [];
		foreach ( $list as $r ) {
			$start = (string) ( $r['start'] ?? '' );
			$end   = (string) ( $r['end'] ?? '' );
			if ( ! self::is_time( $start ) || ! self::is_time( $end ) || $start === $end ) {
				$errors[] = sprintf( 'Horaires invalides pour le %s.', $date );
				return null;
			}
			$out[] = compact( 'start', 'end' );
		}
		// Le jour commence à la plage qui donne la journée la plus courte : « 10h–13h, 15h–1h » commence à 10h,
		// « 15h–20h, 0h30–2h » commence à 15h (la seconde plage est la nuit suivante), quel que soit l'ordre de saisie.
		$best = null;
		foreach ( $out as $candidate ) {
			$try  = Spaces::range_windows( $out, $date, $candidate['start'] );
			$span = strtotime( max( array_column( $try, 'end' ) ) ) - strtotime( min( array_column( $try, 'start' ) ) );
			if ( null === $best || $span < $best[0] ) {
				$best = [ $span, $candidate['start'] ];
			}
		}
		$windows = Spaces::range_windows( $out, $date, $best[1] );
		array_multisort( array_column( $windows, 'start' ), $windows, $out );
		$windows = Spaces::range_windows( $out, $date, $out[0]['start'] );
		for ( $i = 1; $i < count( $windows ); $i++ ) {
			if ( $windows[ $i ]['start'] < $windows[ $i - 1 ]['end'] ) {
				$errors[] = sprintf( 'Les plages horaires du %s se chevauchent.', $date );
				return null;
			}
		}
		if ( $windows && strtotime( end( $windows )['end'] ) - strtotime( $windows[0]['start'] ) >= DAY_IN_SECONDS ) {
			$errors[] = sprintf( 'Les plages du %s couvrent plus de 24 heures.', $date );
			return null;
		}
		return $out;
	}

	private static function sanitize_settings( array $s, array &$errors ): array {
		$d = self::default_settings();

		$players_min = max( 1, min( 50, (int) ( $s['players_min'] ?? $d['players_min'] ) ) );
		$players_max = max( 1, min( 50, (int) ( $s['players_max'] ?? $d['players_max'] ) ) );
		if ( $players_max < $players_min ) {
			$errors[] = 'Le nombre maximum de joueureuses doit être supérieur ou égal au minimum.';
		}

		$max_duration = max( 30, min( 1440, (int) ( $s['max_duration'] ?? $d['max_duration'] ) ) );
		$gap          = (int) ( $s['gap_minutes'] ?? $d['gap_minutes'] );
		$cap     = (int) ( $s['cap_percent'] ?? 0 );
		$release = (string) ( $s['cap_release'] ?? $d['cap_release'] );
		$pick    = fn( $v ) => array_values( array_intersect( self::REMINDERS, (array) $v ) );

		return self::fit_defaults( [
			'max_duration'      => $max_duration,
			'players_min'       => $players_min,
			'players_max'       => $players_max,
			'default_duration'  => (int) ( $s['default_duration'] ?? $d['default_duration'] ),
			'default_min'       => (int) ( $s['default_min'] ?? $d['default_min'] ),
			'default_max'       => (int) ( $s['default_max'] ?? $d['default_max'] ),
			'spread_spaces'     => rest_sanitize_boolean( $s['spread_spaces'] ?? $d['spread_spaces'] ),
			'gap_minutes'       => in_array( $gap, self::GAPS, true ) ? $gap : $d['gap_minutes'],
			'reminders_gm'      => $pick( $s['reminders_gm'] ?? $d['reminders_gm'] ),
			'reminders_players' => $pick( $s['reminders_players'] ?? $d['reminders_players'] ),
			'cap_percent'       => in_array( $cap, self::CAPS, true ) ? $cap : 0,
			'cap_release'       => in_array( $release, self::RELEASES, true ) ? $release : $d['cap_release'],
			'contact_email'     => is_email( (string) ( $s['contact_email'] ?? '' ) ) ? sanitize_email( $s['contact_email'] ) : '',
			'retention_days'    => max( 1, min( 365, (int) ( $s['retention_days'] ?? $d['retention_days'] ) ) ),
			'location_url'      => self::sanitize_url( (string) ( $s['location_url'] ?? '' ), 'Lien du lieu', $errors ),
			'info_url'          => self::sanitize_url( (string) ( $s['info_url'] ?? '' ), 'Lien « Plus d’infos »', $errors ),
			'ticket_url'        => self::sanitize_url( (string) ( $s['ticket_url'] ?? '' ), 'Lien de la billetterie', $errors ),
			'ticket_players'    => rest_sanitize_boolean( $s['ticket_players'] ?? false ),
			'ticket_gms'        => rest_sanitize_boolean( $s['ticket_gms'] ?? false ),
			'color_bg'          => self::hex( (string) ( $s['color_bg'] ?? '' ) ) ?: $d['color_bg'],
			'color_text'        => self::hex( (string) ( $s['color_text'] ?? '' ) ) ?: $d['color_text'],
		] );
	}

	/** Couleur au format #rrggbb (« #FA3 » → « #ffaa33 »), ou chaîne vide si invalide. */
	private static function hex( string $color ): string {
		$color = sanitize_hex_color( trim( $color ) );
		if ( ! $color ) {
			return '';
		}
		if ( 4 === strlen( $color ) ) {
			$color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3];
		}
		return strtolower( $color );
	}

	private static function sanitize_url( string $url, string $label, array &$errors ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . $url;
		}
		$clean = esc_url_raw( $url, [ 'http', 'https' ] );
		if ( '' === $clean || ! wp_http_validate_url( $clean ) ) {
			$errors[] = sprintf( '%s : cette adresse ne semble pas valide (exemple : https://exemple.fr/page).', $label );
			return '';
		}
		return mb_substr( $clean, 0, 500 );
	}

	private static function unique_slug( string $slug, ?int $id ): string {
		global $wpdb;
		$base = $slug ? $slug : 'evenement';
		$slug = $base;
		$i    = 2;
		while ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table( 'events' ) . ' WHERE slug = %s AND id <> %d', $slug, (int) $id ) ) ) {
			$slug = $base . '-' . $i++;
		}
		return $slug;
	}
}
