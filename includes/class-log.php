<?php
/**
 * Journal des actions (qui a créé, modifié, annulé quoi, et quand).
 * Sert aux orgas à retrouver ce qui s'est passé, par exemple une annulation par erreur.
 *
 * @package Resatable
 */

namespace Resatable;

defined( 'ABSPATH' ) || exit;

class Log {

	public static function add( int $event_id, string $actor, string $action, int $object_id = 0, array $details = [] ): void {
		global $wpdb;
		$wpdb->insert(
			Events::table( 'log' ),
			[
				'event_id'   => $event_id,
				'actor'      => mb_substr( $actor, 0, 190 ),
				'action'     => $action,
				'object_id'  => $object_id,
				'details'    => $details ? wp_json_encode( $details ) : null,
				'created_at' => current_time( 'mysql' ),
			]
		);
	}

	/** Remplace le nom de l'orga pendant une action de l'Inscription Rapide. */
	public static string $actor = '';

	/** Nom affiché pour une action faite depuis l'admin ou l'Inscription Rapide. */
	public static function orga(): string {
		if ( '' !== self::$actor ) {
			return self::$actor;
		}
		$user = wp_get_current_user();
		return 'Orga : ' . ( $user && $user->exists() ? $user->display_name : 'inconnu·e' );
	}

	public static function recent( int $event_id, int $limit = 100 ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . Events::table( 'log' ) . ' WHERE event_id = %d ORDER BY id DESC LIMIT %d', $event_id, $limit )
		);
		return array_map(
			fn( $r ) => [
				'id'        => (int) $r->id,
				'actor'     => $r->actor,
				'action'    => $r->action,
				'object_id' => (int) $r->object_id,
				'details'   => $r->details ? json_decode( $r->details, true ) : null,
				'at'        => substr( $r->created_at, 0, 16 ),
			],
			$rows ? $rows : []
		);
	}
}
