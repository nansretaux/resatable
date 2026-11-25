<?php
/**
 * Routes REST réservées aux orgas (comptes WordPress avec la capacité manage_resatable).
 *
 * @package Resatable
 */

namespace Resatable;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

class Rest_Admin {

	const NS = 'resatable/v1';

	public static function init(): void {
		add_action( 'rest_api_init', [ self::class, 'routes' ] );
	}

	public static function can_manage(): bool {
		return current_user_can( 'manage_resatable' );
	}

	public static function routes(): void {
		$perm = [ self::class, 'can_manage' ];
		$id   = [
			'id' => [
				'type'     => 'integer',
				'required' => true,
			],
		];

		register_rest_route(
			self::NS,
			'/admin/events',
			[
				[
					'methods'             => 'GET',
					'callback'            => fn() => rest_ensure_response( Events::all() ),
					'permission_callback' => $perm,
				],
				[
					'methods'             => 'POST',
					'callback'            => fn( WP_REST_Request $r ) => self::respond( Events::save( (array) $r->get_json_params() ), 201 ),
					'permission_callback' => $perm,
				],
			]
		);

		register_rest_route(
			self::NS,
			'/admin/events/(?P<id>\d+)',
			[
				'args' => $id,
				[
					'methods'             => 'GET',
					'callback'            => fn( WP_REST_Request $r ) => self::respond( Events::get( (int) $r['id'] ) ),
					'permission_callback' => $perm,
				],
				[
					'methods'             => 'PUT, PATCH',
					'callback'            => fn( WP_REST_Request $r ) => self::respond( Events::save( (array) $r->get_json_params(), (int) $r['id'] ) ),
					'permission_callback' => $perm,
				],
				[
					'methods'             => 'DELETE',
					'callback'            => fn( WP_REST_Request $r ) => self::respond( Events::delete( (int) $r['id'] ) ? [ 'deleted' => true ] : null ),
					'permission_callback' => $perm,
				],
			]
		);

		register_rest_route(
			self::NS,
			'/admin/events/(?P<id>\d+)/token',
			[
				'args'                => $id,
				'methods'             => 'POST',
				'callback'            => fn( WP_REST_Request $r ) => self::respond( Events::regenerate_token( (int) $r['id'] ) ),
				'permission_callback' => $perm,
			]
		);

		register_rest_route(
			self::NS,
			'/admin/events/(?P<id>\d+)/cap',
			[
				'args'                => $id + [
					'released' => [
						'type'     => 'boolean',
						'required' => true,
					],
				],
				'methods'             => 'POST',
				'callback'            => fn( WP_REST_Request $r ) => self::respond( Events::set_cap_released( (int) $r['id'], (bool) $r['released'] ) ),
				'permission_callback' => $perm,
			]
		);
	}

	/**
	 * @param mixed $result Données, WP_Error, ou null si l'événement n'existe pas.
	 */
	private static function respond( $result, int $status = 200 ) {
		if ( null === $result ) {
			return new WP_Error( 'not_found', 'Événement introuvable.', [ 'status' => 404 ] );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, $status );
	}
}
