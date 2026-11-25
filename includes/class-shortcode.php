<?php
/**
 * Shortcode [resatable event="slug"] : page publique de réservation.
 * Étape 1 : simple encart ; l'app de réservation arrive à l'étape 2.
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
		$atts  = shortcode_atts( [ 'event' => '' ], $atts, 'resatable' );
		$event = Events::get_by_slug( sanitize_title( $atts['event'] ) );

		if ( ! $event ) {
			return current_user_can( 'manage_resatable' )
				? '<p><strong>RésaTable</strong> : événement « ' . esc_html( $atts['event'] ) . ' » introuvable.</p>'
				: '';
		}

		return sprintf(
			'<div class="resatable" style="background:#121212;color:#fff;padding:1.5rem;border-radius:8px;font-family:Roboto,system-ui,sans-serif">'
			. '<h2 style="color:%s;margin:0 0 .5rem">%s</h2><p style="margin:0">La réservation des tables arrive bientôt.</p></div>',
			esc_attr( $event['color_primary'] ),
			esc_html( $event['name'] )
		);
	}
}
