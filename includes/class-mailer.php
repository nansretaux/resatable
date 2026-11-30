<?php
/**
 * Mails : confirmations, informations (annulation, modification) et rappels.
 * Personne ne reçoit de mail pour une action qu'iel vient de faire soi-même, sauf la confirmation de ses propres inscriptions et tables.
 *
 * @package Resatable
 */

namespace Resatable;

defined( 'ABSPATH' ) || exit;

class Mailer {

	const REMINDERS = [
		'7d'  => 7 * 24 * 60,
		'24h' => 24 * 60,
		'2h'  => 2 * 60,
	];

	public static function init(): void {
		add_action( 'resatable_person_added', [ self::class, 'on_person_added' ] );
		add_action( 'resatable_game_created', [ self::class, 'on_game_created' ], 10, 3 );
		add_action( 'resatable_game_moved', [ self::class, 'on_game_moved' ], 10, 4 );
		add_action( 'resatable_game_cancelled', [ self::class, 'on_game_cancelled' ], 10, 3 );
		add_action( 'resatable_booking_created', [ self::class, 'on_booking_created' ], 10, 4 );
		add_action( 'resatable_booking_cancelled', [ self::class, 'on_booking_cancelled' ], 10, 4 );
	}

	// ─── Connexion ────────────────────────────────────────────────────────────

	/** Mail de connexion : lien à usage unique + code à 4 chiffres. */
	public static function send_login( array $event, string $email, string $pseudo, string $token, string $code, bool $new ): bool {
		$intro = $new
			? 'Plus qu’une étape : clique sur le bouton pour valider ton inscription et commencer à réserver.'
			: 'Clique sur le bouton pour te connecter et retrouver tes tables.';
		return self::send(
			$event,
			$email,
			$new ? 'Valide ton inscription' : 'Ton lien de connexion',
			$new ? 'Valide ton inscription' : 'Connecte-toi',
			'<p>' . esc_html( sprintf( 'Bonjour %s,', $pseudo ) ) . '</p><p>' . esc_html( $intro ) . '</p>'
				. '<p>Tu as demandé ce mail sur un autre appareil ? Tape plutôt ce code dans la fenêtre restée ouverte (valable 15 minutes) :</p>'
				. '<p style="font-size:32px;font-weight:bold;letter-spacing:.3em;margin:12px 0">' . esc_html( $code ) . '</p>'
				. '<p>Le lien marche une seule fois, pendant 24 heures. Ne transfère pas ce mail et ne donne ce code à personne. Si tu n’as rien demandé, ignore ce message.</p>',
			self::page_url( $event ) . '#connexion=' . $token,
			$new ? 'Valider mon inscription' : 'Me connecter'
		);
	}

	/** Personne ajoutée par les orgas ou l'accueil avec un mail (ou qui vient d'en donner un). */
	public static function on_person_added( object $person ): void {
		$event = Events::get( (int) $person->event_id );
		if ( ! $event || '' === People::public_email( $person->email ) ) {
			return;
		}
		self::send(
			$event,
			$person->email,
			sprintf( 'Ton espace pour %s', $event['name'] ),
			'Ton espace est prêt !',
			'<p>' . esc_html( sprintf( 'Bonjour %s,', $person->pseudo ) ) . '</p>'
				. '<p>Les orgas ont créé ton espace de réservation. Tu peux maintenant réserver et modifier tes tables toi-même, depuis ton téléphone.</p>'
				. '<p>Le bouton te connecte directement (une seule fois, pendant 24 heures). Ensuite, il te suffira de taper ton mail sur la page de réservation.</p>',
			self::page_url( $event ) . '#connexion=' . Logins::link_token( (int) $event['id'], $person ),
			'Ouvrir mon espace'
		);
	}

	// ─── Réactions aux actions ────────────────────────────────────────────────

	public static function on_game_created( int $game_id, array $event, bool $orga ): void {
		$game = self::load_game( $game_id );
		if ( ! $game ) {
			return;
		}
		$intro = $orga
			? 'Les orgas ont créé une table pour toi. La voici :'
			: 'Ta table est bien enregistrée. Voici le récapitulatif :';
		self::send(
			$event,
			$game->gm_email,
			sprintf( 'Ta table « %s » est créée', $game->title ),
			sprintf( 'Ta table « %s » est créée !', $game->title ),
			'<p>' . esc_html( sprintf( 'Bonjour %s,', $game->gm_pseudo ) ) . '</p><p>' . esc_html( $intro ) . '</p>' . self::details( $event, $game )
				. '<p>Tu peux la modifier ou l’annuler depuis la page de réservation, section « Mes tables comme MJ ».</p>',
			self::game_url( $event, $game_id )
		);
	}

