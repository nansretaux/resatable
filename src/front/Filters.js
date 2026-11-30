import { useState } from '@wordpress/element';
import { Modal, IconFilter } from './ui';
import { dayShort, eventDayOf } from './format';

export const EMPTY_FILTERS = {
	q: '',
	days: [],
	slots: [],
	durations: [],
	sizes: [],
	spots: [],
	themes: [],
	universe: '',
	almostOnly: false,
	hideFull: false,
	favOnly: false,
};

// Seules les valeurs présentes dans les tables sont proposées (« Nuit » n'apparaît que s'il y a des tables après minuit).
const SLOTS = [
	{ id: 'morning', label: 'Matin' },
	{ id: 'afternoon', label: 'Après-midi' },
	{ id: 'evening', label: 'Soirée' },
	{ id: 'night', label: 'Nuit' },
];
const DURATIONS = [
	{ id: 'lt1', label: 'Moins de 1h' },
	{ id: '1to2', label: '1 à 2h' },
	{ id: '2to4', label: '2 à 4h' },
	{ id: '4to6', label: '4 à 6h' },
	{ id: 'gt6', label: 'Plus de 6h' },
];
const SPOTS = [
	{ id: '1', label: '1' },
	{ id: '2', label: '2' },
	{ id: '3', label: '3' },
	{ id: '4', label: '4' },
	{ id: '5', label: '5 ou plus' },
];
const SIZES = [
	{ id: 'small', label: 'Jusqu’à 4' },
	{ id: 'medium', label: '5 ou 6' },
	{ id: 'large', label: '7 et plus' },
];

/** Matin 6h–12h, après-midi 12h–18h, soirée 18h–minuit, nuit minuit–6h (heure de début). */
function slotOf( startsAt ) {
	const h = Number( startsAt.slice( 11, 13 ) );
	if ( h < 6 ) {
		return 'night';
	}
	if ( h < 12 ) {
		return 'morning';
	}
	return h < 18 ? 'afternoon' : 'evening';
}
const durationOf = ( m ) => {
	if ( m < 60 ) {
		return 'lt1';
	}
	if ( m <= 120 ) {
		return '1to2';
	}
	if ( m <= 240 ) {
		return '2to4';
	}
	return m <= 360 ? '4to6' : 'gt6';
};
/** Places encore réservables en ligne (0 si la table est complète ou terminée). */
const spotsOf = ( g ) => {
	const left = g.ended ? 0 : Math.max( 0, g.capacity - g.booked );
	if ( ! left ) {
		return '0';
	}
	return String( Math.min( left, 5 ) );
};
const sizeOf = ( n ) => {
	if ( n <= 4 ) {
		return 'small';
	}
	return n <= 6 ? 'medium' : 'large';
};

const normalize = ( s ) =>
	s
		.toLowerCase()
		.normalize( 'NFD' )
		.replace( /[̀-ͯ]/g, '' );

export function applyFilters( games, f, days, favorites = [] ) {
	const q = normalize( f.q.trim() );
	return games.filter( ( g ) => {
		if ( q && ! normalize( `${ g.title } ${ g.universe } ${ g.gm.pseudo }` ).includes( q ) ) {
			return false;
		}
		if ( f.days.length && ! f.days.includes( eventDayOf( g.starts_at, days ) ) ) {
			return false;
		}
		if ( f.slots.length && ! f.slots.includes( slotOf( g.starts_at ) ) ) {
			return false;
		}
		if ( f.durations.length && ! f.durations.includes( durationOf( g.duration ) ) ) {
			return false;
		}
		if ( f.sizes.length && ! f.sizes.includes( sizeOf( g.players_max ) ) ) {
			return false;
		}
		if ( f.spots.length && ! f.spots.includes( spotsOf( g ) ) ) {
			return false;
		}
		if ( f.themes.length && ! f.themes.some( ( t ) => g.themes.includes( t ) ) ) {
			return false;
		}
		if ( f.universe && g.universe !== f.universe ) {
			return false;
		}
		if ( f.favOnly && ! favorites.includes( g.id ) ) {
			return false;
		}
		if ( f.almostOnly && g.fill !== 'almost' ) {
			return false;
		}
		if ( f.hideFull && ( g.fill === 'full' || g.fill === 'full_online' || g.ended ) ) {
			return false;
		}
		return true;
	} );
}

export function countFilters( f ) {
	return (
		f.days.length +
		f.slots.length +
		f.durations.length +
		f.sizes.length +
		f.spots.length +
		f.themes.length +
		( f.universe ? 1 : 0 ) +
		( f.almostOnly ? 1 : 0 ) +
		( f.hideFull ? 1 : 0 ) +
		( f.favOnly ? 1 : 0 )
	);
}

function Chips( { label, options, value, onChange } ) {
	if ( options.length < 2 ) {
		return null;
	}
	const toggle = ( id ) =>
		onChange( value.includes( id ) ? value.filter( ( v ) => v !== id ) : [ ...value, id ] );
	return (
		<fieldset className="rt-filter">
			<legend>{ label }</legend>
			<div className="rt-chips">
				{ options.map( ( o ) => (
					<button
						type="button"
						key={ o.id }
						className={ `rt-chip${ value.includes( o.id ) ? ' is-on' : '' }` }
						aria-pressed={ value.includes( o.id ) }
						onClick={ () => toggle( o.id ) }
					>
						{ o.label }
					</button>
				) ) }
			</div>
		</fieldset>
	);
}

function Switch( { label, checked, onChange } ) {
	return (
		<label className="rt-switch">
			<input type="checkbox" checked={ checked } onChange={ ( e ) => onChange( e.target.checked ) } />
			<span className="rt-switch__track" aria-hidden="true" />
			<span>{ label }</span>
		</label>
	);
}

