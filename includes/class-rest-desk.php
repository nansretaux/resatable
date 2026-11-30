<?php
/**
 * Inscription Rapide ⚡ : routes du lien secret donné aux bénévoles du point accueil (sans compte WordPress).
 * Permet d'ajouter une personne (mail facultatif) et de gérer les inscriptions de tout le monde.
 * Les mails des participant·es ne sont jamais renvoyés, seulement « a un mail / n'en a pas ».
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

		$add(
			'/people',
			'POST',
			function ( $event, $r ) {
				$p = People::create_by_orga( (int) $event['id'], (string) $r['pseudo'], (string) $r['email'], false );
				return is_wp_error( $p ) ? $p : (int) $p->id;
			}
		);

		// Ajout d'un mail à une personne ⚡ (jamais de remplacement : le mail est la clé du compte).
		$add(
			'/people/(?P<person>\d+)/email',
			'POST',
			function ( $event, $r ) {
				$person = People::get( (int) $event['id'], self::url_id( $r, 'person' ) );
				if ( ! $person ) {
					return new WP_Error( 'not_found', 'Personne introuvable.', [ 'status' => 404 ] );
				}
				if ( '' !== People::public_email( $person->email ) ) {
					return new WP_Error( 'has_email', 'Cette personne a déjà un mail. Les orgas peuvent le changer dans l’administration.', [ 'status' => 409 ] );
				}
				if ( '' === trim( (string) $r['email'] ) ) {
					return new WP_Error( 'invalid_identity', 'Indique un mail.', [ 'status' => 400 ] );
				}
				$p = People::update_by_orga( (int) $event['id'], (int) $person->id, [ 'email' => (string) $r['email'] ] );
				return is_wp_error( $p ) ? $p : (int) $p->id;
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

	private static function run( WP_REST_Request $r, callable $action ) {
		$event = Rest_Public::event( $r );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		if ( ! Events::check_desk_token( (int) $event['id'], (string) $r->get_header( 'X-Resatable-Desk' ) ) ) {
			return new WP_Error( 'invalid_desk_link', 'Ce lien d’Inscription Rapide n’est plus valide. Demande le nouveau lien aux orgas.', [ 'status' => 403 ] );
		}

		Log::$actor = 'Inscription Rapide';
		$result     = $action( $event, $r );
		Log::$actor = '';
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$data = [
			'event'   => [
				'slug'         => $event['slug'],
				'name'         => $event['name'],
				'location'     => $event['location'],
				'location_url' => $event['settings']['location_url'],
				'days'         => $event['days'],
			],
			'catalog' => Catalog::public(),
			'games'   => Games::public_list( $event ),
			'people'  => array_map(
				fn( $p ) => [
					'id'        => $p['id'],
					'pseudo'    => $p['pseudo'],
					'has_email' => '' !== $p['email'],
					'bookings'  => $p['bookings'],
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