	/**
	 * @param object $before Table avant la modification.
	 */
	public static function on_game_moved( object $before, int $game_id, array $event, bool $orga ): void {
		$game = self::load_game( $game_id );
		if ( ! $game ) {
			return;
		}
		$old = self::when( $event, $before->starts_at, (int) $before->duration_min );
		$new = self::when( $event, $game->starts_at, (int) $game->duration_min );

		$change = '<p><strong>Avant :</strong> ' . esc_html( $old . ' · ' . self::space_label( (int) $before->space_id, (int) $before->spot ) ) . '<br>'
			. '<strong>Maintenant :</strong> ' . esc_html( $new . ' · ' . self::space_label( (int) $game->space_id, (int) $game->spot ) ) . '</p>';

		foreach ( $game->players as $player ) {
			self::send(
				$event,
				$player->email,
				sprintf( 'Changement pour « %s »', $game->title ),
				sprintf( '« %s » a changé', $game->title ),
				'<p>' . esc_html( sprintf( 'Bonjour %s,', $player->pseudo ) ) . '</p>'
					. '<p>L’horaire ou l’emplacement de la table à laquelle tu es inscrit·e a changé.</p>' . $change
					. '<p>Si ça ne te convient plus, tu peux annuler ton inscription depuis la page de réservation.</p>',
				self::game_url( $event, $game_id )
			);
		}
		if ( $orga ) {
			self::send(
				$event,
				$game->gm_email,
				sprintf( 'Ta table « %s » a été déplacée', $game->title ),
				sprintf( 'Ta table « %s » a été déplacée', $game->title ),
				'<p>' . esc_html( sprintf( 'Bonjour %s,', $game->gm_pseudo ) ) . '</p><p>Les orgas ont modifié ta table.</p>' . $change,
				self::game_url( $event, $game_id )
			);
		}
	}

	public static function on_game_cancelled( object $game_row, array $event, bool $orga ): void {
		$game = self::load_game( (int) $game_row->id );
		if ( ! $game ) {
			return;
		}
		$when = self::when( $event, $game->starts_at, (int) $game->duration_min );
		foreach ( $game->players as $player ) {
			self::send(
				$event,
				$player->email,
				sprintf( '« %s » est annulée', $game->title ),
				sprintf( '« %s » est annulée', $game->title ),
				'<p>' . esc_html( sprintf( 'Bonjour %s,', $player->pseudo ) ) . '</p>'
					. '<p>' . esc_html( sprintf( 'La table « %s » (%s) à laquelle tu étais inscrit·e est annulée. Désolé·es !', $game->title, $when ) ) . '</p>'
					. '<p>Il reste peut-être de la place à d’autres tables sur le même créneau.</p>',
				self::page_url( $event ),
				'Voir les autres tables'
			);
		}
		if ( $orga ) {
			self::send(
				$event,
				$game->gm_email,
				sprintf( 'Ta table « %s » est annulée', $game->title ),
				sprintf( 'Ta table « %s » est annulée', $game->title ),
				'<p>' . esc_html( sprintf( 'Bonjour %s,', $game->gm_pseudo ) ) . '</p>'
					. '<p>' . esc_html( sprintf( 'Les orgas ont annulé ta table « %s » (%s). Contacte-les si tu as une question.', $game->title, $when ) ) . '</p>',
				self::page_url( $event ),
				'Voir la page de réservation'
			);
		}
	}

	public static function on_booking_created( object $game_row, object $person, array $event, bool $orga ): void {
		$game = self::load_game( (int) $game_row->id );
		if ( ! $game ) {
			return;
		}
		$intro = $orga ? 'Les orgas t’ont inscrit·e à cette table :' : 'Ton inscription est confirmée :';
		self::send(
			$event,
			$person->email,
			sprintf( 'Inscription à « %s »', $game->title ),
			sprintf( 'Tu es inscrit·e à « %s » !', $game->title ),
			'<p>' . esc_html( sprintf( 'Bonjour %s,', $person->pseudo ) ) . '</p><p>' . esc_html( $intro ) . '</p>' . self::details( $event, $game )
				. '<p>Un empêchement ? Annule ton inscription depuis la page de réservation pour libérer ta place.</p>',
			self::game_url( $event, (int) $game->id )
		);
	}

