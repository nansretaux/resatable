<?php
/**
 * Shortcode [resatable event="slug"] : affiche la page publique de réservation (app React src/front).
 * Avec ?gestion=… dans l'adresse (lien secret des orgas) : la page « Gestion des réservations » (src/manage).
 * [resatable event="slug" affichage="liste"] : les tables et les filtres seulement, sans inscription.
 *
 * @package Resatable
 */

namespace Resatable;

defined( 'ABSPATH' ) || exit;

class Shortcode {

	public static function init(): void {
		add_shortcode( 'resatable', [ self::class, 'render' ] );
	}

	public static function render( $atts ): string {
		$atts  = shortcode_atts(
			[
				'event'     => '',
				'affichage' => '',
			],
			$atts,
			'resatable'
		);
		$slug  = sanitize_title( $atts['event'] );
		$event = $slug ? Events::get_by_slug( $slug ) : null;

		if ( ! $event ) {
			return current_user_can( 'manage_resatable' )
				? '<p><strong>RésaTable</strong> : événement « ' . esc_html( $atts['event'] ) . ' » introuvable.</p>'
				: '';
		}

		$mode = 'liste' === $atts['affichage'] ? 'list' : 'full';
		if ( 'full' === $mode && ! empty( $_GET['gestion'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- le jeton est vérifié par l'API.
			$mode = 'manage';
		}
		self::enqueue( 'manage' === $mode ? 'manage' : 'front' );

		$vars = [
			'--rt-primary'   => $event['color_primary'],
			'--rt-secondary' => $event['color_secondary'],
			'--rt-bg'        => $event['settings']['color_bg'],
			'--rt-text'      => $event['settings']['color_text'],
		];
		$style = implode( ';', array_map( fn( $k, $v ) => $k . ':' . $v, array_keys( $vars ), $vars ) );

		return sprintf(
			'<div class="rt-root" data-event="%1$s" data-mode="%2$s" style="%3$s"><noscript>La réservation des tables nécessite JavaScript.</noscript></div>',
			esc_attr( $event['slug'] ),
			$mode,
			esc_attr( $style )
		);
	}

	private static function enqueue( string $name ): void {
		$asset_file = RESATABLE_DIR . "build/{$name}.asset.php";
		$handle     = 'resatable-' . $name;
		if ( wp_script_is( $handle, 'enqueued' ) || ! file_exists( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;

		wp_enqueue_script( $handle, RESATABLE_URL . "build/{$name}.js", $asset['dependencies'], $asset['version'], true );
		wp_enqueue_style( $handle, RESATABLE_URL . "build/{$name}.css", [], $asset['version'] );

		$config = [ 'restUrl' => rest_url( 'resatable/v1/public/' ) ];
		// Les orgas connecté·es peuvent prévisualiser un événement en brouillon.
		if ( current_user_can( 'manage_resatable' ) ) {
			$config['nonce'] = wp_create_nonce( 'wp_rest' );
		}
		wp_add_inline_script( $handle, 'window.resatableFront = ' . wp_json_encode( $config ) . ';', 'before' );
	}
}
