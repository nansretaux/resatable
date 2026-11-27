import { useState } from '@wordpress/element';
import {
	Button,
	Modal,
	Notice,
	SelectControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { addPlayer, cancelGame, errorMessages, removePlayer, saveGame } from '../api';
import { addMinutes, dayShort, duration as fmtDuration, eventDayOf, hour, startTimes, windowOf } from './time';

const NEW = 'new';

/** Heure de fin, en rouge si elle dépasse la fermeture du jour ou la fin de l'événement. */
function EndHint( { startsAt, minutes, days } ) {
	if ( ! startsAt ) {
		return null;
	}
	const end = addMinutes( startsAt, minutes );
	const date = eventDayOf( startsAt, days );
	const day = days.find( ( d ) => d.date === date );
	const close = day ? windowOf( day.date, day.start, day.end ).end : null;
	if ( close && end > close ) {
		const last = days[ days.length - 1 ].date === date;
		return (
			<p className="rt-hint rt-hint--bad" role="alert">
				Fin : { hour( end ) }, après { last ? 'la fin de l’événement' : 'la fermeture' } ({ hour( close ) }). Choisis un horaire plus tôt ou une durée plus courte.
			</p>
		);
	}
	return (
		<p className="rt-hint">
			Fin : { hour( end ) }. Les horaires d’ouverture des espaces et le délai entre tables sont toujours respectés.
		</p>
	);
}

function range( from, to, step = 1 ) {
	const out = [];
	for ( let i = from; i <= to; i += step ) {
		out.push( i );
	}
	return out;
}

function Chips( { label, items, value, onChange } ) {
	const toggle = ( id ) => onChange( value.includes( id ) ? value.filter( ( v ) => v !== id ) : [ ...value, id ] );
	return (
		<fieldset className="rt-fieldset rt-chipset">
			<legend>{ label }</legend>
			{ items.map( ( item ) => (
				<Button key={ item.id } size="small" variant="secondary" isPressed={ value.includes( item.id ) } title={ item.description } onClick={ () => toggle( item.id ) }>
					{ item.label }
				</Button>
			) ) }
		</fieldset>
	);
}

/** Choix d'une personne existante ou ajout d'une nouvelle (pseudo + mail facultatif). */
function PersonPicker( { label, people, value, onChange, exclude = [] } ) {
	const options = [
		{ value: '', label: '— Choisir —' },
		{ value: NEW, label: '+ Nouvelle personne' },
		...people
			.filter( ( p ) => ! exclude.includes( p.id ) )
			.map( ( p ) => ( { value: String( p.id ), label: `${ p.pseudo }${ p.email ? ` (${ p.email })` : ' (sans mail)' }${ p.is_gm ? ' · MJ' : '' }` } ) ),
	];
	return (
		<>
			<SelectControl label={ label } value={ value.mode === NEW ? NEW : String( value.id || '' ) } options={ options } onChange={ ( v ) => onChange( v === NEW ? { mode: NEW, pseudo: '', email: '' } : { id: Number( v ) } ) } __nextHasNoMarginBottom />
			{ value.mode === NEW && (
				<div className="rt-grid">
					<TextControl label="Pseudo" value={ value.pseudo } onChange={ ( pseudo ) => onChange( { ...value, pseudo } ) } __nextHasNoMarginBottom />
					<TextControl label="Mail (facultatif)" type="email" help="Sans mail, la personne ne recevra ni récap ni rappel." value={ value.email } onChange={ ( email ) => onChange( { ...value, email } ) } __nextHasNoMarginBottom />
				</div>
			) }
		</>
	);
}

const toWho = ( v ) => ( v.mode === NEW ? { pseudo: v.pseudo, email: v.email } : { id: v.id } );

const ALT_LABELS = { shorter: 'Durée réduite', other_time: 'Autre horaire', other_day: 'Autre jour' };

/**
 * Création / modification d'une table par les orgas, avec ses inscrit·es.
 * initial : { starts_at, space_id, spot } quand on crée depuis la grille d'occupation.
 */
export default function GameModal( { board, game, initial, onBoard, onClose } ) {
	const { event, people, catalog } = board;
	const s = event.settings;

	const [ v, setV ] = useState( () => {
		const first = event.days[ 0 ];
		const start = game?.starts_at || initial?.starts_at || startTimes( first ).find( ( t ) => t.endsWith( '14:00' ) ) || startTimes( first )[ 0 ];
		return {
			title: game?.title || '',
			universe: game?.universe || '',
			description: game?.description || '',
			themes: game?.themes || [],
			triggers: game?.triggers || [],
			safety_tools: game?.safety_tools || [],
			duration: game?.duration || Math.min( 240, s.max_duration ),
			players_min: game?.players_min || s.players_min,
			players_max: game?.players_max || s.players_max,
			starts_at: start,
			day: eventDayOf( start, event.days ),
			place: initial?.space_id ? `${ initial.space_id }:${ initial.spot }` : game ? `${ game.space.id }:${ game.spot }` : '',
			gm: game ? { id: game.gm.id } : {},
		};
	} );
	const [ errors, setErrors ] = useState( [] );
	const [ alternatives, setAlternatives ] = useState( [] );
	const [ details, setDetails ] = useState( [] );
	const [ busy, setBusy ] = useState( false );
	const [ newPlayer, setNewPlayer ] = useState( {} );

	const set = ( patch ) => setV( ( x ) => ( { ...x, ...patch } ) );
	const current = game ? board.games.find( ( g ) => g.id === game.id ) || game : null;
	const day = event.days.find( ( d ) => d.date === v.day ) || event.days[ 0 ];

	const placeOptions = [
		{ value: '', label: 'Automatique (selon les options de placement)' },
		...event.spaces.flatMap( ( sp ) =>
			range( 1, sp.spot_count ).map( ( n ) => ( { value: `${ sp.id }:${ n }`, label: `${ sp.name } · table ${ n }` } ) )
		),
	];

	const act = async ( request, close = false ) => {
		setBusy( true );
		setErrors( [] );
		try {
			const result = await request();
			onBoard( result );
			setAlternatives( [] );
			if ( close ) {
				onClose();
			}
			return result;
		} catch ( e ) {
			setErrors( errorMessages( e ) );
			setAlternatives( e.code === 'no_slot' ? e.data?.alternatives || [] : [] );
			setDetails( e.code === 'no_slot' ? e.data?.details || [] : [] );
			return null;
		} finally {
			setBusy( false );
		}
	};

	const save = ( override = {} ) => {
		const x = { ...v, ...override };
		if ( override.starts_at ) {
			setV( { ...x, day: eventDayOf( x.starts_at, event.days ) } );
		}
		const moved = current && ( x.starts_at !== current.starts_at || Number( x.duration ) !== current.duration || x.place !== `${ current.space.id }:${ current.spot }` );
		// eslint-disable-next-line no-alert
		if ( moved && current.booked && ! window.confirm( `${ current.booked } joueureuse(s) inscrite(s). Celles qui ont un mail seront prévenues du changement. Continuer ?` ) ) {
			return;
		}
		const [ spaceId, spot ] = x.place ? x.place.split( ':' ).map( Number ) : [ 0, 0 ];
		act(
			() =>
				saveGame( event.id, game?.id, {
					title: x.title,
					universe: x.universe,
					description: x.description,
					themes: x.themes,
					triggers: x.triggers,
					safety_tools: x.safety_tools,
					duration: Number( x.duration ),
					players_min: Number( x.players_min ),
					players_max: Number( x.players_max ),
					starts_at: x.starts_at,
					gm: x.gm.id || x.gm.mode === NEW ? toWho( x.gm ) : null,
					place: spaceId ? { space_id: spaceId, spot } : null,
				} ),
			true
		);
	};

	const cancel = () => {
		const msg = current.booked
			? `Annuler « ${ current.title } » ? Les ${ current.booked } inscrit·es verront l’annulation sur la page (et par mail pour celles et ceux qui en ont un).`
			: `Annuler « ${ current.title } » ?`;
		// eslint-disable-next-line no-alert
		if ( window.confirm( msg ) ) {
			act( () => cancelGame( event.id, current.id ), true );
		}
	};

	return (
		<Modal title={ game ? `Modifier « ${ game.title } »` : 'Créer une table' } onRequestClose={ onClose } size="large" className="rt-game-modal">
			<div className="rt-grid">
				<TextControl label="Nom de la table" value={ v.title } onChange={ ( title ) => set( { title } ) } __nextHasNoMarginBottom />
				<TextControl label="Univers" list="rt-admin-universes" value={ v.universe } onChange={ ( universe ) => set( { universe } ) } __nextHasNoMarginBottom />
				<datalist id="rt-admin-universes">
					{ catalog.universes.map( ( u ) => (
						<option key={ u } value={ u } />
					) ) }
				</datalist>
			</div>
			<PersonPicker label="MJ" people={ people } value={ v.gm } onChange={ ( gm ) => set( { gm } ) } />
			<TextareaControl label="Description" rows={ 4 } value={ v.description } onChange={ ( description ) => set( { description } ) } __nextHasNoMarginBottom />

			<div className="rt-grid">
				<SelectControl
					label="Jour"
					value={ v.day }
					options={ event.days.map( ( d ) => ( { value: d.date, label: dayShort( d.date ) } ) ) }
					onChange={ ( date ) => {
						const next = event.days.find( ( d ) => d.date === date );
						const times = startTimes( next );
						set( { day: date, starts_at: times.find( ( t ) => t.slice( 11 ) === v.starts_at.slice( 11 ) ) || times[ 0 ] } );
					} }
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label="Début"
					value={ v.starts_at }
					options={ startTimes( day ).map( ( t ) => ( { value: t, label: hour( t ) + ( t.slice( 0, 10 ) !== day.date ? ' (nuit)' : '' ) } ) ) }
					onChange={ ( starts_at ) => set( { starts_at } ) } // eslint-disable-line camelcase
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label="Durée"
					value={ String( v.duration ) }
					options={ range( 30, s.max_duration, 15 ).map( ( m ) => ( { value: String( m ), label: fmtDuration( m ) } ) ) }
					onChange={ ( d ) => set( { duration: Number( d ) } ) }
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label="Joueureuses min"
					value={ String( v.players_min ) }
					options={ range( s.players_min, s.players_max ).map( ( n ) => ( { value: String( n ), label: String( n ) } ) ) }
					onChange={ ( n ) => set( { players_min: Number( n ), players_max: Math.max( Number( n ), v.players_max ) } ) }
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label="Joueureuses max"
					value={ String( v.players_max ) }
					options={ range( s.players_min, s.players_max ).map( ( n ) => ( { value: String( n ), label: String( n ) } ) ) }
					onChange={ ( n ) => set( { players_max: Number( n ), players_min: Math.min( Number( n ), v.players_min ) } ) }
					__nextHasNoMarginBottom
				/>
				<SelectControl label="Emplacement" value={ v.place } options={ placeOptions } onChange={ ( place ) => set( { place } ) } __nextHasNoMarginBottom />
			</div>
			<EndHint startsAt={ v.starts_at } minutes={ Number( v.duration ) } days={ event.days } />

			<Chips label="Thèmes" items={ catalog.themes } value={ v.themes } onChange={ ( themes ) => set( { themes } ) } />
			<Chips label="Triggers warnings" items={ catalog.triggers } value={ v.triggers } onChange={ ( triggers ) => set( { triggers } ) } />
			<Chips label="Outils de sécurité émotionnelle" items={ catalog.safety } value={ v.safety_tools } onChange={ ( safety_tools ) => set( { safety_tools } ) } // eslint-disable-line camelcase
			/>

			{ errors.length > 0 && (
				<Notice status="error" isDismissible={ false }>
					{ errors.join( ' ' ) }
					{ details.length > 0 && (
						<ul className="rt-reasons">
							{ details.map( ( d ) => (
								<li key={ d }>{ d }</li>
							) ) }
						</ul>
					) }
					{ alternatives.length > 0 && (
						<div className="rt-alts-admin">
							Possible :{ ' ' }
							{ alternatives.map( ( a ) => (
								<Button key={ `${ a.starts_at }-${ a.duration }` } variant="secondary" size="small" disabled={ busy } onClick={ () => save( { starts_at: a.starts_at, duration: a.duration, place: '' } ) }>
									{ ALT_LABELS[ a.kind ] } : { dayShort( eventDayOf( a.starts_at, event.days ) ) } { hour( a.starts_at ) } ({ fmtDuration( a.duration ) })
								</Button>
							) ) }
						</div>
					) }
				</Notice>
			) }

			<div className="rt-modal-actions">
				{ current && (
					<Button variant="tertiary" isDestructive disabled={ busy } onClick={ cancel }>
						Annuler la table
					</Button>
				) }
				<span />
				<Button variant="secondary" onClick={ onClose }>
					Fermer
				</Button>
				<Button variant="primary" isBusy={ busy } disabled={ busy } onClick={ () => save() }>
					{ game ? 'Enregistrer' : 'Créer la table' }
				</Button>
			</div>

			{ current && (
				<div className="rt-players">
					<h3>
						Inscrit·es ({ current.booked }/{ current.players_max })
					</h3>
					{ current.players.length === 0 && <p className="rt-hint">Personne pour l’instant.</p> }
					<ul>
						{ current.players.map( ( p ) => (
							<li key={ p.id }>
								{ p.pseudo } <span className="rt-hint">{ p.email || 'sans mail' }</span>{ ' ' }
								<Button variant="link" isDestructive disabled={ busy } onClick={ () => act( () => removePlayer( event.id, current.id, p.id ) ) }>
									Retirer
								</Button>
							</li>
						) ) }
					</ul>
					<div className="rt-row">
						<div className="rt-grow">
							<PersonPicker label="Inscrire quelqu’un" people={ people } value={ newPlayer } exclude={ [ ...current.players.map( ( p ) => p.id ), current.gm.id ] } onChange={ setNewPlayer } />
						</div>
						<Button
							variant="secondary"
							disabled={ busy || ! ( newPlayer.id || newPlayer.pseudo ) }
							onClick={ async () => {
								if ( await act( () => addPlayer( event.id, current.id, toWho( newPlayer ) ) ) ) {
									setNewPlayer( {} );
								}
							} }
						>
							Inscrire
						</Button>
					</div>
					<p className="rt-hint">Les orgas peuvent inscrire au-delà du plafond de places en ligne, jamais au-delà du maximum de la table.</p>
				</div>
			) }
		</Modal>
	);
}
