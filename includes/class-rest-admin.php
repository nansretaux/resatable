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
		add_action( 'rest_api_init', [ self::class, 'board_routes' ] );
		add_action( 'rest_api_init', [ self::class, 'help_routes' ] );
		add_action( 'rest_api_init', [ self::class, 'privacy_routes' ] );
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
			'/admin/events/(?P<id>\d+)/duplicate',
			[
				'args'                => $id,
				'methods'             => 'POST',
				'callback'            => fn( WP_REST_Request $r ) => self::respond( Events::duplicate( (int) $r['id'] ), 201 ),
				'permission_callback' => $perm,
			]
		);

		register_rest_route(
			self::NS,
			'/admin/events/(?P<id>\d+)/page',
			[
				'args'                => $id,
				'methods'             => 'POST',
				'callback'            => fn( WP_REST_Request $r ) => self::respond(
					current_user_can( 'publish_pages' )
						? Events::create_page( (int) $r['id'] )
						: new WP_Error( 'forbidden', 'Ton compte ne peut pas créer de page.', [ 'status' => 403 ] )
				),
				'permission_callback' => $perm,
			]
		);

		register_rest_route(
			self::NS,
			'/admin/events/(?P<id>\d+)/token',
			[
				'args'                => $id,
				'methods'             => 'POST',
				'callback'            => fn( WP_REST_Request $r ) => self::respond( Events::regenerate_token( (int) $r['id'], 'desk' === $r['which'] ? 'desk_token' : 'gm_token' ) ),
				'permission_callback' => $perm,
			]
		);

		register_rest_route(
			self::NS,
			'/admin/events/(?P<id>\d+)/people',
			[
				'args'                => $id,
				'methods'             => 'DELETE',
				'callback'            => fn( WP_REST_Request $r ) => self::respond( Events::clear_people( (int) $r['id'] ) ),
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
	 * Routes du tableau de bord des orgas : tables, inscriptions, personnes.
	 */
	public static function board_routes(): void {
		$perm = [ self::class, 'can_manage' ];
		$base = '/admin/events/(?P<id>\d+)';
		$add  = function ( string $path, string $methods, callable $callback ) use ( $perm, $base ) {
			register_rest_route(
				self::NS,
				$base . $path,
				[
					'methods'             => $methods,
					'callback'            => $callback,
					'permission_callback' => $perm,
				]
			);
		};

		$add( '/board', 'GET', fn( WP_REST_Request $r ) => self::with_event( $r, fn( $e ) => true ) );

		// Mail de test envoyé à l'orga connecté·e, pour vérifier que les mails partent bien.
		$add(
			'/test-mail',
			'POST',
			function ( WP_REST_Request $r ) {
				$event = Events::get( self::url_id( $r, 'id' ) );
				if ( ! $event ) {
					return new WP_Error( 'not_found', 'Événement introuvable.', [ 'status' => 404 ] );
				}
				$to = wp_get_current_user()->user_email;
				$ok = Mailer::send(
					$event,
					$to,
					'Mail de test RésaTable',
					'Les mails fonctionnent !',
					'<p>Si tu lis ce message, les mails de RésaTable partent bien. Pense à vérifier qu’il n’est pas arrivé dans les indésirables.</p>',
					$event['links']['players'] ?? home_url( '/' ),
					'Voir la page de réservation'
				);
				return $ok
					? new WP_REST_Response( [ 'sent' => $to ] )
					: new WP_Error( 'mail_failed', 'Le mail n’a pas pu partir. Vérifie la configuration des mails du site (un plugin SMTP est souvent nécessaire).', [ 'status' => 500 ] );
			}
		);

		$add(
			'/games',
			'POST',
			fn( WP_REST_Request $r ) => self::with_event(
				$r,
				function ( $event ) use ( $r ) {
					$gm = self::resolve_person( $event, (array) $r->get_param( 'gm' ), true );
					return is_wp_error( $gm ) ? $gm : Games::create( $event, $gm, (array) $r->get_json_params(), self::opts( $r ) );
				}
			)
		);

		$add(
			'/games/(?P<game>\d+)',
			'PUT, DELETE',
			fn( WP_REST_Request $r ) => self::with_event(
				$r,
				function ( $event ) use ( $r ) {
					if ( 'DELETE' === $r->get_method() ) {
						return Games::cancel( $event, null, self::url_id( $r, 'game' ), [ 'orga' => true ] );
					}
					$opts = self::opts( $r );
					if ( $r->get_param( 'gm' ) ) {
						$gm = self::resolve_person( $event, (array) $r->get_param( 'gm' ), true );
						if ( is_wp_error( $gm ) ) {
							return $gm;
						}
						$opts['gm'] = $gm;
					}
					$ok = Games::update( $event, null, self::url_id( $r, 'game' ), (array) $r->get_json_params(), $opts );
					return is_wp_error( $ok ) ? $ok : self::url_id( $r, 'game' );
				}
			)
		);

		$add(
			'/games/(?P<game>\d+)/players',
			'POST',
			fn( WP_REST_Request $r ) => self::with_event(
				$r,
				function ( $event ) use ( $r ) {
					$person = self::resolve_person( $event, (array) $r->get_json_params(), false );
					return is_wp_error( $person ) ? $person : Games::book( $event, $person, self::url_id( $r, 'game' ), [ 'orga' => true ] );
				}
			)
		);

		$add(
			'/games/(?P<game>\d+)/players/(?P<person>\d+)',
			'DELETE',
			fn( WP_REST_Request $r ) => self::with_event(
				$r,
				function ( $event ) use ( $r ) {
					$person = People::get( (int) $event['id'], self::url_id( $r, 'person' ) );
					return $person
						? Games::unbook( $event, $person, self::url_id( $r, 'game' ), [ 'orga' => true ] )
						: new WP_Error( 'not_found', 'Personne introuvable.', [ 'status' => 404 ] );
				}
			)
		);

		$add(
			'/people',
			'POST',
			fn( WP_REST_Request $r ) => self::with_event(
				$r,
				function ( $event ) use ( $r ) {
					$p = People::create_by_orga( (int) $event['id'], (string) $r['pseudo'], (string) $r['email'], (bool) $r['is_gm'] );
					return is_wp_error( $p ) ? $p : (int) $p->id;
				}
			)
		);

		$add(
			'/people/(?P<person>\d+)',
			'PUT, DELETE',
			fn( WP_REST_Request $r ) => self::with_event(
				$r,
				function ( $event ) use ( $r ) {
					if ( 'DELETE' === $r->get_method() ) {
						return People::delete_by_orga( (int) $event['id'], self::url_id( $r, 'person' ) );
					}
					$p = People::update_by_orga( (int) $event['id'], self::url_id( $r, 'person' ), (array) $r->get_json_params() );
					return is_wp_error( $p ) ? $p : (int) $p->id;
				}
			)
		);
	}

	/**
	 * Page « Aide / FAQ » : textes, FAQ et listes de tags (thèmes, triggers warnings, outils de sécurité).
	 */
	public static function help_routes(): void {
		$perm  = [ self::class, 'can_manage' ];
		$reply = fn() => new WP_REST_Response(
			[
				'help'    => Help::get(),
				'catalog' => Catalog::public(),
			]
		);
		register_rest_route(
			self::NS,
			'/admin/help',
			[
				[
					'methods'             => 'GET',
					'callback'            => $reply,
					'permission_callback' => $perm,
				],
				[
					'methods'             => 'PUT',
					'callback'            => function ( WP_REST_Request $r ) use ( $reply ) {
						Help::save( (array) $r->get_param( 'help' ) );
						Catalog::save( (array) $r->get_param( 'catalog' ) );
						return $reply();
					},
					'permission_callback' => $perm,
				],
			]
		);
		register_rest_route(
			self::NS,
			'/admin/help/reset',
			[
				'methods'             => 'POST',
				'callback'            => function () use ( $reply ) {
					Help::reset();
					Catalog::reset();
					return $reply();
				},
				'permission_callback' => $perm,
			]
		);
	}

	/**
	 * Page « Politique de confidentialité ».
	 */
	public static function privacy_routes(): void {
		$perm = [ self::class, 'can_manage' ];
		register_rest_route(
			self::NS,
			'/admin/privacy',
			[
				[
					'methods'             => 'GET',
					'callback'            => fn() => new WP_REST_Response( Privacy::get() ),
					'permission_callback' => $perm,
				],
				[
					'methods'             => 'PUT',
					'callback'            => fn( WP_REST_Request $r ) => new WP_REST_Response( Privacy::save( (array) $r->get_param( 'parts' ) ) ),
					'permission_callback' => $perm,
				],
			]
		);
		register_rest_route(
			self::NS,
			'/admin/privacy/reset',
			[
				'methods'             => 'POST',
				'callback'            => fn() => new WP_REST_Response( Privacy::reset() ),
				'permission_callback' => $perm,
			]
		);
	}

	/** Identifiant lu dans l'adresse (le corps de la requête peut contenir un autre « id »). */
	private static function url_id( WP_REST_Request $r, string $key ): int {
		return (int) ( $r->get_url_params()[ $key ] ?? 0 );
	}

	private static function opts( WP_REST_Request $r ): array {
		return [
			'orga'  => true,
			'place' => (array) $r->get_param( 'place' ),
		];
	}

	/**
	 * MJ ou joueureuse désigné·e par les orgas : { id } d'une personne existante, ou { pseudo, email } pour l'ajouter.
	 *
	 * @return object|WP_Error
	 */
	public static function resolve_person( array $event, array $who, bool $as_gm ) {
		if ( ! empty( $who['id'] ) ) {
			$person = People::get( (int) $event['id'], (int) $who['id'] );
			return $person ? $person : new WP_Error( 'not_found', 'Personne introuvable.', [ 'status' => 404 ] );
		}
		if ( empty( $who['pseudo'] ) ) {
			return new WP_Error( 'missing_person', $as_gm ? 'Choisis le ou la MJ de la table.' : 'Choisis la personne à inscrire.', [ 'status' => 400 ] );
		}
		return People::create_by_orga( (int) $event['id'], (string) $who['pseudo'], (string) ( $who['email'] ?? '' ), $as_gm );
	}

	/**
	 * Exécute l'action puis renvoie le tableau de bord à jour (avec « saved » = identifiant créé ou modifié).
	 */
	private static function with_event( WP_REST_Request $r, callable $action ) {
		$event = Events::get( self::url_id( $r, 'id' ) );
		if ( ! $event ) {
			return new WP_Error( 'not_found', 'Événement introuvable.', [ 'status' => 404 ] );
		}
		$result = $action( $event );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$board = self::board( $event );
		if ( is_int( $result ) ) {
			$board['saved'] = $result;
		}
		return new WP_REST_Response( $board );
	}

	private static function board( array $event ): array {
		return [
			'event'   => $event,
			'games'   => Games::admin_list( $event ),
			'people'  => People::all( (int) $event['id'] ),
			'catalog' => Catalog::public() + [ 'universes' => Catalog::universes( (int) $event['id'] ) ],
			'log'     => Log::recent( (int) $event['id'], 50 ),
		];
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
