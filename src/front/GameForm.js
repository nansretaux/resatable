import { useEffect, useRef, useState } from '@wordpress/element';
import { Modal } from './ui';
import { ConflictBox, useConflicts } from './conflicts';
import { FieldError, invalid, useRequired } from './required';
import { dayLong, dayRanges, dayShort, duration as fmtDuration, eventDayOf, hour, parseLocal } from './format';

const STEP = 15;

const pad = ( n ) => String( n ).padStart( 2, '0' );
const toLocal = ( d ) =>
	`${ d.getFullYear() }-${ pad( d.getMonth() + 1 ) }-${ pad( d.getDate() ) } ${ pad( d.getHours() ) }:${ pad( d.getMinutes() ) }`;

/** Heures de début possibles pour une journée, hors pauses (une journée qui finit après minuit continue le lendemain). */
function startTimes( day ) {
	const ranges = dayRanges( day );
	const start = parseLocal( `${ day.date } ${ day.start }` );
	const end = parseLocal( `${ day.date } ${ day.end }` );
	if ( day.end <= day.start ) {
		end.setDate( end.getDate() + 1 );
	}
	const out = [];
	for ( const t = new Date( start ); t < end; t.setMinutes( t.getMinutes() + STEP ) ) {
		const value = toLocal( t );
		if ( ! ranges.some( ( r ) => value >= r.start && value < r.end ) ) {
			continue;
		}
		out.push( {
			value,
			label: hour( value ) + ( value.slice( 0, 10 ) !== day.date ? ' (nuit)' : '' ),
		} );
	}
	return out;
}

function range( from, to, step = 1 ) {
	const out = [];
	for ( let i = from; i <= to; i += step ) {
		out.push( i );
	}
	return out;
}

/** Tags à choisir ; toucher un tag affiche aussi son explication. */
export function TagPicker( { label, help, items, value, onChange, error = '', field } ) {
	const [ shown, setShown ] = useState( null );
	const toggle = ( id ) => {
		const on = ! value.includes( id );
		onChange( on ? [ ...value, id ] : value.filter( ( v ) => v !== id ) );
		setShown( on ? id : null ); // L'explication disparaît quand on retire le tag.
	};
	const current = items.find( ( i ) => i.id === shown && i.description );
	return (
		<fieldset className={ `rt-filter${ invalid( error ) }` } data-field={ field }>
			<legend>{ label }</legend>
			{ help && <p className="rt-muted rt-small">{ help }</p> }
			<div className="rt-chips">
				{ items.map( ( item ) => (
					<button
						type="button"
						key={ item.id }
						title={ item.description }
						className={ `rt-chip${ value.includes( item.id ) ? ' is-on' : '' }` }
						aria-pressed={ value.includes( item.id ) }
						onClick={ () => toggle( item.id ) }
					>
						{ item.label }
					</button>
				) ) }
			</div>
			{ current && (
				<p className="rt-tag-desc rt-tag-desc--form">
					<strong>{ current.label } :</strong> { current.description }
				</p>
			) }
			<FieldError message={ error } />
		</fieldset>
	);
}

function initialValues( game, event ) {
	if ( game ) {
		return {
			title: game.title,
			universe: game.universe,
			description: game.description,
			themes: game.themes,
			triggers: game.triggers,
			safety_tools: game.safety_tools,
			duration: game.duration,
			players_min: game.players_min,
			players_max: game.players_max,
			day: eventDayOf( game.starts_at, event.days ),
			starts_at: game.starts_at,
		};
	}
	const first = event.days[ 0 ];
	const times = startTimes( first );
	const preferred = times.find( ( t ) => t.value.endsWith( '14:00' ) ) || times[ 0 ];
	return {
		title: '',
		universe: '',
		description: '',
		themes: [],
		triggers: [],
		safety_tools: [],
		// Valeurs par défaut réglées par les orgas.
		duration: event.default_duration,
		players_min: event.default_min,
		players_max: event.default_max,
		day: first.date,
		starts_at: preferred?.value || '',
	};
}

const ALT_LABELS = {
	shorter: 'Même heure, durée un peu réduite',
	other_time: 'Autre horaire',
	other_day: 'Autre jour',
};

