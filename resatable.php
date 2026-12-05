<?php
/**
 * Plugin Name:       RésaTable
 * Description:       Réservation de tables de jeu de rôle pour les événements : espaces de jeu, tables proposées par les MJ, inscriptions des joueureuses.
 * Version:           0.4.4
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Mimicfest
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       resatable
 *
 * @package Resatable
 */

namespace Resatable;

defined( 'ABSPATH' ) || exit;

define( 'RESATABLE_VERSION', '0.4.4' );
define( 'RESATABLE_FILE', __FILE__ );
define( 'RESATABLE_DIR', plugin_dir_path( __FILE__ ) );
define( 'RESATABLE_URL', plugin_dir_url( __FILE__ ) );

require_once RESATABLE_DIR . 'includes/class-install.php';
require_once RESATABLE_DIR . 'includes/class-events.php';
require_once RESATABLE_DIR . 'includes/class-spaces.php';
require_once RESATABLE_DIR . 'includes/class-log.php';
require_once RESATABLE_DIR . 'includes/class-schedule.php';
require_once RESATABLE_DIR . 'includes/class-catalog.php';
require_once RESATABLE_DIR . 'includes/class-help.php';
require_once RESATABLE_DIR . 'includes/class-privacy.php';
require_once RESATABLE_DIR . 'includes/class-people.php';
require_once RESATABLE_DIR . 'includes/class-logins.php';
require_once RESATABLE_DIR . 'includes/class-placement.php';
require_once RESATABLE_DIR . 'includes/class-games.php';
require_once RESATABLE_DIR . 'includes/class-mailer.php';
require_once RESATABLE_DIR . 'includes/class-cron.php';
require_once RESATABLE_DIR . 'includes/class-dev-mail.php';
require_once RESATABLE_DIR . 'includes/class-rest-admin.php';
require_once RESATABLE_DIR . 'includes/class-rest-public.php';
require_once RESATABLE_DIR . 'includes/class-rest-desk.php';
require_once RESATABLE_DIR . 'includes/class-admin.php';
require_once RESATABLE_DIR . 'includes/class-shortcode.php';

register_activation_hook( __FILE__, [ Install::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ Cron::class, 'deactivate' ] );

add_action(
	'plugins_loaded',
	function () {
		Install::maybe_upgrade();
		Rest_Admin::init();
		Rest_Public::init();
		Rest_Desk::init();
		Mailer::init();
		Cron::init();
		Dev_Mail::init();
		Admin::init();
		Shortcode::init();
	}
);