	public static function on_booking_cancelled( object $game_row, object $person, array $event, bool $orga ): void {
		$game = self::load_game( (int) $game_row->id );
		if ( ! $game ) {
			return;
		}
		$left = count( $game->players );
		self::send(
			$event,
			$game->gm_email,
			sprintf( 'Désinscription de « %s »', $game->title ),
			sprintf( '%s s’est désinscrit·e', $person->pseudo ),
			'<p>' . esc_html( sprintf( 'Bonjour %s,', $game->gm_pseudo ) ) . '</p>'
				. '<p>' . esc_html(
					sprintf(
						'%s %s de ta table « %s ». Il y a maintenant %d inscrit·e%s sur %d places.',
						$person->pseudo,
						$orga ? 'a été désinscrit·e par les orgas' : 's’est désinscrit·e',
						$game->title,
						$left,
						$left > 1 ? 's' : '',
						(int) $game->players_max
					)
				) . '</p>',
			self::game_url( $event, (int) $game->id )
		);
		if ( $orga ) {
			self::send(
				$event,
				$person->email,
				sprintf( 'Inscription annulée : « %s »', $game->title ),
				'Ton inscription est annulée',
				'<p>' . esc_html( sprintf( 'Bonjour %s,', $person->pseudo ) ) . '</p>'
					. '<p>' . esc_html( sprintf( 'Les orgas ont annulé ton inscription à « %s ». Contacte-les si tu as une question.', $game->title ) ) . '</p>',
				self::page_url( $event ),
				'Voir les tables'
			);
		}
	}

	// ─── Rappels ──────────────────────────────────────────────────────────────

	/**
	 * Envoie les rappels dus (lancé toutes les 15 minutes). Une personne qui a plusieurs tables
	 * dans la même fenêtre reçoit un seul mail récapitulatif.
	 *
	 * @return int Nombre de mails envoyés.
	 */
	public static function send_reminders( ?string $now = null, int $only_event = 0 ): int {
		global $wpdb;
		$now   = $now ? $now : Schedule::now();
		$sent  = 0;
		$table = Events::table( 'events' );

		foreach ( $wpdb->get_col( "SELECT id FROM {$table} WHERE status IN ('gm_open','open','closed') AND purged_at IS NULL" ) as $event_id ) {
			if ( $only_event && (int) $event_id !== $only_event ) {
				continue;
			}
			$event = Events::get( (int) $event_id );
			$s     = $event['settings'];

			foreach ( self::REMINDERS as $kind => $offset ) {
				$for_gm      = in_array( $kind, $s['reminders_gm'], true );
				$for_players = in_array( $kind, $s['reminders_players'], true );
				if ( ! $for_gm && ! $for_players ) {
					continue;
				}
				// Fenêtre d'envoi : à partir de « début − délai », pendant un quart du délai (1 h minimum),
				// pour ne pas envoyer un rappel « 1 semaine avant » la veille.
				$grace = max( 60, (int) ( $offset / 4 ) );
				$from  = Schedule::add_minutes( $now, $offset - $grace );
				$to    = Schedule::add_minutes( $now, $offset );
				$ids   = $wpdb->get_col(
					$wpdb->prepare(
						'SELECT id FROM ' . Events::table( 'games' ) . " WHERE event_id = %d AND status = 'active' AND starts_at > %s AND starts_at <= %s ORDER BY starts_at",
						$event['id'],
						$from,
						$to
					)
				);

				$queue = []; // person_id => [ 'person' => …, 'gm' => [games], 'player' => [games] ]
				foreach ( $ids as $id ) {
					$game = self::load_game( (int) $id );
					if ( ! $game || $game->starts_at <= $now ) {
						continue;
					}
					if ( $for_gm && self::claim( (int) $id, (int) $game->gm_id, 'gm_' . $kind ) ) {
						$queue[ (int) $game->gm_id ]['person'] = (object) [ 'pseudo' => $game->gm_pseudo, 'email' => $game->gm_email ];
						$queue[ (int) $game->gm_id ]['gm'][]   = $game;
					}
					if ( $for_players ) {
						foreach ( $game->players as $player ) {
							if ( self::claim( (int) $id, (int) $player->id, 'player_' . $kind ) ) {
								$queue[ (int) $player->id ]['person']   = $player;
								$queue[ (int) $player->id ]['player'][] = $game;
							}
						}
					}
				}

				foreach ( $queue as $item ) {
					$sent += self::send_reminder( $event, $kind, $item ) ? 1 : 0;
				}
			}
		}
		return $sent;
	}

