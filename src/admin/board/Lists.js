import { useState } from '@wordpress/element';
import { Button, CheckboxControl, SelectControl, TextControl, Notice } from '@wordpress/components';
import { addPerson, errorMessages, updatePerson } from '../api';
import { dayShort, eventDayOf, hour } from './time';

const FILL_COLORS = { open: '#1e8a4c', almost: '#c26a00', full_online: '#c0262d', full: '#c0262d' };

const norm = ( s ) =>
	( s || '' )
		.toLowerCase()
		.normalize( 'NFD' )
		.replace( /[̀-ͯ]/g, '' );

function when( g, days ) {
	return `${ dayShort( eventDayOf( g.starts_at, days ) ) } ${ hour( g.starts_at ) }–${ hour( g.ends_at ) }`;
}

/** Liste de toutes les tables. */
export function GamesList( { board, onEdit, onCreate } ) {
	const { event, games } = board;
	const [ q, setQ ] = useState( '' );
	const [ day, setDay ] = useState( '' );

	const shown = games.filter(
		( g ) =>
			( ! day || eventDayOf( g.starts_at, event.days ) === day ) &&
			( ! q || norm( `${ g.title } ${ g.universe } ${ g.gm.pseudo } ${ g.space.name }` ).includes( norm( q ) ) )
	);

	return (
		<>
			<div className="rt-toolbar">
				<TextControl placeholder="Rechercher : table, univers, MJ, espace…" value={ q } onChange={ setQ } __nextHasNoMarginBottom />
				{ event.days.length > 1 && (
					<SelectControl
						value={ day }
						options={ [ { value: '', label: 'Tous les jours' }, ...event.days.map( ( d ) => ( { value: d.date, label: dayShort( d.date ) } ) ) ] }
						onChange={ setDay }
						__nextHasNoMarginBottom
					/>
				) }
				<Button variant="primary" onClick={ onCreate }>
					Créer une table
				</Button>
			</div>
			<table className="wp-list-table widefat striped">
				<thead>
					<tr>
						<th>Table</th>
						<th>MJ</th>
						<th>Quand</th>
						<th>Où</th>
						<th>Joueureuses</th>
						<th />
					</tr>
				</thead>
				<tbody>
					{ shown.length === 0 && (
						<tr>
							<td colSpan={ 6 }>Aucune table.</td>
						</tr>
					) }
					{ shown.map( ( g ) => (
						<tr key={ g.id }>
							<td>
								<strong>{ g.title }</strong>
								<br />
								<span className="rt-hint">{ g.universe }</span>
							</td>
							<td>{ g.gm.pseudo }</td>
							<td>{ when( g, event.days ) }</td>
							<td>
								{ g.space.name } · { g.spot }
							</td>
							<td>
								<span className="rt-dot" style={ { background: FILL_COLORS[ g.fill ] } } /> { g.booked }/{ g.players_max }
							</td>
							<td className="rt-actions">
								<Button variant="secondary" size="small" onClick={ () => onEdit( g ) }>
									Modifier
								</Button>
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</>
	);
}

/**
 * Listes des MJ (mode « gm ») et des joueureuses (mode « players »).
 * Dans la liste des joueureuses, la case « MJ » bascule une personne en MJ.
 */
export function PeopleList( { board, mode, onBoard, onEdit } ) {
	const { event, people, games } = board;
	const byId = Object.fromEntries( games.map( ( g ) => [ g.id, g ] ) );
	const [ q, setQ ] = useState( '' );
	const [ draft, setDraft ] = useState( { pseudo: '', email: '' } );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	const act = async ( request ) => {
		setBusy( true );
		setError( null );
		try {
			onBoard( await request() );
			return true;
		} catch ( e ) {
			setError( errorMessages( e ).join( ' ' ) );
			return false;
		} finally {
			setBusy( false );
		}
	};

	const list = people
		.filter( ( p ) => ( mode === 'gm' ? p.is_gm : true ) )
		.filter( ( p ) => ! q || norm( `${ p.pseudo } ${ p.email }` ).includes( norm( q ) ) );

	const gameLinks = ( ids ) =>
		ids
			.map( ( id ) => byId[ id ] )
			.filter( Boolean )
			.sort( ( a, b ) => a.starts_at.localeCompare( b.starts_at ) )
			.map( ( g ) => (
				<div key={ g.id }>
					<Button variant="link" onClick={ () => onEdit( g ) }>
						{ g.title }
					</Button>{ ' ' }
					<span className="rt-hint">{ when( g, event.days ) }</span>
				</div>
			) );

	return (
		<>
			{ error && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }
			<div className="rt-toolbar">
				<TextControl placeholder="Rechercher : pseudo, mail…" value={ q } onChange={ setQ } __nextHasNoMarginBottom />
				<span className="rt-hint">{ list.length } personne(s)</span>
			</div>

			<table className="wp-list-table widefat striped">
				<thead>
					<tr>
						<th>Pseudo</th>
						<th>Mail</th>
						{ mode === 'gm' ? <th>Tables menées</th> : <th>Inscriptions</th> }
						{ mode === 'players' && <th>MJ</th> }
					</tr>
				</thead>
				<tbody>
					{ list.length === 0 && (
						<tr>
							<td colSpan={ 4 }>Personne pour l’instant.</td>
						</tr>
					) }
					{ list.map( ( p ) => (
						<tr key={ p.id }>
							<td>
								<strong>{ p.pseudo }</strong>
							</td>
							<td>{ p.email ? <a href={ `mailto:${ p.email }` }>{ p.email }</a> : <span className="rt-hint">sans mail</span> }</td>
							<td>{ gameLinks( mode === 'gm' ? p.gm_games : p.bookings ) }</td>
							{ mode === 'players' && (
								<td>
									<CheckboxControl
										label="MJ"
										checked={ p.is_gm }
										disabled={ busy }
										onChange={ ( on ) => act( () => updatePerson( event.id, p.id, { is_gm: on } ) ) }
										__nextHasNoMarginBottom
									/>
								</td>
							) }
						</tr>
					) ) }
				</tbody>
			</table>

			<div className="rt-add-person">
				<h3>{ mode === 'gm' ? 'Ajouter un·e MJ' : 'Ajouter une personne' }</h3>
				<div className="rt-row">
					<TextControl label="Pseudo" value={ draft.pseudo } onChange={ ( pseudo ) => setDraft( { ...draft, pseudo } ) } __nextHasNoMarginBottom />
					<TextControl label="Mail (facultatif)" type="email" value={ draft.email } onChange={ ( email ) => setDraft( { ...draft, email } ) } __nextHasNoMarginBottom />
					<Button
						variant="secondary"
						disabled={ busy || draft.pseudo.trim().length < 2 }
						onClick={ async () => {
							if ( await act( () => addPerson( event.id, { ...draft, is_gm: mode === 'gm' } ) ) ) {
								setDraft( { pseudo: '', email: '' } );
							}
						} }
					>
						Ajouter
					</Button>
				</div>
			</div>
		</>
	);
}

const ACTIONS = {
	game_created: 'a créé la table',
	game_updated: 'a modifié la table',
	game_cancelled: 'a annulé la table',
	booking_created: 'a inscrit',
	booking_cancelled: 'a désinscrit',
	person_updated: 'a modifié une personne',
};

export function LogList( { board } ) {
	const titles = Object.fromEntries( board.games.map( ( g ) => [ g.id, g.title ] ) );
	return (
		<table className="wp-list-table widefat striped">
			<thead>
				<tr>
					<th>Quand</th>
					<th>Qui</th>
					<th>Quoi</th>
				</tr>
			</thead>
			<tbody>
				{ board.log.length === 0 && (
					<tr>
						<td colSpan={ 3 }>Rien pour l’instant.</td>
					</tr>
				) }
				{ board.log.map( ( l ) => {
					const title = l.details?.title || titles[ l.object_id ] || '';
					let what = `${ ACTIONS[ l.action ] || l.action }`;
					if ( l.action.startsWith( 'booking' ) ) {
						what += ` ${ l.details?.person || '' } ${ l.action === 'booking_created' ? 'à' : 'de' } « ${ titles[ l.object_id ] || `table n°${ l.object_id }` } »`;
					} else if ( title ) {
						what += ` « ${ title } »`;
					}
					return (
						<tr key={ l.id }>
							<td>{ l.at.replace( ' ', ' à ' ) }</td>
							<td>{ l.actor }</td>
							<td>{ what }</td>
						</tr>
					);
				} ) }
			</tbody>
		</table>
	);
}
