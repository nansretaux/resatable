<?php
/**
 * Page « Aide / FAQ » : textes d'introduction (triggers warnings, outils de sécurité), questions fréquentes,
 * formulaire de contact. Modifiable par les orgas, commune à tous les événements du site.
 *
 * @package Resatable
 */

namespace Resatable;

use WP_Error;

defined( 'ABSPATH' ) || exit;

class Help {

	const OPTION = 'resatable_help';

	public static function defaults(): array {
		return [
			'tw_intro'        => 'Les triggers warnings (avertissements de contenu) signalent les sujets sensibles qui peuvent apparaître pendant une partie. Ils te permettent de choisir ta table en connaissance de cause et d’en parler avec le ou la MJ avant de jouer. Ce n’est pas un jugement sur le contenu : chacun·e a ses propres limites.',
			'safety_intro'    => 'Les outils de sécurité émotionnelle aident la table à passer un bon moment ensemble. Ils permettent de signaler, sans avoir à se justifier, qu’un sujet met mal à l’aise, et d’ajuster la partie. Chaque MJ indique sur sa table ceux qu’iel utilise.',
			'faq'             => [
				[
					'q' => 'Comment m’inscrire à une table ?',
					'a' => 'Identifie-toi avec ton mail (la première fois, un mail de vérification t’est envoyé), ouvre une table dans « Toutes les tables » puis clique sur « S’inscrire ». Tu reçois un mail de confirmation.',
				],
				[
					'q' => 'Comment annuler mon inscription ?',
					'a' => 'Ouvre la table dans « Mes tables », clique sur la petite flèche à côté de « Inscrit·e » puis sur « Annuler mon inscription ». Pense à le faire dès que possible pour libérer ta place.',
				],
				[
					'q' => 'Comment retrouver mes tables sur un autre appareil ?',
					'a' => 'Identifie-toi avec le même mail : tu retrouves tes inscriptions et tes favoris.',
				],
				[
					'q' => 'Une table est « complète en ligne », que faire ?',
					'a' => 'Des places sont gardées pour les personnes qui arrivent sur place. Passe voir les orgas le jour J !',
				],
				[
					'q' => 'Je suis MJ, comment proposer une table ?',
					'a' => 'Utilise le lien MJ donné par les orgas, identifie-toi puis clique sur « Créer ma table ». RésaTable te trouve un espace et une table libres à l’horaire choisi.',
				],
			],
			'contact_enabled' => true,
			// {jours} : délai de suppression des mails de l'événement. {contact} : mail de contact des orgas.
			'privacy'         => [
				[
					'q' => 'Qui sommes-nous ?',
					'a' => 'Les orgas de l’événement. Tu peux nous écrire à {contact}.',
				],
				[
					'q' => 'Ce que nous enregistrons',
					'a' => 'Ton mail, ton pseudo, les tables que tu mènes, celles où tu es inscrit·e et tes favoris.',
				],
				[
					'q' => 'Pourquoi',
					'a' => 'Pour t’identifier et t’envoyer les infos sur tes tables (confirmations, changements, rappels). Les orgas peuvent voir ton mail pour te contacter au sujet d’une table. Il n’est jamais utilisé pour autre chose, ni transmis ou vendu à qui que ce soit.',
				],
				[
					'q' => 'Combien de temps',
					'a' => 'Ton mail est supprimé {jours} après la fin de l’événement. Ton pseudo et tes inscriptions restent jusqu’à ce que les orgas suppriment les infos de l’événement.',
				],
				[
					'q' => 'Dans ton navigateur',
					'a' => 'Un simple jeton de connexion, pour que tu restes identifié·e. Pas de cookie publicitaire ni de suivi.',
				],
				[
					'q' => 'Tes droits',
					'a' => 'Tu peux demander à voir, corriger ou supprimer tes données en écrivant à {contact}. Tu peux aussi saisir la CNIL : https://www.cnil.fr',
				],
			],
		];
	}

	public static function get(): array {
		$saved = get_option( self::OPTION );
		return is_array( $saved ) ? array_merge( self::defaults(), $saved ) : self::defaults();
	}

