import { useState } from '@wordpress/element';
import { Button, ExternalLink, Notice, TextControl, TextareaControl } from '@wordpress/components';
import { decodeEntities } from '@wordpress/html-entities';

/**
 * Texte prêt à coller dans le message de confirmation de la billetterie (HelloAsso ou autre).
 */
export function ticketingText( event ) {
	const { ticket_players: players, ticket_gms: gms } = event.settings;
	return [
		'✨Merci pour ta commande !',
		`➡️Pour t’inscrire aux tables de jeu de rôle de ${ event.name }, rends-toi sur : ${ event.links.players }`,
		'Identifie-toi avec ton mail : il te servira à retrouver tes inscriptions et à recevoir des rappels, depuis n’importe quel appareil.',
		'👥Tu as pris des billets pour d’autres personnes ? Transmets-leur ce lien : chacun·e s’inscrit avec son propre mail.',
		...( players || gms ? [ '🎟️Ton billet sera contrôlé à l’entrée.' ] : [] ),
	].join( '\n' );
}

/** open : bouton « Ouvrir » pour un lien ; children : autres boutons. */
function CopyField( { label, value, help, multiline = false, open = false, children } ) {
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
			{ open && (
				<Button variant="primary" href={ value } target="_blank" rel="noreferrer">
					Ouvrir
				</Button>
			) }
			{ children }
		</div>
	);
}

const PAGE_STATUS = {
	publish: 'publiée',
	draft: 'brouillon',
	pending: 'en attente de relecture',
	private: 'privée',
	future: 'programmée',
};

function PageStatus( { page, onCreatePage, busy } ) {
	if ( ! page ) {
		return (
			<Notice status="warning" isDismissible={ false } className="rt-page-notice">
				<p>
					Aucune page du site ne contient encore le shortcode de réservation. Colle-le dans la page de
					ton choix (RésaTable la retrouvera tout seul), ou crée-la ici.
				</p>
				<Button variant="primary" isBusy={ busy } disabled={ busy } onClick={ onCreatePage }>
					Créer la page de réservation
				</Button>
			</Notice>
		);
	}
	const status = page.password ? 'protégée par mot de passe' : PAGE_STATUS[ page.status ] || page.status;
	return (
		<div className="rt-page-status">
			<p>
				Page de réservation : <strong>{ decodeEntities( page.title ) || `Page ${ page.id }` }</strong> ({ status }){ ' ' }
				{ page.edit_url && <ExternalLink href={ page.edit_url }>Modifier la page</ExternalLink> }
			</p>
			{ page.status === 'draft' && (
				<Notice status="warning" isDismissible={ false }>
					La page est en brouillon : publie-la (tu peux la protéger par un mot de passe pour tester) pour
					que les liens fonctionnent.
				</Notice>
			) }
		</div>
	);
}

/**
 * Onglet « Liens & Shortcodes » d'un événement enregistré.
 */
export default function LinksPanel( { event, onRegenerate, onCreatePage, busy = false } ) {
	const confirmRegenerate = () => {
		// eslint-disable-next-line no-alert
		if ( window.confirm( 'Générer un nouveau lien de gestion ? L’ancien ne marchera plus.' ) ) {
			onRegenerate( 'desk' );
		}
	};

	return (
		<div className="rt-links">
			{ event.links && (
				<>
					<h2>Liens</h2>
					<CopyField
						label="Lien joueureuses"
						value={ event.links.players }
						open
					/>
					<CopyField
						label="Lien MJ"
						value={ event.links.gm }
						open
					/>
					<CopyField
						label="Gestion des réservations (lien orga)"
						value={ event.links.desk }
						help="Pour gérer les inscriptions sans passer par WordPress."
						open
					>
						<Button variant="secondary" isDestructive disabled={ busy } onClick={ confirmRegenerate }>
							Regénérer
						</Button>
					</CopyField>

					<h2>Billetterie</h2>
					<CopyField
						label="Texte pour la billetterie (HelloAsso)"
						value={ ticketingText( event ) }
						help="À coller dans le message envoyé après la commande : chaque acheteur·se reçoit ainsi le lien d’inscription. Il n’y a pas de vérification de billet en ligne, le contrôle se fait à l’entrée."
						multiline
					/>
				</>
			) }

			<h2>Shortcodes</h2>
			<CopyField
				label="Page de réservation"
				value={ event.shortcode }
				help="À coller dans une page du site : c’est la page où l’on s’identifie, crée sa table et s’inscrit."
			/>
			<CopyField
				label="Liste des tables seule"
				value={ event.shortcode_list }
				help="Aperçu des tables et des filtres, sans inscription, ni clic."
			/>
			<PageStatus page={ event.page } onCreatePage={ onCreatePage } busy={ busy } />
		</div>
	);
}
