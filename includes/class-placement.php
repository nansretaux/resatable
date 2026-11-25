<?php
/**
 * Placement automatique des tables dans les espaces (OPTIONS 1 et 2) et propositions d'alternatives.
 *
 * Règles :
 * - la partie doit tenir entière dans les horaires de l'espace pour sa journée ;
 * - deux parties au même emplacement sont séparées par le délai choisi (0, 15 ou 30 min) ;
 * - emplacements remplis dans l'ordre croissant ; avec « répartir », on choisit d'abord
 *   l'espace le moins occupé sur ce créneau.
 *
 * @package Resatable
 */

namespace Resatable;

defined( 'ABSPATH' ) || exit;

class Placement {

	const STEP = 15; // Pas des horaires proposés, en minutes.

	/**
	 * @param array|null $prefer [space_id, spot] à garder si possible (modification d'une table).
	 * @return array{space_id: int, spot: int}|null
	 */
	public static function find( array $event, string $start, int $duration, int $exclude_game = 0, ?array $prefer = null ): ?array {
		$window = Schedule::window_for( $event['days'], $start );
		if ( ! $window || $start < $window['start'] ) {
			return null;
		}
		$end = Schedule::add_minutes( $start, $duration );
		$gap = (int) $event['settings']['gap_minutes'];

		$candidates = [];
		foreach ( Spaces::for_event( (int) $event['id'] ) as $position => $space ) {
			$open = self::space_window( $space, $window );
			if ( ! $open || $start < $open['start'] || $end > $open['end'] ) {
				continue;
			}
			$busy = self::busy_spots( (int) $space['id'], $start, $end, $gap, $exclude_game );

			if ( $prefer && (int) $prefer[0] === (int) $space['id'] && $prefer[1] <= $space['spot_count'] && ! in_array( (int) $prefer[1], $busy, true ) ) {
				return [
					'space_id' => (int) $space['id'],
					'spot'     => (int) $prefer[1],
				];
			}

			for ( $spot = 1; $spot <= $space['spot_count']; $spot++ ) {
				if ( ! in_array( $spot, $busy, true ) ) {
					$candidates[] = [
						'space_id' => (int) $space['id'],
						'spot'     => $spot,
						'position' => $position,
						'load'     => count( array_unique( $busy ) ),
					];
					break;
				}
			}
		}

		if ( ! $candidates ) {
			return null;
		}
		if ( $event['settings']['spread_spaces'] ) {
			usort( $candidates, fn( $a, $b ) => [ $a['load'], $a['position'] ] <=> [ $b['load'], $b['position'] ] );
		}
		return [
			'space_id' => $candidates[0]['space_id'],
			'spot'     => $candidates[0]['spot'],
		];
	}

	/**
	 * Un emplacement précis est-il libre (et l'espace ouvert) sur ce créneau ? Utilisé quand les orgas choisissent à la main.
	 */
	public static function is_free( array $event, int $space_id, int $spot, string $start, int $duration, int $exclude_game = 0 ): bool {
		$window = Schedule::window_for( $event['days'], $start );
		if ( ! $window || $start < $window['start'] ) {
			return false;
		}
		$space = null;
		foreach ( Spaces::for_event( (int) $event['id'] ) as $s ) {
			if ( (int) $s['id'] === $space_id ) {
				$space = $s;
			}
		}
		if ( ! $space || $spot < 1 || $spot > $space['spot_count'] ) {
			return false;
		}
		$open = self::space_window( $space, $window );
		$end  = Schedule::add_minutes( $start, $duration );
		if ( ! $open || $start < $open['start'] || $end > $open['end'] ) {
			return false;
		}
		$busy = self::busy_spots( $space_id, $start, $end, (int) $event['settings']['gap_minutes'], $exclude_game );
		return ! in_array( $spot, $busy, true );
	}

	/**
	 * Horaires d'un espace pour une journée de l'événement (null si fermé ce jour-là).
	 */
	public static function space_window( array $space, array $window ): ?array {
		$hours = $space['hours'][ $window['date'] ] ?? null;
		if ( ! $space['hours'] || ! $hours ) {
			return $window;
		}
		if ( empty( $hours['open'] ) ) {
			return null;
		}
		$w = Schedule::windows(
			[
				[
					'date'  => $window['date'],
					'start' => $hours['start'],
					'end'   => $hours['end'],
				],
			]
		);
		return $w[0];
	}

