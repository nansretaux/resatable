<?php
/**
 * Page « RésaTable » de l'admin WordPress. L'interface est une app React (src/admin).
 *
 * @package Resatable
 */

namespace Resatable;

defined( 'ABSPATH' ) || exit;

class Admin {

	const HOOK = 'toplevel_page_resatable';

	public static function init(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'assets' ] );
	}

	public static function menu(): void {
		add_menu_page( 'RésaTable', 'RésaTable', 'manage_resatable', 'resatable', [ self::class, 'render' ], 'dashicons-calendar-alt', 26 );
	}

	public static function render(): void {
		if ( ! file_exists( RESATABLE_DIR . 'build/admin.asset.php' ) ) {
			echo '<div class="notice notice-error"><p>RésaTable : les fichiers compilés sont absents. Lance <code>npm run build</code>.</p></div>';
			return;
		}
		echo '<div class="wrap"><div id="resatable-admin"></div></div>';
	}

	public static function assets( string $hook ): void {
		$asset_file = RESATABLE_DIR . 'build/admin.asset.php';
		if ( self::HOOK !== $hook || ! file_exists( $asset_file ) ) {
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
