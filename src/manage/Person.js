import { useState } from '@wordpress/element';
import Planning from '../front/Planning';
import { GameDetail } from '../front/Games';
import EmailPopup from './EmailPopup';
import { CardList } from './Tables';

/** Une personne : son planning (le même que le sien) et les tables où l'inscrire. */
export default function Person( { data, person, api, run, ask, busy, notify, onEdit, onCreate } ) {
	const [ openId, setOpenId ] = useState( null );
	const [ viewing, setViewing ] = useState( false );
	const { event, games, catalog } = data;
	const played = games.filter( ( g ) => person.bookings.includes( g.id ) );
	const led = games.filter( ( g ) => g.gm.id === person.id );
	const detail = games.find( ( g ) => g.id === openId );

	const unbook = ( g ) =>
		ask( {
			title: 'Annuler cette inscription ?',
			message: `Retirer ${ person.pseudo } de « ${ g.title } » ?`,
			label: 'Oui, annuler',
			action: () => run( () => api.unbook( g.id, person.id ), 'Inscription annulée.' ),
		} );

	const action = ( g ) => {
		if ( g.gm.id === person.id ) {
			return (
				<button type="button" className="rt-btn rt-btn--secondary rt-btn--block" onClick={ () => onEdit( g ) }>
					📖MJ : modifier la table
				</button>
			);
		}
		if ( person.bookings.includes( g.id ) ) {
			return (
				<button type="button" className="rt-btn rt-btn--ghost rt-btn--block" disabled={ busy } onClick={ () => unbook( g ) }>
					Annuler l’inscription
				</button>
			);
		}
		const full = g.booked >= g.players_max;
		return (
			<button
				type="button"
				className="rt-btn rt-btn--primary rt-btn--block"
				disabled={ busy || full || g.ended }
				onClick={ () => run( () => api.book( g.id, person.id ), `${ person.pseudo } est inscrit·e à « ${ g.title } ».` ) }
			>
				{ full && 'Complète' }
				{ ! full && g.ended && 'Terminée' }
				{ ! full && ! g.ended && 'Inscrire' }
			</button>
		);
	};

	return (
		<>
			<div className="rt-welcome">
				<p>
					{ ! person.has_email && '⚡ ' }
					<strong>{ person.pseudo }</strong>
					{ person.is_gm && <span className="rt-muted"> · MJ</span> }
					{ person.has_email && (
						<>
							{ ' ' }
							<button type="button" className="rt-link" onClick={ () => setViewing( true ) }>
								Voir le mail
							</button>
						</>
					) }
				</p>
				{ person.is_gm && (
					<button type="button" className="rt-btn rt-btn--secondary" onClick={ onCreate }>
						Créer une table
					</button>
				) }
			</div>

			{ person.has_email ? (
				<p className="rt-banner">
					À dire à { person.pseudo } : iel reçoit ses confirmations par mail, et peut réserver ou modifier ses tables
					directement depuis son téléphone avec ce mail.
				</p>
			) : (
				<p className="rt-banner rt-banner--warn">
					⚠️ Pas de mail : { person.pseudo } doit noter ses réservations (aucun récapitulatif ne lui sera envoyé). Pour
					annuler, il faudra repasser à l’accueil.
				</p>
			) }

			<section className="rt-section">
				<div className="rt-section__head">
					<h2 className="rt-h2">Ses tables</h2>
				</div>
				{ played.length + led.length > 0 ? (
					<Planning played={ played } led={ led } days={ event.days } onOpen={ setOpenId } />
				) : (
					<p className="rt-empty">Aucune inscription pour l’instant.</p>
				) }
			</section>

			<CardList data={ data } games={ games.filter( ( g ) => ! g.ended ) } title="Toutes les tables" notify={ notify } onOpen={ setOpenId } actions={ action } />

			{ viewing && <EmailPopup person={ person } api={ api } onClose={ () => setViewing( false ) } /> }
			{ detail && (
				<GameDetail
					game={ detail }
					days={ event.days }
					catalog={ catalog }
					pageUrl={ event.page_url }
					onNotify={ notify }
					players={ detail.players.map( ( p ) => p.pseudo ) }
					footer={ action( detail ) }
					onClose={ () => setOpenId( null ) }
				/>
			) }
		</>
	);
}