	/**
	 * Emplacements occupés dans un espace sur [start, end), délai compris.
	 *
	 * @return int[]
	 */
	private static function busy_spots( int $space_id, string $start, string $end, int $gap, int $exclude_game ): array {
		global $wpdb;
		$games = Events::table( 'games' );
		return array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT spot FROM {$games}
					WHERE space_id = %d AND status = 'active' AND id <> %d
						AND starts_at < %s
						AND DATE_ADD( starts_at, INTERVAL duration_min + %d MINUTE ) > %s",
					$space_id,
					$exclude_game,
					Schedule::add_minutes( $end, $gap ),
					$gap,
					$start
				)
			)
		);
	}

	/**
	 * La personne joue ou mène déjà une autre table sur ce créneau ?
	 *
	 * @return string|null Titre de la table en conflit.
	 */
	public static function person_conflict( int $event_id, int $person_id, string $start, int $duration, int $exclude_game = 0 ): ?string {
		global $wpdb;
		$games    = Events::table( 'games' );
		$bookings = Events::table( 'bookings' );
		$title    = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT g.title FROM {$games} g
				LEFT JOIN {$bookings} b ON b.game_id = g.id AND b.person_id = %d
				WHERE g.event_id = %d AND g.status = 'active' AND g.id <> %d
					AND ( g.gm_id = %d OR b.id IS NOT NULL )
					AND g.starts_at < %s
					AND DATE_ADD( g.starts_at, INTERVAL g.duration_min MINUTE ) > %s
				LIMIT 1",
				$person_id,
				$event_id,
				$exclude_game,
				$person_id,
				Schedule::add_minutes( $start, $duration ),
				$start
			)
		);
		return null === $title ? null : (string) $title;
	}

	/**
	 * Propositions quand l'horaire voulu est complet :
	 * une durée réduite (jamais plus de 20 %), d'autres horaires le même jour, la même heure un autre jour.
	 *
	 * @return array<int, array{starts_at: string, duration: int, kind: string}>
	 */
	public static function alternatives( array $event, string $start, int $duration, int $person_id, int $exclude_game = 0 ): array {
		$out = [];
		$ok  = function ( string $s, int $d ) use ( $event, $person_id, $exclude_game ) {
			return self::find( $event, $s, $d, $exclude_game )
				&& ! self::person_conflict( (int) $event['id'], $person_id, $s, $d, $exclude_game );
		};
		$add = function ( string $s, int $d, string $kind ) use ( &$out ) {
			$out[] = [
				'starts_at' => substr( $s, 0, 16 ),
				'duration'  => $d,
				'kind'      => $kind,
			];
		};

		// 1. Même horaire, durée réduite d'au plus 20 % (la plus longue possible).
		$min = (int) ceil( $duration * 0.8 );
		for ( $d = $duration - self::STEP; $d >= $min; $d -= self::STEP ) {
			if ( $ok( $start, $d ) ) {
				$add( $start, $d, 'shorter' );
				break;
			}
		}

		// 2. Autres heures de début le même jour, les plus proches d'abord.
		$window = Schedule::window_for( $event['days'], $start );
		if ( $window ) {
			$times = [];
			for ( $t = $window['start']; Schedule::add_minutes( $t, $duration ) <= $window['end']; $t = Schedule::add_minutes( $t, self::STEP ) ) {
				if ( $t !== $start ) {
					$times[] = $t;
				}
			}
			$target = strtotime( $start . ' UTC' );
			usort( $times, fn( $a, $b ) => abs( strtotime( $a . ' UTC' ) - $target ) <=> abs( strtotime( $b . ' UTC' ) - $target ) );
			$found = 0;
			foreach ( $times as $t ) {
				if ( $ok( $t, $duration ) ) {
					$add( $t, $duration, 'other_time' );
					if ( ++$found >= 3 ) {
						break;
					}
				}
			}
		}

		// 3. Même heure, un autre jour.
		$time = substr( $start, 11 );
		foreach ( $event['days'] as $day ) {
			if ( $window && $day['date'] === $window['date'] ) {
				continue;
			}
			$t = $day['date'] . ' ' . $time;
			if ( $time < $day['start'] . ':00' && $day['end'] <= $day['start'] && $time < $day['end'] . ':00' ) {
				// Heure de la nuit : elle tombe le lendemain du jour indiqué.
				$t = gmdate( 'Y-m-d', strtotime( $day['date'] . ' +1 day' ) ) . ' ' . $time;
			}
			if ( $ok( $t, $duration ) ) {
				$add( $t, $duration, 'other_day' );
			}
		}

		return array_slice( $out, 0, 6 );
	}
}
