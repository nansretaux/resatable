import { useState } from '@wordpress/element';
import { IconTrash, Modal } from '../front/ui';
import EmailPopup from './EmailPopup';
import { dayShort, eventDayOf, hour } from '../front/format';

const norm = ( s ) =>
	( s || '' )
		.toLowerCase()
		.normalize( 'NFD' )
		.replace( /\p{M}/gu, '' );

const collator = new Intl.Collator( 'fr', { sensitivity: 'base', numeric: true } );

/** Clic sur un en-tête : trie par cette colonne ; second clic : inverse l'ordre. */
function SortHeader( { label, name, sort, onSort } ) {
	const active = sort.key === name;
	let arrow = '↕';
	if ( active ) {
		arrow = sort.dir === 'asc' ? '▲' : '▼';
	}
	return (
		<th aria-sort={ active ? `${ sort.dir }ending` : 'none' }>
			<button type="button" onClick={ () => onSort( { key: name, dir: active && sort.dir === 'asc' ? 'desc' : 'asc' } ) }>
				{ label } <span aria-hidden="true">{ arrow }</span>
			</button>
		</th>
	);
}

function EmailForm( { person, onSave, onClose, busy } ) {
	const [ email, setEmail ] = useState( '' );
	return (
		<Modal title={ person.has_email ? `Remplacer le mail de ${ person.pseudo }` : `Mail de ${ person.pseudo }` } onClose={ onClose } className="rt-modal--small">
			<form
				onSubmit={ ( e ) => {
					e.preventDefault();
					onSave( email );
				} }
			>
				<label className="rt-field">
					<span>{ person.has_email ? 'Nouveau mail' : 'Mail' }</span>
					<input type="email" required maxLength={ 190 } autoComplete="off" value={ email } onChange={ ( e ) => setEmail( e.target.value ) } />
				</label>
				<p className="rt-note">
					Un lien vers son espace lui sera envoyé. Vérifie bien l’adresse.
					{ person.has_email && ' L’ancien mail ne donnera plus accès à cet espace, et les appareils connectés devront se réidentifier.' }
				</p>
				<button type="submit" className="rt-btn rt-btn--primary rt-btn--block" disabled={ busy }>
					{ person.has_email ? 'Remplacer le mail' : 'Ajouter ce mail' }
				</button>
			</form>
		</Modal>
	);
}

/** Tables d'une personne dans une colonne de la liste. */
function GameLinks( { ids, games, days, onEdit } ) {
	return games
		.filter( ( g ) => ids.includes( g.id ) )
		.map( ( g ) => (
			<div key={ g.id } className="rt-people__games">
				<button type="button" className="rt-link rt-link--text" onClick={ () => onEdit( g ) }>
					{ g.title }
				</button>{ ' ' }
				<span className="rt-small">
					{ dayShort( eventDayOf( g.starts_at, days ) ) } { hour( g.starts_at ) }–{ hour( g.ends_at ) }
				</span>
			</div>
		) );
}