/** Pastille à bascule (filtres rapides). */
function Toggle( { label, on, onClick } ) {
	return (
		<button type="button" className={ `rt-chip${ on ? ' is-on' : '' }` } aria-pressed={ on } onClick={ onClick }>
			{ label }
		</button>
	);
}

/** withFavorites : personne identifiée (sinon le filtre « Favoris » n'a pas de sens). */
export function Filters( { filters, onChange, games, days, catalog, shown, withFavorites = false } ) {
	const [ open, setOpen ] = useState( false );
	const set = ( patch ) => onChange( { ...filters, ...patch } );
	const active = countFilters( filters );

	// On ne propose que les valeurs présentes dans les tables.
	const presentThemes = catalog.themes.filter( ( t ) => games.some( ( g ) => g.themes.includes( t.id ) ) );
	const universes = [ ...new Set( games.map( ( g ) => g.universe ).filter( Boolean ) ) ].sort( ( a, b ) =>
		a.localeCompare( b, 'fr' )
	);
	const keep = ( list, fn ) => list.filter( ( o ) => games.some( ( g ) => fn( g ) === o.id ) );

	return (
		<div className="rt-filters">
			<div className="rt-filters__bar">
				<input
					type="search"
					className="rt-search"
					placeholder="Rechercher : titre, univers, MJ…"
					aria-label="Rechercher une table"
					value={ filters.q }
					onChange={ ( e ) => set( { q: e.target.value } ) }
				/>
				<button
					type="button"
					className={ `rt-btn rt-btn--ghost${ active ? ' has-count' : '' }` }
					aria-haspopup="dialog"
					onClick={ () => setOpen( true ) }
				>
					<IconFilter /> Filtres{ active ? ` (${ active })` : '' }
				</button>
			</div>
			<div className="rt-quick">
				{ days.length > 1 &&
					days.map( ( d ) => (
						<Toggle
							key={ d.date }
							label={ dayShort( d.date ) }
							on={ filters.days.includes( d.date ) }
							onClick={ () =>
								set( { days: filters.days.includes( d.date ) ? filters.days.filter( ( x ) => x !== d.date ) : [ ...filters.days, d.date ] } )
							}
						/>
					) ) }
				<Toggle label="🪑Places restantes" on={ filters.hideFull } onClick={ () => set( { hideFull: ! filters.hideFull } ) } />
				{ withFavorites && <Toggle label="⭐Favoris" on={ filters.favOnly } onClick={ () => set( { favOnly: ! filters.favOnly } ) } /> }
			</div>

			{ open && (
				<Modal
					title="Filtres"
					onClose={ () => setOpen( false ) }
					footer={
						<div className="rt-filters__foot">
							<button
								type="button"
								className="rt-btn rt-btn--ghost"
								disabled={ ! active && ! filters.q }
								onClick={ () => onChange( EMPTY_FILTERS ) }
							>
								Tout effacer
							</button>
							<button type="button" className="rt-btn rt-btn--primary" onClick={ () => setOpen( false ) }>
								Voir { shown } table{ shown > 1 ? 's' : '' }
							</button>
						</div>
					}
				>
					<Chips
						label="Jour"
						options={ days.map( ( d ) => ( { id: d.date, label: dayShort( d.date ) } ) ) }
						value={ filters.days }
						onChange={ ( v ) => set( { days: v } ) }
					/>
					<Chips
						label="Horaires"
						options={ keep( SLOTS, ( g ) => slotOf( g.starts_at ) ) }
						value={ filters.slots }
						onChange={ ( v ) => set( { slots: v } ) }
					/>
					<Chips
						label="Durée"
						options={ keep( DURATIONS, ( g ) => durationOf( g.duration ) ) }
						value={ filters.durations }
						onChange={ ( v ) => set( { durations: v } ) }
					/>
					<Chips
						label="🪑Places restantes"
						options={ keep( SPOTS, spotsOf ) }
						value={ filters.spots }
						onChange={ ( v ) => set( { spots: v } ) }
					/>
					{ withFavorites && (
						<fieldset className="rt-filter">
							<legend>⭐Favoris</legend>
							<div className="rt-chips">
								<Toggle label="Seulement mes favoris" on={ filters.favOnly } onClick={ () => set( { favOnly: ! filters.favOnly } ) } />
							</div>
						</fieldset>
					) }
					<Chips
						label="Joueureuses max"
						options={ keep( SIZES, ( g ) => sizeOf( g.players_max ) ) }
						value={ filters.sizes }
						onChange={ ( v ) => set( { sizes: v } ) }
					/>
					<Chips
						label="Thèmes"
						options={ presentThemes }
						value={ filters.themes }
						onChange={ ( v ) => set( { themes: v } ) }
					/>
					{ universes.length > 1 && (
						<label className="rt-filter rt-field">
							<span>Univers</span>
							<select value={ filters.universe } onChange={ ( e ) => set( { universe: e.target.value } ) }>
								<option value="">Tous les univers</option>
								{ universes.map( ( u ) => (
									<option key={ u } value={ u }>
										{ u }
									</option>
								) ) }
							</select>
						</label>
					) }
					<div className="rt-filter">
						<Switch
							label="Seulement les tables presque complètes"
							checked={ filters.almostOnly }
							onChange={ ( v ) => set( { almostOnly: v } ) }
						/>
						<Switch
							label="Masquer les tables complètes"
							checked={ filters.hideFull }
							onChange={ ( v ) => set( { hideFull: v } ) }
						/>
					</div>
				</Modal>
			) }
		</div>
	);
}