	public static function save( array $data ): array {
		$faq = [];
		foreach ( array_slice( (array) ( $data['faq'] ?? [] ), 0, 50 ) as $item ) {
			$q = mb_substr( trim( sanitize_text_field( (string) ( $item['q'] ?? '' ) ) ), 0, 200 );
			$a = mb_substr( trim( sanitize_textarea_field( (string) ( $item['a'] ?? '' ) ) ), 0, 3000 );
			if ( '' !== $q && '' !== $a ) {
				$faq[] = compact( 'q', 'a' );
			}
		}
		$privacy = [];
		foreach ( array_slice( (array) ( $data['privacy'] ?? [] ), 0, 30 ) as $item ) {
			$q = mb_substr( trim( sanitize_text_field( (string) ( $item['q'] ?? '' ) ) ), 0, 200 );
			$a = mb_substr( trim( sanitize_textarea_field( (string) ( $item['a'] ?? '' ) ) ), 0, 3000 );
			if ( '' !== $q && '' !== $a ) {
				$privacy[] = compact( 'q', 'a' );
			}
		}
		$help = [
			'tw_intro'        => mb_substr( trim( sanitize_textarea_field( (string) ( $data['tw_intro'] ?? '' ) ) ), 0, 3000 ),
			'safety_intro'    => mb_substr( trim( sanitize_textarea_field( (string) ( $data['safety_intro'] ?? '' ) ) ), 0, 3000 ),
			'faq'             => $faq,
			'contact_enabled' => rest_sanitize_boolean( $data['contact_enabled'] ?? true ),
			'privacy'         => $privacy,
		];
		update_option( self::OPTION, $help, false );
		return $help;
	}

	public static function reset(): void {
		delete_option( self::OPTION );
	}

	/** Adresse qui reçoit les messages du formulaire : le contact de l'événement, sinon l'admin du site. */
	public static function recipient( array $event ): string {
		$contact = (string) $event['settings']['contact_email'];
		return is_email( $contact ) ? $contact : (string) get_option( 'admin_email' );
	}

	/**
	 * Message envoyé aux orgas depuis le formulaire de contact.
	 *
	 * @return true|WP_Error
	 */
	public static function contact( array $event, array $in ) {
		if ( ! self::get()['contact_enabled'] ) {
			return new WP_Error( 'disabled', 'Le formulaire de contact est désactivé.', [ 'status' => 403 ] );
		}
		// Champ invisible pour les humains : s'il est rempli, c'est un robot. On fait comme si tout allait bien.
		if ( '' !== trim( (string) ( $in['website'] ?? '' ) ) ) {
			return true;
		}

		$name    = mb_substr( trim( sanitize_text_field( (string) ( $in['name'] ?? '' ) ) ), 0, 80 );
		$email   = strtolower( trim( sanitize_email( (string) ( $in['email'] ?? '' ) ) ) );
		$message = mb_substr( trim( sanitize_textarea_field( (string) ( $in['message'] ?? '' ) ) ), 0, 5000 );

		$errors = [];
		if ( mb_strlen( $name ) < 2 ) {
			$errors[] = 'Indique ton pseudo ou ton prénom.';
		}
		if ( ! is_email( $email ) ) {
			$errors[] = 'Indique un mail valide pour que les orgas puissent te répondre.';
		}
		if ( mb_strlen( $message ) < 10 ) {
			$errors[] = 'Ton message est un peu court (10 caractères minimum).';
		}
		if ( $errors ) {
			return new WP_Error(
				'invalid_contact',
				implode( ' ', $errors ),
				[
					'status'   => 400,
					'messages' => $errors,
				]
			);
		}

		$body = '<p><strong>' . esc_html( $name ) . '</strong> (' . esc_html( $email ) . ') a écrit depuis la page de réservation de <strong>' . esc_html( $event['name'] ) . '</strong> :</p>'
			. '<blockquote style="margin:16px 0;padding:12px 16px;border-left:4px solid #888;background:#f4f4f4;color:#111;white-space:pre-line">' . esc_html( $message ) . '</blockquote>'
			. '<p style="color:#666;font-size:13px">Réponds directement à ce mail pour lui répondre.</p>';

		$headers = [
			'Content-Type: text/html; charset=UTF-8',
			sprintf( 'Reply-To: "%s" <%s>', str_replace( '"', '', $name ), $email ),
		];
		$ok = wp_mail( self::recipient( $event ), sprintf( '[%s] Message de %s', $event['name'], $name ), $body, $headers );

		return $ok ? true : new WP_Error( 'mail_failed', 'Ton message n’a pas pu partir. Réessaie plus tard ou écris directement aux orgas.', [ 'status' => 500 ] );
	}
}