/** Joueureuses et MJ sur la même liste : on peut être les deux. Un mail ne s'affiche qu'à la demande, dans une popup. */
export default function People( { data, api, run, ask, busy, onOpen, onEditGame } ) {
	const { event, people, games } = data;
	const [ q, setQ ] = useState( '' );
	const [ sort, setSort ] = useState( { key: 'pseudo', dir: 'asc' } );
	const [ emailFor, setEmailFor ] = useState( null );
	const [ viewing, setViewing ] = useState( null );

	const get = {
		pseudo: ( p ) => p.pseudo,
		quick: ( p ) => ( p.has_email ? 1 : 0 ), // Les ⚡ d'abord.
		bookings: ( p ) => p.bookings.length,
		led: ( p ) => p.gm_games.length,
		gm: ( p ) => ( p.is_gm ? 1 : 0 ),
	}[ sort.key ];
	const list = people
		.filter( ( p ) => ! q || norm( p.pseudo ).includes( norm( q ) ) )
		.sort( ( a, b ) => {
			const va = get( a );
			const vb = get( b );
			const r = typeof va === 'number' ? va - vb : collator.compare( va, vb );
			return sort.dir === 'asc' ? r : -r;
		} );

	const remove = ( p ) =>
		ask( {
			title: `Supprimer ${ p.pseudo } ?`,
			message: `${ p.bookings.length ? `Ses ${ p.bookings.length } inscription(s) seront retirées. ` : '' }C’est définitif.`,
			label: 'Oui, supprimer',
			action: () => run( () => api.deletePerson( p.id ), `${ p.pseudo } est supprimé·e.` ),
		} );

	const head = ( label, name ) => <SortHeader label={ label } name={ name } sort={ sort } onSort={ setSort } />;

	return (
		<section className="rt-section">
			<div className="rt-section__head">
				<h2 className="rt-h2">
					Joueureuses &amp; MJs ({ list.length })
				</h2>
			</div>
			<input type="search" className="rt-search rt-people__search" placeholder="Chercher un pseudo…" aria-label="Chercher un pseudo" value={ q } onChange={ ( e ) => setQ( e.target.value ) } />
			<div className="rt-people">
				<table>
					<thead>
						<tr>
							{ head( 'Pseudo', 'pseudo' ) }
							{ head( '📖MJ', 'gm' ) }
							{ head( '⚡', 'quick' ) }
							{ head( 'Inscriptions', 'bookings' ) }
							{ head( 'Tables menées', 'led' ) }
							<th>
								<span className="rt-sr">Actions</span>
							</th>
						</tr>
					</thead>
					<tbody>
						{ list.length === 0 && (
							<tr>
								<td colSpan={ 6 }>Personne pour l’instant.</td>
							</tr>
						) }
						{ list.map( ( p ) => (
							<tr key={ p.id }>
								<td>
									<button type="button" className="rt-link rt-link--text rt-people__pseudo" onClick={ () => onOpen( p.id ) }>
										{ p.pseudo }
									</button>
								</td>
								<td>
									<label className="rt-check">
										<input
											type="checkbox"
											checked={ p.is_gm }
											disabled={ busy }
											aria-label={ `${ p.pseudo } est MJ` }
											onChange={ ( e ) => run( () => api.updatePerson( p.id, { is_gm: e.target.checked } ) ) }
										/>
									</label>
								</td>
								<td>{ ! p.has_email && <span title="Sans mail : pas de confirmation ni de rappel">⚡</span> }</td>
								<td>
									<GameLinks ids={ p.bookings } games={ games } days={ event.days } onEdit={ onEditGame } />
								</td>
								<td>
									<GameLinks ids={ p.gm_games } games={ games } days={ event.days } onEdit={ onEditGame } />
								</td>
								<td className="rt-people__actions">
									<button type="button" className="rt-link" onClick={ () => onOpen( p.id ) }>
										Réserver
									</button>
									{ p.has_email && (
										<button type="button" className="rt-link" onClick={ () => setViewing( p ) }>
											Voir le mail
										</button>
									) }
									<button type="button" className="rt-link" onClick={ () => setEmailFor( p ) }>
										{ p.has_email ? 'Remplacer le mail' : 'Ajouter un mail' }
									</button>
									<button type="button" className="rt-icon-btn rt-trash" aria-label={ `Supprimer ${ p.pseudo }` } title="Supprimer" disabled={ busy } onClick={ () => remove( p ) }>
										<IconTrash />
									</button>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
			{ viewing && <EmailPopup person={ viewing } api={ api } onClose={ () => setViewing( null ) } /> }
			{ emailFor && (
				<EmailForm
					person={ emailFor }
					busy={ busy }
					onClose={ () => setEmailFor( null ) }
					onSave={ async ( email ) => {
						if ( await run( () => api.setEmail( emailFor.id, email, emailFor.has_email ), 'Mail enregistré : un lien vers son espace est parti.' ) ) {
							setEmailFor( null );
						}
					} }
				/>
			) }
		</section>
	);
}