export default function GameForm( { api, event, catalog, game, booked = 0, onSaved, onClose } ) {
	const [ values, setValues ] = useState( () => initialValues( game, event ) );
	const [ view, setView ] = useState( 'form' ); // form | alternatives | confirm-move | done
	const [ errors, setErrors ] = useState( [] );
	const [ alternatives, setAlternatives ] = useState( [] );
	const [ noSlotMessage, setNoSlotMessage ] = useState( '' );
	const [ noSlotDetails, setNoSlotDetails ] = useState( [] );
	const [ saved, setSaved ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	const set = ( patch ) => setValues( ( v ) => ( { ...v, ...patch } ) );
	const formRef = useRef();
	const required = useRequired( [
		{ key: 'title', ok: values.title.trim().length >= 3, message: 'Donne un nom à ta table (3 caractères minimum).' },
		{ key: 'description', ok: !! values.description.trim(), message: 'Écris une description.' },
		{ key: 'themes', ok: ! catalog.themes.length || values.themes.length > 0, message: 'Choisis au moins un thème.' },
	] );
	const day = event.days.find( ( d ) => d.date === values.day ) || event.days[ 0 ];
	const times = startTimes( day );
	const endsAt = values.starts_at && toLocal( new Date( parseLocal( values.starts_at ).getTime() + Number( values.duration ) * 60000 ) );
	const { conflicts, alternatives: fixes } = useConflicts( api.check, {
		starts_at: values.starts_at,
		duration: Number( values.duration ),
		game: game?.id || 0,
	} );

	// Après création : retour automatique à la page (avec un bouton pour ne pas attendre).
	const closeRef = useRef( onClose );
	closeRef.current = onClose;
	useEffect( () => {
		if ( view !== 'done' || game ) {
			return undefined;
		}
		const timer = setTimeout( () => closeRef.current(), 6000 );
		return () => clearTimeout( timer );
	}, [ view, game ] );

	const scheduleChanged = ( v ) => game && ( v.starts_at !== game.starts_at || Number( v.duration ) !== game.duration );

	const submit = async ( override = {}, confirmed = false ) => {
		const v = { ...values, ...override };
		if ( ! required.check( formRef.current ) ) {
			setView( 'form' );
			return;
		}
		if ( override.starts_at ) {
			setValues( { ...v, day: eventDayOf( v.starts_at, event.days ) } );
		}
		if ( booked && scheduleChanged( v ) && ! confirmed ) {
			setView( 'confirm-move' );
			return;
		}
		setBusy( true );
		setErrors( [] );
		const payload = {
			title: v.title,
			universe: v.universe,
			description: v.description,
			themes: v.themes,
			triggers: v.triggers,
			safety_tools: v.safety_tools,
			duration: Number( v.duration ),
			players_min: Number( v.players_min ),
			players_max: Number( v.players_max ),
			starts_at: v.starts_at,
		};
		try {
			const data = game ? await api.updateGame( game.id, payload ) : await api.createGame( payload );
			onSaved( data );
			setSaved( data.games.find( ( g ) => g.id === data.saved ) || null );
			setView( 'done' );
		} catch ( e ) {
			if ( e.code === 'no_slot' ) {
				setNoSlotMessage( e.message );
				setNoSlotDetails( e.data?.details || [] );
				setAlternatives( e.data?.alternatives || [] );
				setView( 'alternatives' );
			} else {
				setErrors( e.data?.messages || [ e.message ] );
				setView( 'form' );
			}
		} finally {
			setBusy( false );
		}
	};

	const title = game ? 'Modifier ma table' : 'Créer ma table';

	if ( view === 'done' ) {
		return (
			<Modal title={ game ? 'Table modifiée !' : 'Ta table est créée !' } onClose={ onClose } className="rt-modal--small">
				{ saved && (
					<div className="rt-done">
						<p className="rt-done__title">{ saved.title }</p>
						<p>
							{ dayLong( eventDayOf( saved.starts_at, event.days ) ) }, { hour( saved.starts_at ) }–{ hour( saved.ends_at ) }
						</p>
						<p>
							{ saved.space.name }, table { saved.spot }
							{ saved.space.location && ` (${ saved.space.location })` }
						</p>
					</div>
				) }
				{ ! game && <p className="rt-muted rt-small">Retour à la page dans quelques secondes…</p> }
				<div className="rt-stack">
					<button type="button" className="rt-btn rt-btn--primary" onClick={ onClose }>
						Revenir aux tables
					</button>
				</div>
			</Modal>
		);
	}

	if ( view === 'confirm-move' ) {
		return (
			<Modal title="Des joueureuses sont inscrit·es" onClose={ () => setView( 'form' ) } className="rt-modal--small">
				<p>
					{ booked } joueureuse{ booked > 1 ? 's sont' : ' est' } déjà inscrit·e{ booked > 1 ? 's' : '' } à ta
					table. Pense à prévenir { booked > 1 ? 'ces personnes' : 'cette personne' } du changement
					d’horaire.
				</p>
				<div className="rt-stack">
					<button type="button" className="rt-btn rt-btn--primary" disabled={ busy } onClick={ () => submit( {}, true ) }>
						Modifier quand même
					</button>
					<button type="button" className="rt-btn rt-btn--ghost" onClick={ () => setView( 'form' ) }>
						Revenir à ma table
					</button>
				</div>
			</Modal>
		);
	}

	if ( view === 'alternatives' ) {
		return (
			<Modal title="Pas de place à cet horaire" onClose={ onClose }>
				<p>{ noSlotMessage }</p>
				{ noSlotDetails.length > 0 && (
					<ul className="rt-reasons">
						{ noSlotDetails.map( ( d ) => (
							<li key={ d }>{ d }</li>
						) ) }
					</ul>
				) }
				{ alternatives.length > 0 ? (
					<>
						<p className="rt-muted">Voici ce qui est possible :</p>
						<div className="rt-alts">
							{ alternatives.map( ( a ) => {
								const end = new Date( parseLocal( a.starts_at ).getTime() + a.duration * 60000 );
								return (
									<button
										type="button"
										key={ `${ a.starts_at }-${ a.duration }` }
										className="rt-alt"
										disabled={ busy }
										onClick={ () => submit( { starts_at: a.starts_at, duration: a.duration }, true ) }
									>
										<span className="rt-alt__kind">{ ALT_LABELS[ a.kind ] }</span>
										<span>
											{ dayShort( eventDayOf( a.starts_at, event.days ) ) }, { hour( a.starts_at ) }–
											{ hour( toLocal( end ) ) } ({ fmtDuration( a.duration ) })
										</span>
									</button>
								);
							} ) }
						</div>
					</>
				) : (
					<p className="rt-muted">
						Aucun autre horaire n’est libre avec cette durée. Essaie une durée plus courte ou
						contacte les orgas.
					</p>
				) }
				<div className="rt-stack">
					<button type="button" className="rt-btn rt-btn--ghost" onClick={ () => setView( 'form' ) }>
						Revenir modifier ma table
					</button>
				</div>
			</Modal>
		);
	}

	const players = range( event.players_min, event.players_max );

	return (
		<Modal
			title={ title }
			onClose={ onClose }
			footer={
				<button type="submit" form="rt-game-form" className="rt-btn rt-btn--primary rt-btn--block" disabled={ busy || conflicts.length > 0 }>
					{ busy ? 'Recherche d’une place…' : title === 'Créer ma table' ? 'Créer ma table' : 'Enregistrer' }
				</button>
			}
		>
			<form
				id="rt-game-form"
				className="rt-form"
				ref={ formRef }
				noValidate
				onSubmit={ ( e ) => {
					e.preventDefault();
					submit();
				} }
			>
				<label className={ `rt-field${ invalid( required.errorFor( 'title' ) ) }` } data-field="title">
					<span>Nom de la table *</span>
					<input type="text" required minLength={ 3 } maxLength={ 120 } value={ values.title } onChange={ ( e ) => set( { title: e.target.value } ) } />
					<FieldError message={ required.errorFor( 'title' ) } />
				</label>

				<label className="rt-field">
					<span>Univers</span>
					<input
						type="text"
						list="rt-universes"
						maxLength={ 120 }
						placeholder="Commence à taper : Cthulhu, D&D…"
						value={ values.universe }
						onChange={ ( e ) => set( { universe: e.target.value } ) }
					/>
					<datalist id="rt-universes">
						{ catalog.universes.map( ( u ) => (
							<option key={ u } value={ u } />
						) ) }
					</datalist>
				</label>

				<label className={ `rt-field${ invalid( required.errorFor( 'description' ) ) }` } data-field="description">
					<span>Description *</span>
					<textarea
						required
						rows={ 5 }
						maxLength={ 3000 }
						placeholder="Le pitch, le ton, le niveau attendu (débutant·es bienvenu·es ?)…"
						value={ values.description }
						onChange={ ( e ) => set( { description: e.target.value } ) }
					/>
					<FieldError message={ required.errorFor( 'description' ) } />
				</label>

				<div className="rt-grid2">
					<label className="rt-field">
						<span>Jour *</span>
						<select
							value={ values.day }
							onChange={ ( e ) => {
								const next = event.days.find( ( d ) => d.date === e.target.value );
								const sameTime = startTimes( next ).find( ( t ) => t.value.slice( 11 ) === values.starts_at.slice( 11 ) );
								set( { day: next.date, starts_at: ( sameTime || startTimes( next )[ 0 ] ).value } );
							} }
						>
							{ event.days.map( ( d ) => (
								<option key={ d.date } value={ d.date }>
									{ dayShort( d.date ) }
								</option>
							) ) }
						</select>
					</label>
					<label className="rt-field">
						<span>Heure de début *</span>
						<select value={ values.starts_at } onChange={ ( e ) => set( { starts_at: e.target.value } ) }>
							{ times.map( ( t ) => (
								<option key={ t.value } value={ t.value }>
									{ t.label }
								</option>
							) ) }
						</select>
					</label>
					<label className="rt-field">
						<span>Durée *</span>
						<select value={ values.duration } onChange={ ( e ) => set( { duration: Number( e.target.value ) } ) }>
							{ range( 30, event.max_duration, STEP ).map( ( m ) => (
								<option key={ m } value={ m }>
									{ fmtDuration( m ) }
								</option>
							) ) }
						</select>
						{ conflicts.length === 0 && endsAt && <small className="rt-endhint">Ta table finira à { hour( endsAt ) }.</small> }
					</label>
				</div>
				<ConflictBox
					conflicts={ conflicts }
					alternatives={ fixes }
					days={ event.days }
					onPick={ ( a ) => set( { starts_at: a.starts_at, duration: a.duration, day: eventDayOf( a.starts_at, event.days ) } ) }
				/>
				<div className="rt-grid2">
					<label className="rt-field">
						<span>Joueureuses min *</span>
						<select
							value={ values.players_min }
							onChange={ ( e ) => {
								const min = Number( e.target.value );
								set( { players_min: min, players_max: Math.max( min, values.players_max ) } );
							} }
						>
							{ players.map( ( n ) => (
								<option key={ n } value={ n }>
									{ n }
								</option>
							) ) }
						</select>
					</label>
					<label className="rt-field">
						<span>Joueureuses max *</span>
						<select
							value={ values.players_max }
							onChange={ ( e ) => {
								const max = Number( e.target.value );
								set( { players_max: max, players_min: Math.min( max, values.players_min ) } );
							} }
						>
							{ players.map( ( n ) => (
								<option key={ n } value={ n }>
									{ n }
								</option>
							) ) }
						</select>
					</label>
				</div>

				<TagPicker
					label="Thèmes *"
					field="themes"
					error={ required.errorFor( 'themes' ) }
					items={ catalog.themes }
					value={ values.themes }
					onChange={ ( themes ) => set( { themes } ) }
				/>
				<TagPicker
					label="Triggers warnings"
					help="Les sujets sensibles qui peuvent apparaître. Touche un tag pour voir son explication."
					items={ catalog.triggers }
					value={ values.triggers }
					onChange={ ( triggers ) => set( { triggers } ) }
				/>
				<TagPicker
					label="Outils de sécurité émotionnelle"
					help="Touche un tag pour voir son explication."
					items={ catalog.safety }
					value={ values.safety_tools }
					onChange={ ( safety_tools ) => set( { safety_tools } ) } // eslint-disable-line camelcase
				/>

				<p className="rt-muted rt-small">* Champs obligatoires</p>

				{ errors.length > 0 && (
					<ul className="rt-error">
						{ errors.map( ( m ) => (
							<li key={ m }>{ m }</li>
						) ) }
					</ul>
				) }
			</form>
		</Modal>
	);
}
