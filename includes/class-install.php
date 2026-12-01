<?php
/**
 * Création et mise à jour des tables SQL du plugin.
 *
 * @package Resatable
 */

namespace Resatable;

defined( 'ABSPATH' ) || exit;

class Install {

	const DB_VERSION = '5';

	public static function activate(): void {
		self::create_tables();
		self::add_caps();
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'resatable_db_version' ) !== self::DB_VERSION ) {
			self::create_tables();
			self::add_caps();
		}
	}

	/**
	 * Les orgas sont les comptes WordPress qui ont cette capacité (administrateurices par défaut).
	 */
	public static function add_caps(): void {
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( 'manage_resatable' ) ) {
			$role->add_cap( 'manage_resatable' );
		}
	}

	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$c = $wpdb->get_charset_collate();
		$p = $wpdb->prefix . 'rt_';

		// Vocabulaire : un « espace » contient des « emplacements » (spots) numérotés ;
		// une « table » de jeu (games) occupe un emplacement pendant un créneau.
		$tables = [
			"CREATE TABLE {$p}events (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(190) NOT NULL,
				slug varchar(190) NOT NULL,
				location varchar(255) NOT NULL DEFAULT '',
				days longtext NOT NULL,
				color_primary varchar(7) NOT NULL DEFAULT '#7237fa',
				color_secondary varchar(7) NOT NULL DEFAULT '#ffb41f',
				settings longtext NOT NULL,
				page_id bigint(20) unsigned NOT NULL DEFAULT 0,
				gm_token varchar(64) NOT NULL,
				desk_token varchar(64) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'draft',
				cap_released tinyint(1) NOT NULL DEFAULT 0,
				purged_at datetime NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY slug (slug)
			) $c;",
			"CREATE TABLE {$p}spaces (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				event_id bigint(20) unsigned NOT NULL,
				name varchar(190) NOT NULL,
				location varchar(255) NOT NULL DEFAULT '',
				position int(11) NOT NULL DEFAULT 0,
				spot_count int(11) NOT NULL DEFAULT 1,
				hours longtext NULL,
				PRIMARY KEY  (id),
				KEY event_id (event_id)
			) $c;",
			"CREATE TABLE {$p}people (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				event_id bigint(20) unsigned NOT NULL,
				pseudo varchar(100) NOT NULL DEFAULT '',
				email varchar(190) NOT NULL DEFAULT '',
				is_gm tinyint(1) NOT NULL DEFAULT 0,
				token varchar(64) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY event_email (event_id,email),
				KEY token (token)
			) $c;",
			"CREATE TABLE {$p}games (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				event_id bigint(20) unsigned NOT NULL,
				space_id bigint(20) unsigned NOT NULL,
				spot int(11) NOT NULL,
				gm_id bigint(20) unsigned NOT NULL,
				title varchar(190) NOT NULL,
				universe varchar(190) NOT NULL DEFAULT '',
				description longtext NULL,
				themes longtext NULL,
				triggers longtext NULL,
				safety_tools longtext NULL,
				starts_at datetime NOT NULL,
				duration_min int(11) NOT NULL,
				players_min int(11) NOT NULL,
				players_max int(11) NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'active',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY event_id (event_id),
				KEY space_slot (space_id,starts_at),
				KEY gm_id (gm_id)
			) $c;",
			"CREATE TABLE {$p}bookings (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				game_id bigint(20) unsigned NOT NULL,
				person_id bigint(20) unsigned NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY game_person (game_id,person_id),
				KEY person_id (person_id)
			) $c;",
			"CREATE TABLE {$p}favorites (
				person_id bigint(20) unsigned NOT NULL,
				game_id bigint(20) unsigned NOT NULL,
				PRIMARY KEY  (person_id,game_id)
			) $c;",
			"CREATE TABLE {$p}sent (
				game_id bigint(20) unsigned NOT NULL,
				person_id bigint(20) unsigned NOT NULL,
				kind varchar(20) NOT NULL,
				sent_at datetime NOT NULL,
				PRIMARY KEY  (game_id,person_id,kind)
			) $c;",
			// Liens envoyés par mail (empreintes seulement, effacées au bout de 2 jours).
			"CREATE TABLE {$p}logins (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				event_id bigint(20) unsigned NOT NULL,
				email varchar(190) NOT NULL,
				pseudo varchar(100) NOT NULL DEFAULT '',
				as_gm tinyint(1) NOT NULL DEFAULT 0,
				token_hash varchar(64) NOT NULL,
				created_at datetime NOT NULL,
				expires_at datetime NOT NULL,
				used_at datetime NULL,
				PRIMARY KEY  (id),
				KEY token_hash (token_hash),
				KEY event_email (event_id,email)
			) $c;",
			"CREATE TABLE {$p}log (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				event_id bigint(20) unsigned NOT NULL,
				actor varchar(190) NOT NULL DEFAULT '',
				action varchar(50) NOT NULL,
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				details longtext NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY event_id (event_id)
			) $c;",
		];

		dbDelta( $tables );
		// Version 5 : le lien d'Inscription Rapide devient le lien de gestion, avec bien plus de pouvoirs.
		// Tous les liens d'avant sont remplacés. Requêtes directes : WordPress n'est pas encore entièrement chargé ici.
		if ( (int) get_option( 'resatable_db_version' ) < 5 ) {
			foreach ( $wpdb->get_col( "SELECT id FROM {$p}events" ) as $id ) {
				$wpdb->update( $p . 'events', [ 'desk_token' => wp_generate_password( 32, false ) ], [ 'id' => $id ] );
			}
		}
		update_option( 'resatable_db_version', self::DB_VERSION );
	}
}
