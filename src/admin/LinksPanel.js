import { useState } from '@wordpress/element';
import { Button, Notice, TextControl } from '@wordpress/components';

function CopyField( { label, value, help } ) {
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

	return (
		<div className="rt-copy">
			<TextControl
				label={ label }
				help={ help }
				value={ value }
				readOnly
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
						help="Pour un événement payant : colle ce lien dans le message de confirmation de ton formulaire HelloAsso."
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
