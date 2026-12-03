<?php
/**
 * Calculs d'horaires : fenêtres des journées, levée du plafond de remplissage.
 * Toutes les dates sont en heure locale du site, au format MySQL (Y-m-d H:i:s).
 *
 * @package Resatable
 */

namespace Resatable;

defined( 'ABSPATH' ) || exit;

class Schedule {

	/**
	 * Fenêtres d'ouverture de l'événement. Une fin plus tôt que le début finit le lendemain.
	 *
	 * @return array<int, array{date: string, start: string, end: string}>
	 */
	public static function windows( array $days ): array {
		$out = [];
		foreach ( $days as $day ) {
			$start = $day['date'] . ' ' . $day['start'] . ':00';
			$end   = $day['date'] . ' ' . $day['end'] . ':00';
			if ( $day['end'] <= $day['start'] ) {
				$end = gmdate( 'Y-m-d', strtotime( $day['date'] . ' +1 day' ) ) . ' ' . $day['end'] . ':00';
			}
			$out[] = [
				'date'   => $day['date'],
				'start'  => $start,
				'end'    => $end,
				'ranges' => $day['ranges'] ?? null, // Pauses dans la journée : voir Placement::space_windows().
			];
		}
		return $out;
	}

	/**
	 * Journée de l'événement à laquelle appartient un horaire (une table à 1 h du matin appartient à la veille).
	 */
	public static function window_for( array $days, string $datetime ): ?array {
		$windows = self::windows( $days );
		foreach ( $windows as $w ) {
			if ( $datetime >= $w['start'] && $datetime < $w['end'] ) {
				return $w;
			}
		}
		foreach ( $windows as $w ) {
			if ( 0 === strpos( $datetime, $w['date'] ) ) {
				return $w;
			}
		}
		return null;
	}

	public static function now(): string {
		return current_time( 'mysql' );
	}

	public static function add_minutes( string $datetime, int $minutes ): string {
		return gmdate( 'Y-m-d H:i:s', strtotime( $datetime . ' UTC' ) + $minutes * 60 );
	}

	/**
	 * Le plafond de remplissage (OPTION 4) s'applique-t-il à une table qui commence à $starts_at ?
	 */
	public static function cap_active( array $event, string $starts_at ): bool {
		$s = $event['settings'];
		if ( empty( $s['cap_percent'] ) || ! empty( $event['cap_released'] ) ) {
			return false;
		}
		$now = self::now();

		switch ( $s['cap_release'] ) {
			case 'event_start':
				$windows = self::windows( $event['days'] );
				return $windows ? $now < $windows[0]['start'] : true;
			case 'day_start':
				$w = self::window_for( $event['days'], $starts_at );
				return $w ? $now < $w['start'] : true;
			default: // manual
				return true;
		}
	}

	/**
	 * Places réservables en ligne, arrondi au supérieur (33 % de 5 = 2).
	 */
	public static function online_capacity( array $event, int $players_max, string $starts_at ): int {
		if ( ! self::cap_active( $event, $starts_at ) ) {
			return $players_max;
		}
		$pct = (int) $event['settings']['cap_percent'];
		return max( 1, intdiv( $players_max * $pct + 99, 100 ) );
	}

	/**
	 * open (vert), almost (orange : il reste 25 % des places ou moins), full_online, full (rouge).
	 */
	public static function fill_status( int $booked, int $online_capacity, int $players_max ): string {
		if ( $booked >= $players_max ) {
			return 'full';
		}
		if ( $booked >= $online_capacity ) {
			return 'full_online';
		}
		$remaining = $online_capacity - $booked;
		return $remaining <= max( 1, (int) round( $online_capacity * 0.25 ) ) ? 'almost' : 'open';
	}
}
