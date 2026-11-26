<?php
/**
 * En développement local uniquement : les mails ne partent pas, ils sont enregistrés
 * dans wp-content/uploads/resatable-mails/ (un fichier HTML par mail, à ouvrir dans un navigateur).
 *
 * Actif quand WP_ENVIRONMENT_TYPE vaut « local », ou via le filtre « resatable_capture_mails ».
 *
 * @package Resatable
 */

namespace Resatable;

defined( 'ABSPATH' ) || exit;

class Dev_Mail {

	public static function init(): void {
		if ( ! apply_filters( 'resatable_capture_mails', 'local' === wp_get_environment_type() ) ) {
			return;
		}
		add_filter( 'pre_wp_mail', [ self::class, 'capture' ], 10, 2 );
	}

	public static function dir(): string {
		return wp_upload_dir()['basedir'] . '/resatable-mails';
	}

	/**
	 * @param null|bool $short_circuit
	 * @param array     $atts to, subject, message, headers, attachments.
	 */
	public static function capture( $short_circuit, array $atts ) {
		$dir = self::dir();
		wp_mkdir_p( $dir );
		$to      = is_array( $atts['to'] ) ? implode( ', ', $atts['to'] ) : $atts['to'];
		$headers = is_array( $atts['headers'] ) ? implode( "\n", $atts['headers'] ) : (string) $atts['headers'];
		$file    = sprintf( '%s/%s-%s.html', $dir, gmdate( 'Ymd-His' ) . '-' . wp_rand( 100, 999 ), sanitize_title( $atts['subject'] ) );
		$meta    = '<pre style="margin:0;padding:10px;background:#ffd;color:#000;font:12px monospace;white-space:pre-wrap">'
			. esc_html( "À : $to\nObjet : {$atts['subject']}\n$headers" ) . '</pre>';
		file_put_contents( $file, $meta . $atts['message'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return true;
	}
}