	/** Réserve l'envoi d'un rappel (une seule fois par table, personne et type). */
	private static function claim( int $game_id, int $person_id, string $kind ): bool {
		global $wpdb;
		return 1 === (int) $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO ' . Events::table( 'sent' ) . ' (game_id, person_id, kind, sent_at) VALUES (%d, %d, %s, %s)',
				$game_id,
				$person_id,
				$kind,
				current_time( 'mysql' )
			)
		);
	}

	private static function send_reminder( array $event, string $kind, array $item ): bool {
		$labels = [
			'7d'  => 'dans une semaine',
			'24h' => 'demain',
			'2h'  => 'dans 2 heures',
		];
		$person = $item['person'];
		$html   = '<p>' . esc_html( sprintf( 'Bonjour %s,', $person->pseudo ) ) . '</p>';
		$count  = 0;

		foreach ( $item['gm'] ?? [] as $game ) {
			$players = $game->players ? implode( ', ', wp_list_pluck( $game->players, 'pseudo' ) ) : 'personne pour l’instant';
			$html   .= '<p>' . esc_html( sprintf( 'Tu mènes « %s » %s.', $game->title, $labels[ $kind ] ) ) . '</p>'
				. self::details( $event, $game )
				. '<p>' . esc_html( sprintf( 'Inscrit·es (%d/%d) : %s.', count( $game->players ), (int) $game->players_max, $players ) ) . '</p>';
			++$count;
		}
		foreach ( $item['player'] ?? [] as $game ) {
			$html .= '<p>' . esc_html( sprintf( 'Tu joues à « %s » %s.', $game->title, $labels[ $kind ] ) ) . '</p>' . self::details( $event, $game );
			++$count;
		}
		$html .= '<p>Un empêchement ? Préviens en annulant depuis la page de réservation.</p>';

		$first = ( $item['gm'] ?? $item['player'] )[0];
		return self::send(
			$event,
			$person->email,
			$count > 1 ? sprintf( 'Rappel : tes %d tables %s', $count, $labels[ $kind ] ) : sprintf( 'Rappel : « %s » %s', $first->title, $labels[ $kind ] ),
			'C’est bientôt !',
			$html,
			$count > 1 ? self::page_url( $event ) : self::game_url( $event, (int) $first->id )
		);
	}

	// ─── Mise en forme et envoi ──────────────────────────────────────────────

	/**
	 * Table avec son MJ, son espace et ses inscrit·es (mails compris).
	 */
	private static function load_game( int $id ): ?object {
		global $wpdb;
		$game = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT g.*, p.pseudo AS gm_pseudo, p.email AS gm_email, s.name AS space_name, s.location AS space_location
				FROM ' . Events::table( 'games' ) . ' g
				LEFT JOIN ' . Events::table( 'people' ) . ' p ON p.id = g.gm_id
				LEFT JOIN ' . Events::table( 'spaces' ) . ' s ON s.id = g.space_id
				WHERE g.id = %d',
				$id
			)
		);
		if ( ! $game ) {
			return null;
		}
		$game->players = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.id, p.pseudo, p.email FROM ' . Events::table( 'bookings' ) . ' b
				INNER JOIN ' . Events::table( 'people' ) . ' p ON p.id = b.person_id
				WHERE b.game_id = %d ORDER BY b.id',
				$id
			)
		);
		return $game;
	}

	private static function space_label( int $space_id, int $spot ): string {
		global $wpdb;
		$name = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . Events::table( 'spaces' ) . ' WHERE id = %d', $space_id ) );
		return sprintf( '%s, table n°%d', $name, $spot );
	}

	/** « samedi 5 décembre, 14h–18h » */
	public static function when( array $event, string $starts_at, int $duration ): string {
		$tz    = wp_timezone();
		$start = new \DateTimeImmutable( $starts_at, $tz );
		$end   = $start->modify( "+{$duration} minutes" );
		$w     = Schedule::window_for( $event['days'], $start->format( 'Y-m-d H:i:s' ) );
		$day   = new \DateTimeImmutable( ( $w ? $w['date'] : $start->format( 'Y-m-d' ) ) . ' 12:00', $tz );
		$h     = fn( \DateTimeImmutable $d ) => (int) $d->format( 'G' ) . 'h' . ( '00' === $d->format( 'i' ) ? '' : $d->format( 'i' ) );
		return wp_date( 'l j F', $day->getTimestamp() ) . ', ' . $h( $start ) . '–' . $h( $end );
	}

	private static function details( array $event, object $game ): string {
		$catalog = Catalog::get();
		$labels  = fn( $json, $list ) => implode(
			', ',
			array_map( fn( $id ) => is_array( $list[ $id ] ?? null ) ? $list[ $id ][0] : ( $list[ $id ] ?? $id ), json_decode( (string) $json, true ) ?: [] )
		);
		$rows = [
			'Quand'  => self::when( $event, $game->starts_at, (int) $game->duration_min ),
			'Où'     => sprintf( '%s, table n°%d', $game->space_name, $game->spot ) . ( $game->space_location ? ' (' . $game->space_location . ')' : '' ),
			'MJ'     => $game->gm_pseudo,
			'Univers' => $game->universe,
			'Triggers warnings' => $labels( $game->triggers, $catalog['triggers'] ),
			'Outils de sécurité' => $labels( $game->safety_tools, $catalog['safety'] ),
		];
		$html = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;margin:16px 0;background:#26262c;border-radius:10px">';
		foreach ( array_filter( $rows ) as $label => $value ) {
			$html .= '<tr><td style="padding:8px 14px;color:#b3b3b8;font-size:13px;width:140px;vertical-align:top">' . esc_html( $label ) . '</td>'
				. '<td style="padding:8px 14px;color:#ffffff;font-size:15px">' . esc_html( $value ) . '</td></tr>';
		}
		return $html . '</table>';
	}

	private static function page_url( array $event ): string {
		return $event['links']['players'] ?? home_url( '/' );
	}

	private static function game_url( array $event, int $game_id ): string {
		return self::page_url( $event ) . '#table-' . $game_id;
	}

	/**
	 * Envoie un mail sobre : fond sombre, titres et texte en blanc, bouton blanc.
	 * Les couleurs de l'événement ne sont pas reprises : elles rendent mal selon les messageries.
	 */
	public static function send( array $event, string $to, string $subject, string $title, string $body_html, string $cta_url = '', string $cta_label = 'Voir la table' ): bool {
		if ( '' === $to || ! is_email( $to ) || '' === People::public_email( $to ) || str_ends_with( $to, '.invalid' ) ) {
			return false; // Personne sans mail (inscrite sur place) ou données supprimées.
		}

		$button  = $cta_url
			? '<p style="margin:24px 0"><a href="' . esc_url( $cta_url ) . '" style="display:inline-block;padding:12px 22px;border-radius:999px;background:#ffffff;color:#121214;text-decoration:none;font-weight:bold">' . esc_html( $cta_label ) . '</a></p>'
			: '';
		$contact = $event['settings']['contact_email'];

		$html = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="color-scheme" content="dark"></head>'
			. '<body style="margin:0;padding:0;background:#121214">'
			. '<div style="max-width:560px;margin:0 auto;padding:28px 20px;font-family:Roboto,Helvetica,Arial,sans-serif;color:#ffffff;font-size:15px;line-height:1.55">'
			. '<p style="margin:0 0 6px;color:#b3b3b8;font-size:13px;font-weight:bold;text-transform:uppercase;letter-spacing:.04em">' . esc_html( $event['name'] ) . '</p>'
			. '<h1 style="margin:0 0 18px;color:#ffffff;font-size:24px;line-height:1.25">' . esc_html( $title ) . '</h1>'
			. '<div style="color:#ffffff">' . $body_html . '</div>'
			. $button
			. '<p style="margin-top:32px;padding-top:16px;border-top:1px solid #34343c;color:#b3b3b8;font-size:12px">'
			. 'Tu reçois ce mail parce que cette adresse a été donnée pour la réservation des tables de ' . esc_html( $event['name'] ) . '.'
			. ( $contact ? ' Une question ? Réponds simplement à ce mail.' : '' )
			. '</p></div></body></html>';

		$headers = [
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . self::from_header( $event['name'] ),
		];
		if ( $contact ) {
			$headers[] = 'Reply-To: ' . $contact;
		}

		/** Permet aux autres assos d'adapter le mail (objet, contenu, en-têtes). */
		$mail = apply_filters( 'resatable_mail', compact( 'to', 'subject', 'html', 'headers' ), $event );
		return (bool) wp_mail( $mail['to'], $mail['subject'], $mail['html'], $mail['headers'] );
	}

	/** Expéditeur : le nom de l'événement, avec l'adresse d'envoi habituelle du site (meilleure délivrabilité). */
	private static function from_header( string $name ): string {
		$domain = wp_parse_url( home_url(), PHP_URL_HOST );
		$domain = preg_replace( '/^www\./', '', (string) $domain );
		$from   = apply_filters( 'wp_mail_from', 'wordpress@' . $domain );
		return sprintf( '"%s" <%s>', str_replace( '"', '', $name ), $from );
	}
}
