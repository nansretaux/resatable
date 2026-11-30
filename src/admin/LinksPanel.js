import { useState } from '@wordpress/element';
import { Button, ExternalLink, Notice, TextControl, TextareaControl } from '@wordpress/components';
import { decodeEntities } from '@wordpress/html-entities';

/**
 * Texte prêt à coller dans le message de confirmation de la billetterie (HelloAsso ou autre).
 */
export function ticketingText( event ) {
	return [
		'Merci pour ta commande !',
		'',
		`Pour t’inscrire aux tables de jeu de rôle de ${ event.name }, rends-toi sur : ${ event.links.players }`,
		'',
		'Identifie-toi avec ton mail : il te servira à retrouver tes inscriptions, depuis n’importe quel appareil.',
		'Tu as pris des billets pour d’autres personnes ? Transmets-leur ce lien : chacun·e s’inscrit avec son propre mail.',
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
				Page de réservation : <strong>{ decodeEntities( page.title ) || `Page n°${ page.id }` }</strong> ({ status }){ ' ' }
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
	const confirmRegenerate = ( which ) => {
		// eslint-disable-next-line no-alert
		const ok = window.confirm(
			which === 'desk'
				? 'Générer un nouveau lien Inscription Rapide ? L’ancien ne marchera plus.'
				: 'Générer un nouveau lien MJ ? L’ancien lien ne permettra plus de créer de table.'
		);
		if ( ok ) {
			onRegenerate( which );
		}
	};

	return (
		<div className="rt-links">
			<h2>Shortcodes</h2>
			<CopyField
				label="Page de réservation"
				value={ event.shortcode }
				help="À coller dans une page du site : c’est la page où l’on s’identifie, crée sa table et s’inscrit."
			/>
			<CopyField
				label="Liste des tables seule"
				value={ event.shortcode_list }
				help="Affiche les tables et les filtres, sans inscription ni clic : pour donner un aperçu (page d’accueil, page du programme…)."
			/>
			<PageStatus page={ event.page } onCreatePage={ onCreatePage } busy={ busy } />

			{ event.links && (
				<>
					<h2>Liens</h2>
					<CopyField
						label="Lien joueureuses"
						value={ event.links.players }
						help="À partager sur vos réseaux, votre site, votre newsletter…"
					/>
					<CopyField
						label="Lien MJ (à ne donner qu’aux MJ)"
						value={ event.links.gm }
						help="Ce lien permet de créer des tables."
					/>
					<Button variant="tertiary" isDestructive onClick={ () => confirmRegenerate( 'gm' ) }>
						Générer un nouveau lien MJ
					</Button>
					<CopyField
						label="Lien Inscription Rapide ⚡ (à ne donner qu’aux bénévoles de l’accueil)"
						value={ event.links.desk }
						help="Pour inscrire les gens sur place, sans compte WordPress. Ce lien permet de gérer les réservations de tout le monde (sans voir les mails) : ne le partage pas."
					/>
					<Button variant="tertiary" isDestructive onClick={ () => confirmRegenerate( 'desk' ) }>
						Générer un nouveau lien Inscription Rapide
					</Button>

					<h2>Billetterie</h2>
					<CopyField
						label="Texte pour la billetterie (HelloAsso)"
						value={ ticketingText( event ) }
						help="À coller dans le message envoyé après la commande : chaque acheteur·se reçoit ainsi le lien d’inscription. Il n’y a pas de vérification de billet en ligne, le contrôle se fait à l’entrée."
						multiline
					/>
				</>
			) }
		</div>
	);
}
