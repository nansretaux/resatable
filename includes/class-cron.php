<?php
/**
 * Tâches planifiées toutes les 15 minutes : rappels par mail et suppression des données personnelles
 * après l'événement (RGPD).
 *
 * WP-Cron ne tourne que quand le site reçoit des visites : pour des rappels à l'heure,
 * il est conseillé de configurer une tâche cron chez l'hébergeur (voir le README).
 *
 * @package Resatable
 */

namespace Resatable;

defined( 'ABSPATH' ) || exit;

class Cron {

	const HOOK = 'resatable_cron';

	public static function init(): void {
		add_filter( 'cron_schedules', [ self::class, 'schedules' ] );
		add_action( self::HOOK, [ self::class, 'run' ] );
		add_action(
			'init',
			function () {
				if ( ! wp_next_scheduled( self::HOOK ) ) {
					wp_schedule_event( time() + 60, 'resatable_quarter', self::HOOK );
				}
			}
		);
	}

	public static function schedules( array $schedules ): array {
		$schedules['resatable_quarter'] = [
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => 'Toutes les 15 minutes (RésaTable)',
		];
		return $schedules;
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	public static function run(): void {
		Mailer::send_reminders();
		self::purge();
		Logins::clean();
	}

	/**
	 * X jours après la fin d'un événement, efface les mails et jetons des participant·es.
	 * Les pseudos et les tables restent pour les statistiques des orgas.
	 *
	 * @param int $only_event Limiter à un événement (tests).
	 * @return int Nombre d'événements traités.
	 */
	public static function purge( ?string $now = null, int $only_event = 0 ): int {
		global $wpdb;
		$now   = $now ? $now : Schedule::now();
		$count = 0;

		$ids = $wpdb->get_col( 'SELECT id FROM ' . Events::table( 'events' ) . ' WHERE purged_at IS NULL' );
		foreach ( $ids as $id ) {
			if ( $only_event && (int) $id !== $only_event ) {
				continue;
			}
			$event   = Events::get( (int) $id );
			$windows = Schedule::windows( $event['days'] );
			if ( ! $windows ) {
				continue;
			}
			$last = max( array_column( $windows, 'end' ) );
			if ( Schedule::add_minutes( $last, (int) $event['settings']['retention_days'] * 24 * 60 ) > $now ) {
				continue;
			}
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE ' . Events::table( 'people' ) . " SET email = CONCAT('supprime-', id, '@" . People::NO_EMAIL_DOMAIN . "'), token = '' WHERE event_id = %d",
					$id
				)
			);
			$wpdb->delete( Events::table( 'logins' ), [ 'event_id' => $id ] );
			$wpdb->update( Events::table( 'events' ), [ 'purged_at' => current_time( 'mysql' ) ], [ 'id' => $id ] );
			Log::add( (int) $id, 'RésaTable', 'data_purged' );
			++$count;
		}
		return $count;
	}
}
