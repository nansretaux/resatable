<?php
/**
 * Routes REST publiques de la page de réservation.
 * La personne est reconnue par l'en-tête X-Resatable-Token (jeton reçu à l'identification).
 *
 * @package Resatable
 */

namespace Resatable;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

class Rest_Public {

	const NS = 'resatable/v1';

	public static function init(): void {
		add_action( 'rest_api_init', [ self::class, 'routes' ] );
	}

	public static function routes(): void {
		$base = '/public/events/(?P<slug>[a-z0-9-]+)';
		$open = '__return_true';
		$game = $base . '/games/(?P<id>\d+)';

		register_rest_route(
			self::NS,
			$base,
			[
				'methods'             => 'GET',
				'callback'            => [ self::class, 'get_state' ],
				'permission_callback' => $open,
			]
		);
		register_rest_route(
			self::NS,
			$base . '/login',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'login' ],
				'permission_callback' => $open,
			]
		);
		register_rest_route(
			self::NS,
			$base . '/login/verify',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'verify' ],
				'permission_callback' => $open,
			]
		);
		register_rest_route(
			self::NS,
			$base . '/me/gm',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'become_gm' ],
				'permission_callback' => $open,
			]
		);
		register_rest_route(
			self::NS,
			$base . '/contact',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'contact' ],
				'permission_callback' => $open,
			]
		);
		register_rest_route(
			self::NS,
			$base . '/check',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'check' ],
				'permission_callback' => $open,
			]
		);
		register_rest_route(
			self::NS,
			$base . '/games',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'create_game' ],
				'permission_callback' => $open,
			]
		);
		register_rest_route(
			self::NS,
			$game,
			[
				'methods'             => 'PUT, DELETE',
				'callback'            => [ self::class, 'edit_game' ],
				'permission_callback' => $open,
			]
		);
		register_rest_route(
			self::NS,
			$game . '/booking',
			[
				'methods'             => 'POST, DELETE',
				'callback'            => [ self::class, 'booking' ],
				'permission_callback' => $open,
			]
		);
		register_rest_route(
			self::NS,
			$game . '/favorite',
			[
				'methods'             => 'POST, DELETE',
				'callback'            => [ self::class, 'favorite' ],
				'permission_callback' => $open,
			]
		);
	}

	/**
	 * Événement visible ? Les brouillons ne sont visibles que des orgas connecté·es.
	 *
	 * @return array|WP_Error
	 */
	public static function event( WP_REST_Request $r ) {
		$event = Events::get_by_slug( (string) $r['slug'] );
		if ( ! $event ) {
			return new WP_Error( 'not_found', 'Événement introuvable.', [ 'status' => 404 ] );
		}
		if ( 'draft' === $event['status'] && ! current_user_can( 'manage_resatable' ) ) {
			return new WP_Error( 'not_open', 'Les inscriptions ne sont pas encore ouvertes. Reviens bientôt !', [ 'status' => 403 ] );
		}
		return $event;
	}

	private static function person( array $event, WP_REST_Request $r ): ?object {
		return People::by_token( (int) $event['id'], (string) $r->get_header( 'X-Resatable-Token' ) );
	}

	/**
	 * Tout ce dont la page a besoin, en une seule réponse.
	 */
	private static function state( array $event, ?object $person, string $mj = '' ): WP_REST_Response {
		$days = $event['days'];

		$data = [
			'event'   => [
				'slug'            => $event['slug'],
				'name'            => $event['name'],
				'location'        => $event['location'],
				'location_url'    => $event['settings']['location_url'],
				'info_url'        => $event['settings']['info_url'],
				'ticket_url'      => $event['settings']['ticket_url'],
				'ticket_players'  => $event['settings']['ticket_players'],
				'ticket_gms'      => $event['settings']['ticket_gms'],
				'page_url'        => $event['links']['players'] ?? '',
				'days'            => $days,
				'color_primary'   => $event['color_primary'],
				'color_secondary' => $event['color_secondary'],
				'color_bg'        => $event['settings']['color_bg'],
				'color_text'      => $event['settings']['color_text'],
				'status'          => $event['status'],
				'players_min'     => $event['settings']['players_min'],
				'players_max'     => $event['settings']['players_max'],
				'max_duration'    => $event['settings']['max_duration'],
				'default_duration' => $event['settings']['default_duration'],
				'default_min'     => $event['settings']['default_min'],
				'default_max'     => $event['settings']['default_max'],
				'can_create'      => Games::can_create( $event ),
				'retention_days'  => $event['settings']['retention_days'],
				'contact_email'   => is_email( $event['settings']['contact_email'] ) ? $event['settings']['contact_email'] : '',
			],
			'catalog' => Catalog::public() + [ 'universes' => Catalog::universes( (int) $event['id'] ) ],
			'games'   => Games::public_list( $event ),
			'help'    => Help::get(),
			'privacy' => Privacy::get(),
			'me'      => $person ? [
				'id'         => (int) $person->id,
				'pseudo'     => $person->pseudo,
				'email'      => People::public_email( $person->email ),
				'is_gm'      => (bool) $person->is_gm,
				'bookings'   => Games::person_bookings( (int) $person->id ),
				'favorites'  => Games::person_favorites( (int) $person->id ),
				'gm_players' => (object) Games::players_of_gm( (int) $person->id ),
				'cancelled'  => Games::person_cancelled( (int) $person->id ),
			] : null,
			'gm_link' => '' === $mj ? null : ( Events::check_gm_token( (int) $event['id'], $mj ) ? 'valid' : 'invalid' ),
			'preview' => 'draft' === $event['status'],
		];

		$response = new WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	public static function get_state( WP_REST_Request $r ) {
		$event = self::event( $r );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		return self::state( $event, self::person( $event, $r ), (string) $r->get_param( 'mj' ) );
	}

	/** Mail (et pseudo s'il est inconnu). Mail connu : renvoie directement la page avec le jeton. */
	public static function login( WP_REST_Request $r ) {
		$event = self::event( $r );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		if ( ! self::rate_limit( 'login', 300 ) ) {
			return new WP_Error( 'too_many', 'Trop de tentatives, réessaie dans quelques minutes.', [ 'status' => 429 ] );
		}
		$mj = (string) $r->get_param( 'mj' );
		if ( '' !== $mj && ! Events::check_gm_token( (int) $event['id'], $mj ) ) {
			return new WP_Error( 'invalid_gm_link', 'Ce lien MJ n’est plus valide. Demande le nouveau lien aux orgas.', [ 'status' => 403 ] );
		}
		$result = Logins::request( $event, (string) $r->get_param( 'email' ), (string) $r->get_param( 'pseudo' ), '' !== $mj, (bool) $r->get_param( 'check' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 'in' === $result['step'] ) {
			return self::identified( $event, $result['person'], $mj );
		}
		$response = new WP_REST_Response( $result );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	private static function identified( array $event, object $person, string $mj = '' ): WP_REST_Response {
		$response      = self::state( $event, $person, $mj );
		$data          = $response->get_data();
		$data['token'] = $person->token;
		$response->set_data( $data );
		return $response;
	}

	/** Lien du mail de vérification. Renvoie la page avec le jeton. */
	public static function verify( WP_REST_Request $r ) {
		$event = self::event( $r );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		if ( ! self::rate_limit( 'verify', 300 ) ) {
			return new WP_Error( 'too_many', 'Trop de tentatives, réessaie dans quelques minutes.', [ 'status' => 429 ] );
		}
		$person = Logins::verify_token( $event, (string) $r->get_param( 'token' ), (string) $r->get_param( 'pseudo' ) );
		return is_wp_error( $person ) ? $person : self::identified( $event, $person );
	}

	public static function become_gm( WP_REST_Request $r ) {
		$event = self::event( $r );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		$person = self::person( $event, $r );
		if ( ! $person ) {
			return self::not_identified();
		}
		$mj = (string) $r->get_param( 'mj' );
		if ( ! Events::check_gm_token( (int) $event['id'], $mj ) ) {
			return new WP_Error( 'invalid_gm_link', 'Ce lien MJ n’est plus valide. Demande le nouveau lien aux orgas.', [ 'status' => 403 ] );
		}
		People::make_gm( $person );
		return self::state( $event, People::by_token( (int) $event['id'], $person->token ), $mj );
	}

	public static function booking( WP_REST_Request $r ) {
		return self::mutate(
			$r,
			fn( $event, $person, $id ) => 'DELETE' === $r->get_method()
				? Games::unbook( $event, $person, $id )
				: Games::book( $event, $person, $id )
		);
	}

	public static function favorite( WP_REST_Request $r ) {
		return self::mutate(
			$r,
			fn( $event, $person, $id ) => Games::set_favorite( $event, $person, $id, 'DELETE' !== $r->get_method() )
		);
	}

	public static function contact( WP_REST_Request $r ) {
		$event = self::event( $r );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		if ( ! self::rate_limit( 'contact', 10 ) ) {
			return new WP_Error( 'too_many', 'Tu as déjà envoyé plusieurs messages, réessaie dans quelques minutes.', [ 'status' => 429 ] );
		}
		$ok = Help::contact( $event, (array) $r->get_json_params() );
		return is_wp_error( $ok ) ? $ok : new WP_REST_Response( [ 'sent' => true ] );
	}

	/** Conflits du formulaire MJ pendant la saisie (horaire, durée, autres tables de la personne). */
	public static function check( WP_REST_Request $r ) {
		$event = self::event( $r );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		$person = self::person( $event, $r );
		if ( ! $person ) {
			return self::not_identified();
		}
		if ( ! self::rate_limit( 'check', 400, 'p' . $person->id ) ) {
			return new WP_Error( 'too_many', 'Trop d’actions d’un coup, réessaie dans quelques minutes.', [ 'status' => 429 ] );
		}
		return new WP_REST_Response( Games::check( $event, $person, (array) $r->get_json_params(), [], (int) $r->get_param( 'game' ) ) );
	}

	public static function create_game( WP_REST_Request $r ) {
		$event = self::event( $r );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		$person = self::person( $event, $r );
		if ( ! $person ) {
			return self::not_identified();
		}
		if ( ! self::rate_limit( 'create', 30, 'p' . $person->id ) ) {
			return new WP_Error( 'too_many', 'Trop de tables créées d’un coup, réessaie dans quelques minutes.', [ 'status' => 429 ] );
		}
		$id = Games::create( $event, $person, (array) $r->get_json_params() );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$response      = self::state( $event, $person );
		$data          = $response->get_data();
		$data['saved'] = $id;
		$response->set_data( $data );
		return $response;
	}

	public static function edit_game( WP_REST_Request $r ) {
		return self::mutate(
			$r,
			fn( $event, $person, $id ) => 'DELETE' === $r->get_method()
				? Games::cancel( $event, $person, $id )
				: Games::update( $event, $person, $id, (array) $r->get_json_params() ),
			true
		);
	}

	private static function mutate( WP_REST_Request $r, callable $action, bool $return_id = false ) {
		$event = self::event( $r );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		$person = self::person( $event, $r );
		if ( ! $person ) {
			return self::not_identified();
		}
		if ( ! self::rate_limit( 'mutate', 120, 'p' . $person->id ) ) {
			return new WP_Error( 'too_many', 'Trop d’actions d’un coup, réessaie dans quelques minutes.', [ 'status' => 429 ] );
		}
		$result = $action( $event, $person, (int) $r['id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = self::state( $event, $person );
		if ( $return_id ) {
			$data          = $response->get_data();
			$data['saved'] = (int) $r['id'];
			$response->set_data( $data );
		}
		return $response;
	}

	private static function not_identified(): WP_Error {
		return new WP_Error( 'not_identified', 'Identifie-toi d’abord.', [ 'status' => 401 ] );
	}

	/**
	 * Limite simple sur 10 minutes, contre les robots.
	 *
	 * Par défaut la limite porte sur l'adresse IP. Les actions des personnes identifiées sont
	 * comptées par personne ($who) : sur place, tout le monde partage souvent la même IP (wifi du lieu).
	 */
	public static function rate_limit( string $bucket, int $max, string $who = '' ): bool {
		if ( '' === $who ) {
			$who = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		}
		$key = 'rt_rl_' . $bucket . '_' . md5( $who );
		$n   = (int) get_transient( $key );
		if ( $n >= $max ) {
			return false;
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		return true;
	}
}
