<?php
/**
 * Espaces de jeu d'un événement.
 *
 * @package Resatable
 */

namespace Resatable;

use WP_Error;

defined( 'ABSPATH' ) || exit;

class Spaces {

	public static function for_event( int $event_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . Events::table( 'spaces' ) . ' WHERE event_id = %d ORDER BY position, id', $event_id )
		);
		return array_map( [ self::class, 'hydrate' ], $rows ? $rows : [] );
	}

	private static function hydrate( object $row ): array {
		return [
			'id'         => (int) $row->id,
			'name'       => $row->name,
			'location'   => $row->location,
			'spot_count' => (int) $row->spot_count,
			// null = mêmes horaires que l'événement ; sinon horaires par date.
			'hours'      => $row->hours ? json_decode( $row->hours, true ) : null,
		];
	}

	/**
	 * @param array $spaces Espaces envoyés par le formulaire.
	 * @param array $days   Jours de l'événement déjà nettoyés.
	 */
	public static function sanitize( array $spaces, array $days, array &$errors ): array {
		$dates = wp_list_pluck( $days, 'date' );
		$out   = [];

		if ( ! $spaces ) {
			$errors[] = 'Ajoute au moins un espace de jeu.';
		}

		foreach ( array_values( $spaces ) as $i => $s ) {
			$s     = (array) $s;
			$name  = trim( sanitize_text_field( (string) ( $s['name'] ?? '' ) ) );
			$label = '' !== $name ? $name : sprintf( 'Espace n°%d', $i + 1 );
			if ( '' === $name ) {
				$errors[] = sprintf( 'L’espace n°%d doit avoir un nom.', $i + 1 );
			}

			$count = (int) ( $s['spot_count'] ?? 0 );
			if ( $count < 1 || $count > 200 ) {
				$errors[] = sprintf( '« %s » : le nombre de tables doit être compris entre 1 et 200.', $label );
			}

			$hours = null;
			if ( ! empty( $s['hours'] ) && is_array( $s['hours'] ) ) {
				$hours = [];
				foreach ( $dates as $date ) {
					$h = $s['hours'][ $date ] ?? null;
					if ( ! is_array( $h ) ) {
						continue; // Pas de réglage pour ce jour : horaires de l'événement.
					}
					if ( ! rest_sanitize_boolean( $h['open'] ?? true ) ) {
						$hours[ $date ] = [ 'open' => false ];
						continue;
					}
					$start = (string) ( $h['start'] ?? '' );
					$end   = (string) ( $h['end'] ?? '' );
					if ( ! Events::is_time( $start ) || ! Events::is_time( $end ) || $start === $end ) {
						$errors[] = sprintf( '« %s » : horaires invalides le %s.', $label, $date );
						continue;
					}
					$hours[ $date ] = [
						'open'  => true,
						'start' => $start,
						'end'   => $end,
					];
				}
			}

			$out[] = [
				'id'         => absint( $s['id'] ?? 0 ),
				'name'       => mb_substr( $name, 0, 190 ),
				'location'   => mb_substr( sanitize_text_field( (string) ( $s['location'] ?? '' ) ), 0, 255 ),
				'spot_count' => $count,
				'hours'      => $hours,
			];
		}

		return $out;
	}

	/**
	 * Refuse les changements qui casseraient des tables déjà placées :
	 * suppression d'un espace occupé, ou réduction du nombre d'emplacements sous un emplacement utilisé.
	 *
	 * @return true|WP_Error
	 */
	public static function check_changes( int $event_id, array $spaces ) {
		global $wpdb;
		$existing = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Events::table( 'spaces' ) . ' WHERE event_id = %d', $event_id ) ) );
		$kept     = array_values( array_filter( array_column( $spaces, 'id' ) ) );

		foreach ( $kept as $sid ) {
			if ( ! in_array( $sid, $existing, true ) ) {
				return new WP_Error( 'unknown_space', 'Un des espaces n’appartient pas à cet événement. Recharge la page.', [ 'status' => 400 ] );
			}
		}

		$games    = Events::table( 'games' );
		$messages = [];

		foreach ( array_diff( $existing, $kept ) as $sid ) {
			$used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$games} WHERE space_id = %d AND status = 'active'", $sid ) );
			if ( $used ) {
				$name       = $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . Events::table( 'spaces' ) . ' WHERE id = %d', $sid ) );
				$messages[] = sprintf( 'Impossible de supprimer « %s » : %d table(s) y sont prévues. Déplace-les ou annule-les d’abord.', $name, $used );
			}
		}

		foreach ( $spaces as $s ) {
			if ( ! $s['id'] ) {
				continue;
			}
			$max_spot = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(spot) FROM {$games} WHERE space_id = %d AND status = 'active'", $s['id'] ) );
			if ( $max_spot > $s['spot_count'] ) {
				$messages[] = sprintf( '« %s » : la table n°%d est occupée, il faut au moins %d tables dans cet espace.', $s['name'], $max_spot, $max_spot );
			}
		}

		if ( $messages ) {
			return new WP_Error(
				'spaces_in_use',
				implode( ' ', $messages ),
				[
					'status'   => 409,
					'messages' => $messages,
				]
			);
		}
		return true;
	}

	public static function sync( int $event_id, array $spaces ): void {
		global $wpdb;
		$table    = Events::table( 'spaces' );
		$existing = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE event_id = %d", $event_id ) ) );
		$kept     = [];

		foreach ( array_values( $spaces ) as $position => $s ) {
			$row = [
				'event_id'   => $event_id,
				'name'       => $s['name'],
				'location'   => $s['location'],
				'position'   => $position,
				'spot_count' => $s['spot_count'],
				'hours'      => null === $s['hours'] ? null : wp_json_encode( (object) $s['hours'] ),
			];
			if ( $s['id'] && in_array( $s['id'], $existing, true ) ) {
				$wpdb->update( $table, $row, [ 'id' => $s['id'] ] );
				$kept[] = $s['id'];
			} else {
				$wpdb->insert( $table, $row );
			}
		}

		foreach ( array_diff( $existing, $kept ) as $sid ) {
			$wpdb->delete( $table, [ 'id' => $sid ] );
		}
	}
}
