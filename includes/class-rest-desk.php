<?php
/**
 * Gestion des réservations : routes du lien secret des orgas (sans compte WordPress).
 * Tables, MJ, joueureuses et inscriptions de tout l'événement.
 * Les listes ne renvoient jamais les mails, seulement « a un mail / n'en a pas ». Un mail se consulte
 * une personne à la fois (/reveal) : c'est noté dans le journal et limité en nombre.
 *
 * @package Resatable
 */

namespace Resatable;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

class Rest_Desk {

	public static function init(): void {
		add_action( 'rest_api_init', [ self::class, 'routes' ] );
		// La page de gestion (lien secret) ne doit pas être indexée.
		add_filter( 'wp_robots', fn( $robots ) => isset( $_GET['gestion'] ) ? wp_robots_no_robots( $robots ) : $robots ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	public static function routes(): void {
		$base = '/public/events/(?P<slug>[a-z0-9-]+)/desk';
		$add  = function ( string $path, string $methods, callable $action ) use ( $base ) {
			register_rest_route(
				Rest_Public::NS,
				$base . $path,
				[
					'methods'             => $methods,
					'callback'            => fn( WP_REST_Request $r ) => self::run( $r, $action ),
					'permission_callback' => '__return_true', // Le lien secret est vérifié dans run().
				]
			);
		};

		$add( '', 'GET', fn( $event, $r ) => true );

		// ── Personnes
		$add(
			'/people',
			'POST',
			function ( $event, $r ) {
				$p = People::create_by_orga( (int) $event['id'], (string) $r['pseudo'], (string) $r['email'], (bool) $r['is_gm'] );
				return is_wp_error( $p ) ? $p : (int) $p->id;
			}
		);

		$add(
			'/people/(?P<person>\d+)',
			'PUT, DELETE',
			function ( $event, $r ) {
				$id = self::url_id( $r, 'person' );
				if ( 'DELETE' === $r->get_method() ) {
					return People::delete_by_orga( (int) $event['id'], $id );
				}
				// Jamais le mail ici : c'est la clé du compte.
				$p = People::update_by_orga( (int) $event['id'], $id, array_intersect_key( (array) $r->get_json_params(), array_flip( [ 'pseudo', 'is_gm' ] ) ) );
				return is_wp_error( $p ) ? $p : (int) $p->id;
			}
		);

		$add(
			'/people/(?P<person>\d+)/reveal',
			'POST',
			function ( $event, $r ) {
				$person = People::get( (int) $event['id'], self::url_id( $r, 'person' ) );
				$email  = $person ? People::public_email( $person->email ) : '';
				if ( '' === $email ) {
					return new WP_Error( 'not_found', 'Cette personne n’a pas de mail.', [ 'status' => 404 ] );
				}
				if ( ! Rest_Public::rate_limit( 'reveal', 60, 'desk' . $event['id'] ) ) {
					return new WP_Error( 'too_many', 'Beaucoup de mails ont été consultés, réessaie dans quelques minutes.', [ 'status' => 429 ] );
				}
				Log::add( (int) $event['id'], Log::orga(), 'email_viewed', (int) $person->id, [ 'person' => $person->pseudo ] );
				$response = new WP_REST_Response( [ 'email' => $email ] );
				$response->header( 'Cache-Control', 'no-store' );
				return $response;
			}
		);

		// Ajout d'un mail à une personne ⚡, ou remplacement demandé explicitement (« replace »), sans jamais montrer l'ancien.
		// Remplacer déconnecte les appareils de l'ancien mail (voir People::update_by_orga).
		$add(
			'/people/(?P<person>\d+)/email',
			'POST',
			function ( $event, $r ) {
				$person = People::get( (int) $event['id'], self::url_id( $r, 'person' ) );
				if ( ! $person ) {
					return new WP_Error( 'not_found', 'Personne introuvable.', [ 'status' => 404 ] );
				}
				if ( '' !== People::public_email( $person->email ) && true !== $r->get_param( 'replace' ) ) {
					return new WP_Error( 'has_email', 'Cette personne a déjà un mail.', [ 'status' => 409 ] );
				}
				if ( '' === trim( (string) $r['email'] ) ) {
					return new WP_Error( 'invalid_identity', 'Indique un mail.', [ 'status' => 400 ] );
				}
				$p = People::update_by_orga( (int) $event['id'], (int) $person->id, [ 'email' => (string) $r['email'] ] );
				return is_wp_error( $p ) ? $p : (int) $p->id;
			}
		);

		// ── Tables
		$add( '/check', 'POST', fn( $event, $r ) => new WP_REST_Response( self::check( $event, $r ) ) );

		$add(
			'/games',
			'POST',
			function ( $event, $r ) {
				$input = (array) $r->get_json_params();
				$who   = (array) $r->get_param( 'gm' );
				if ( empty( $who['id'] ) ) {
					// Nouvelle personne MJ : on ne l'ajoute que si la table peut être créée.
					$data = Games::sanitize_input( $event, $input );
					if ( is_wp_error( $data ) ) {
						return $data;
					}
					$check = self::check( $event, $r );
					if ( $check['conflicts'] ) {
						return new WP_Error( 'conflict', implode( ' ', $check['conflicts'] ), [ 'status' => 409 ] );
					}
				}
				$gm = Rest_Admin::resolve_person( $event, $who, true );
				return is_wp_error( $gm ) ? $gm : Games::create( $event, $gm, $input, self::opts( $r ) );
			}
		);

		$add(
			'/games/(?P<game>\d+)',
			'PUT, DELETE',
			function ( $event, $r ) {
				$id = self::url_id( $r, 'game' );
				if ( 'DELETE' === $r->get_method() ) {
					return Games::cancel( $event, null, $id, [ 'orga' => true ] );
				}
				$opts = self::opts( $r );
				if ( $r->get_param( 'gm' ) ) {
					$gm = Rest_Admin::resolve_person( $event, (array) $r->get_param( 'gm' ), true );
					if ( is_wp_error( $gm ) ) {
						return $gm;
					}
					$opts['gm'] = $gm;
				}
				$ok = Games::update( $event, null, $id, (array) $r->get_json_params(), $opts );
				return is_wp_error( $ok ) ? $ok : $id;
			}
		);

		$add(
			'/games/(?P<game>\d+)/players/(?P<person>\d+)',
			'POST, DELETE',
			function ( $event, $r ) {
				$person = People::get( (int) $event['id'], self::url_id( $r, 'person' ) );
				if ( ! $person ) {
					return new WP_Error( 'not_found', 'Personne introuvable.', [ 'status' => 404 ] );
				}
				$ok = 'DELETE' === $r->get_method()
					? Games::unbook( $event, $person, self::url_id( $r, 'game' ), [ 'orga' => true ] )
					: Games::book( $event, $person, self::url_id( $r, 'game' ), [ 'orga' => true ] );
				return is_wp_error( $ok ) ? $ok : (int) $person->id;
			}
		);
	}

	private static function check( array $event, WP_REST_Request $r ): array {
		$who = (array) $r->get_param( 'gm' );
		$gm  = empty( $who['id'] ) ? null : People::get( (int) $event['id'], (int) $who['id'] );
		return Games::check( $event, $gm, (array) $r->get_json_params(), self::opts( $r ), (int) $r->get_param( 'game' ) );
	}

	private static function opts( WP_REST_Request $r ): array {
		return [
			'orga'  => true,
			'place' => (array) $r->get_param( 'place' ),
		];
	}

	private static function run( WP_REST_Request $r, callable $action ) {
		// Les brouillons sont accessibles : les orgas préparent l'événement avec ce lien.
		$event = Events::get_by_slug( (string) $r['slug'] );
		if ( ! $event || ! Events::check_desk_token( (int) $event['id'], (string) $r->get_header( 'X-Resatable-Desk' ) ) ) {
			return new WP_Error( 'invalid_desk_link', 'Ce lien de gestion n’est plus valide. Demande le nouveau lien aux orgas.', [ 'status' => 403 ] );
		}

		$name       = mb_substr( trim( sanitize_text_field( rawurldecode( (string) $r->get_header( 'X-Resatable-Actor' ) ) ) ), 0, 40 );
		Log::$actor = '' === $name ? 'Gestion' : 'Gestion : ' . $name;
		$result     = $action( $event, $r );
		Log::$actor = '';
		if ( is_wp_error( $result ) || $result instanceof WP_REST_Response ) {
			return $result;
		}

		$has_email = fn( array $p ) => [
			'id'        => $p['id'],
			'pseudo'    => $p['pseudo'],
			'has_email' => '' !== $p['email'],
		];
		$data      = [
			'event'   => [
				'slug'         => $event['slug'],
				'name'         => $event['name'],
				'days'         => $event['days'],
				'spaces'       => $event['spaces'],
				'players_min'  => $event['settings']['players_min'],
				'players_max'  => $event['settings']['players_max'],
				'max_duration' => $event['settings']['max_duration'],
				'default_duration' => $event['settings']['default_duration'],
				'default_min'  => $event['settings']['default_min'],
				'default_max'  => $event['settings']['default_max'],
				'status'       => $event['status'],
				'page_url'     => $event['links']['players'] ?? '',
			],
			'catalog' => Catalog::public() + [ 'universes' => Catalog::universes( (int) $event['id'] ) ],
			'games'   => array_map(
				fn( $g ) => array_merge( $g, [ 'players' => array_map( $has_email, $g['players'] ) ] ),
				Games::admin_list( $event )
			),
			'people'  => array_map(
				fn( $p ) => $has_email( $p ) + [
					'is_gm'    => $p['is_gm'],
					'bookings' => $p['bookings'],
					'gm_games' => $p['gm_games'],
				],
				People::all( (int) $event['id'] )
			),
		];
		if ( is_int( $result ) ) {
			$data['saved'] = $result;
		}
		$response = new WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	private static function url_id( WP_REST_Request $r, string $key ): int {
		return (int) ( $r->get_url_params()[ $key ] ?? 0 );
	}
}
