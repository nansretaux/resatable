import { useState } from '@wordpress/element';
import { Button, Notice, TextControl, TextareaControl } from '@wordpress/components';

/**
 * Texte prêt à coller dans le message de confirmation de la billetterie (HelloAsso ou autre).
 */
export function ticketingText( event ) {
	return [
		'Merci pour ta commande !',
		'',
		`Pour t’inscrire aux tables de jeu de rôle de ${ event.name }, rends-toi sur : ${ event.links.players }`,
		'',
		'Choisis un pseudo : il te servira à retrouver tes inscriptions, depuis n’importe quel appareil.',
		'Tu as pris des billets pour d’autres personnes ? Transmets-leur ce lien : chacun·e s’inscrit avec son propre pseudo.',
		'Ton billet sera contrôlé à l’entrée.',
	].join( '\n' );
}

function CopyField( { label, value, help, multiline = false } ) {
	const [ copied, setCopied ] = useState( false );

	const copy = async () => {
		try {
			await window.navigator.clipboard.writeText( value );
			setCopied( true );
			setTimeout( () => setCopied( false ), 2000 );
		} catch {
			// Presse-papiers indisponible : l'orga peut sélectionner le texte à la main.
		}
	};

	const Field = multiline ? TextareaControl : TextControl;

	return (
		<div className={ multiline ? 'rt-copy rt-copy--multiline' : 'rt-copy' }>
			<Field
				label={ label }
				help={ help }
				value={ value }
				readOnly
				rows={ multiline ? 8 : undefined }
				onFocus={ ( e ) => e.target.select() }
				onChange={ () => {} }
				__nextHasNoMarginBottom
			/>
			<Button variant="secondary" onClick={ copy }>
				{ copied ? 'Copié !' : 'Copier' }
			</Button>
		</div>
	);
}

export default function LinksPanel( { event, onRegenerate } ) {
	if ( ! event.id ) {
		return <p>Enregistre l’événement pour obtenir le shortcode et les liens.</p>;
	}

	const confirmRegenerate = () => {
		// eslint-disable-next-line no-alert
		const ok = window.confirm(
			'Générer un nouveau lien MJ ? L’ancien lien ne permettra plus de créer de table.'
		);
		if ( ok ) {
			onRegenerate();
		}
	};

	return (
		<>
			<CopyField
				label="Shortcode à coller dans la page de réservation"
				value={ event.shortcode }
			/>

			{ ! event.links && (
				<Notice status="warning" isDismissible={ false }>
					Choisis la page de réservation (section « Général ») puis
					enregistre pour obtenir les liens.
				</Notice>
			) }

			{ event.links && ! event.page_has_shortcode && (
				<Notice status="warning" isDismissible={ false }>
					La page choisie ne contient pas encore le shortcode : colle-le
					dans la page pour que les liens fonctionnent.
				</Notice>
			) }

			{ event.links && (
				<>
					<CopyField
						label="Lien joueureuses"
						value={ event.links.players }
						help="À partager sur vos réseaux, votre site, votre newsletter…"
					/>
					<CopyField
						label="Texte pour la billetterie (HelloAsso)"
						value={ ticketingText( event ) }
						help="À coller dans le message envoyé après la commande : chaque acheteur·se reçoit ainsi le lien d’inscription. Il n’y a pas de vérification de billet en ligne, le contrôle se fait à l’entrée."
						multiline
					/>
					<CopyField
						label="Lien MJ (à ne donner qu’aux MJ)"
						value={ event.links.gm }
						help="Ce lien permet de créer des tables."
					/>
					<Button variant="tertiary" isDestructive onClick={ confirmRegenerate }>
						Générer un nouveau lien MJ
					</Button>
				</>
			) }
		</>
	);
}
