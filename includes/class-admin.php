<?php
/**
 * Page « RésaTable » de l'admin WordPress. L'interface est une app React (src/admin).
 *
 * @package Resatable
 */

namespace Resatable;

defined( 'ABSPATH' ) || exit;

class Admin {

	/** Écrans de l'admin où l'app React est chargée. */
	private static array $hooks = [];

	public static function init(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'assets' ] );
	}

	public static function menu(): void {
		self::$hooks[] = add_menu_page( 'RésaTable', 'RésaTable', 'manage_resatable', 'resatable', [ self::class, 'render' ], 'dashicons-calendar-alt', 26 );
		self::$hooks[] = add_submenu_page( 'resatable', 'Événements', 'Événements', 'manage_resatable', 'resatable', [ self::class, 'render' ] );
		self::$hooks[] = add_submenu_page( 'resatable', 'Aide / FAQ', 'Aide / FAQ', 'manage_resatable', 'resatable-help', [ self::class, 'render_help' ] );
		self::$hooks[] = add_submenu_page( 'resatable', 'Politique de confidentialité', 'Politique de confidentialité', 'manage_resatable', 'resatable-privacy', [ self::class, 'render_privacy' ] );
	}

	public static function render(): void {
		self::root( 'events' );
	}

	public static function render_help(): void {
		self::root( 'help' );
	}

	public static function render_privacy(): void {
		self::root( 'privacy' );
	}

	private static function root( string $view ): void {
		if ( ! file_exists( RESATABLE_DIR . 'build/admin.asset.php' ) ) {
			echo '<div class="notice notice-error"><p>RésaTable : les fichiers compilés sont absents. Lance <code>npm run build</code>.</p></div>';
			return;
		}
		printf( '<div class="wrap"><div id="resatable-admin" data-view="%s"></div></div>', esc_attr( $view ) );
	}

	public static function assets( string $hook ): void {
		$asset_file = RESATABLE_DIR . 'build/admin.asset.php';
		if ( ! in_array( $hook, self::$hooks, true ) || ! file_exists( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;

		wp_enqueue_script( 'resatable-admin', RESATABLE_URL . 'build/admin.js', $asset['dependencies'], $asset['version'], true );
		wp_enqueue_style( 'resatable-admin', RESATABLE_URL . 'build/admin.css', [ 'wp-components' ], $asset['version'] );
		wp_add_inline_script(
			'resatable-admin',
			'window.resatableAdmin = ' . wp_json_encode( [ 'defaults' => Events::default_event() ] ) . ';',
			'before'
		);
	}
}
