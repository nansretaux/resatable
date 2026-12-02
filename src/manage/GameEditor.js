import { useRef, useState } from '@wordpress/element';
import { FieldError, invalid, useRequired } from '../front/required';
import { Modal } from '../front/ui';
import { ConflictBox, useConflicts } from '../front/conflicts';
import { TagPicker } from '../front/GameForm';
import { addMinutes, dayShort, duration as fmtDuration, eventDayOf, hour, startTimes } from './time';

const NEW = 'new';

function range( from, to, step = 1 ) {
	const out = [];
	for ( let i = from; i <= to; i += step ) {
		out.push( i );
	}
	return out;
}

function Field( { label, children, field, error = '' } ) {
	return (
		<label className={ `rt-field${ invalid( error ) }` } data-field={ field }>
			<span>{ label }</span>
			{ children }
			<FieldError message={ error } />
		</label>
	);
}

/**
 * Création / modification d'une table par les orgas, avec ses inscrit·es.
 * Les conflits (date, horaire, durée, emplacement, MJ) s'affichent dès la saisie.
 * initial : { starts_at, space_id, spot } depuis la grille d'occupation, ou { gmId } depuis l'espace d'un·e MJ.
 */
export default function GameEditor( { data, game, initial, api, run, ask, busy, error, onCancelGame, onClose } ) {
	const { event, people, catalog } = data;
	const [ v, setV ] = useState( () => {
		const first = event.days[ 0 ];
		const times = startTimes( first );
		const start = game?.starts_at || initial?.starts_at || times.find( ( t ) => t.endsWith( '14:00' ) ) || times[ 0 ];
		let place = '';
		if ( initial?.space_id ) {
			place = `${ initial.space_id }:${ initial.spot }`;
		} else if ( game ) {
			place = `${ game.space.id }:${ game.spot }`;
		}
		return {
			title: game?.title || '',
			universe: game?.universe || '',
			description: game?.description || '',
			themes: game?.themes || [],
			triggers: game?.triggers || [],
			safety_tools: game?.safety_tools || [],
			duration: game?.duration || event.default_duration,
			players_min: game?.players_min || event.default_min,
			players_max: game?.players_max || event.default_max,
			starts_at: start,
			day: eventDayOf( start, event.days ),
			place,
			gm: game ? { id: game.gm.id } : { id: initial?.gmId },
		};
	} );
	const formRef = useRef();
	const [ player, setPlayer ] = useState( '' );

	const set = ( patch ) => setV( ( x ) => ( { ...x, ...patch } ) );
	const required = useRequired( [
		{ key: 'title', ok: v.title.trim().length >= 3, message: 'Donne un nom à la table (3 caractères minimum).' },
		{ key: 'gm', ok: !! v.gm.id || ( v.gm.mode === NEW && v.gm.pseudo?.trim().length >= 2 ), message: 'Choisis le ou la MJ.' },
		{ key: 'description', ok: !! v.description.trim(), message: 'Écris une description.' },
		{ key: 'themes', ok: ! catalog.themes.length || v.themes.length > 0, message: 'Choisis au moins un thème.' },
	] );
	const day = event.days.find( ( d ) => d.date === v.day ) || event.days[ 0 ];
	const isNewGm = v.gm.mode === NEW;
	const gm = isNewGm ? { pseudo: v.gm.pseudo, email: v.gm.email } : { id: v.gm.id };
	const [ spaceId, spot ] = v.place ? v.place.split( ':' ).map( Number ) : [ 0, 0 ];
	const place = spaceId ? { space_id: spaceId, spot } : null;

	const { conflicts, alternatives } = useConflicts( api.check, {
		starts_at: v.starts_at,
		duration: Number( v.duration ),
		place,
		gm: v.gm.id ? { id: v.gm.id } : null,
		game: game?.id || 0,
	} );

	const save = async () => {
		const next = await run(
			() =>
				api.saveGame( game?.id, {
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
					gm,
					place,
				} ),
			game ? 'Table modifiée.' : 'Table créée.'
		);
		if ( next ) {
			onClose();
		}
		return next;
	};

	const submit = ( e ) => {
		e.preventDefault();
		if ( ! required.check( formRef.current ) ) {
			return;
		}
		const moved = game && ( v.starts_at !== game.starts_at || Number( v.duration ) !== game.duration || v.place !== `${ game.space.id }:${ game.spot }` );
		if ( moved && game.booked ) {
			ask( {
				title: 'Déplacer cette table ?',
				message: `${ game.booked } personne(s) inscrite(s). Celles qui ont un mail seront prévenues du changement.`,
				label: 'Oui, déplacer',
				action: save,
			} );
			return;
		}
		save();
	};

	const limits = range( event.players_min, event.players_max );
	// Une ancienne table peut dépasser les limites actuelles : on garde sa valeur dans la liste.
	const withCurrent = ( list, n ) => ( list.includes( n ) ? list : [ ...list, n ].sort( ( a, b ) => a - b ) );
	const free = game ? people.filter( ( p ) => p.id !== game.gm.id && ! game.players.some( ( x ) => x.id === p.id ) ) : [];

	return (
		<Modal
			title={ game ? `Modifier « ${ game.title } »` : 'Créer une table' }
			onClose={ onClose }
			className="rt-modal--full rt-modal--wide"
			footer={
				<div className="rt-owner">
					{ game ? (
						<button type="button" className="rt-btn rt-btn--ghost" disabled={ busy } onClick={ () => onCancelGame( game ) }>
							Annuler la table
						</button>
					) : (
						<span />
					) }
					<button type="submit" form="rt-editor" className="rt-btn rt-btn--primary" disabled={ busy || conflicts.length > 0 }>
						{ game ? 'Enregistrer' : 'Créer la table' }
					</button>
				</div>
			}
		>
			<form id="rt-editor" onSubmit={ submit } ref={ formRef } noValidate>
				<div className="rt-grid2">
					<Field label="Nom de la table *" field="title" error={ required.errorFor( 'title' ) }>
						<input type="text" required minLength={ 3 } maxLength={ 120 } value={ v.title } onChange={ ( e ) => set( { title: e.target.value } ) } />
					</Field>
					<Field label="Univers">
						<input type="text" list="rt-editor-universes" maxLength={ 120 } value={ v.universe } onChange={ ( e ) => set( { universe: e.target.value } ) } />
					</Field>
				</div>
				<datalist id="rt-editor-universes">
					{ catalog.universes.map( ( u ) => (
						<option key={ u } value={ u } />
					) ) }
				</datalist>

				<Field label="MJ *" field="gm" error={ required.errorFor( 'gm' ) }>
					<select required value={ isNewGm ? NEW : v.gm.id || '' } onChange={ ( e ) => set( { gm: e.target.value === NEW ? { mode: NEW, pseudo: '', email: '' } : { id: Number( e.target.value ) || undefined } } ) }>
						<option value="">Choisir…</option>
						<option value={ NEW }>+ Nouvelle personne</option>
						{ people.map( ( p ) => (
							<option key={ p.id } value={ p.id }>
								{ p.pseudo }
								{ p.has_email ? '' : ' ⚡' }
								{ p.is_gm ? ' · MJ' : '' }
							</option>
						) ) }
					</select>
				</Field>
				{ isNewGm && (
					<div className="rt-grid2">
						<Field label="Pseudo *">
							<input type="text" required minLength={ 2 } maxLength={ 40 } value={ v.gm.pseudo } onChange={ ( e ) => set( { gm: { ...v.gm, pseudo: e.target.value } } ) } />
						</Field>
						<Field label="Mail (facultatif)">
							<input type="email" maxLength={ 190 } value={ v.gm.email } onChange={ ( e ) => set( { gm: { ...v.gm, email: e.target.value } } ) } />
						</Field>
					</div>
				) }

				<Field label="Description *" field="description" error={ required.errorFor( 'description' ) }>
					<textarea required rows={ 4 } maxLength={ 3000 } value={ v.description } onChange={ ( e ) => set( { description: e.target.value } ) } />
				</Field>

				<div className="rt-grid2">
					<Field label="Jour *">
						<select
							value={ v.day }
							onChange={ ( e ) => {
								const times = startTimes( event.days.find( ( d ) => d.date === e.target.value ) );
								set( { day: e.target.value, starts_at: times.find( ( t ) => t.slice( 11 ) === v.starts_at.slice( 11 ) ) || times[ 0 ] } );
							} }
						>
							{ event.days.map( ( d ) => (
								<option key={ d.date } value={ d.date }>
									{ dayShort( d.date ) }
								</option>
							) ) }
						</select>
					</Field>
					<Field label="Début *">
						<select value={ v.starts_at } onChange={ ( e ) => set( { starts_at: e.target.value } ) }>
							{ withCurrent( startTimes( day ), v.starts_at ).map( ( t ) => (
								<option key={ t } value={ t }>
									{ hour( t ) }
									{ t.slice( 0, 10 ) !== day.date ? ' (nuit)' : '' }
								</option>
							) ) }
						</select>
					</Field>
					<Field label="Durée *">
						<select value={ v.duration } onChange={ ( e ) => set( { duration: Number( e.target.value ) } ) }>
							{ withCurrent( range( 30, event.max_duration, 15 ), Number( v.duration ) ).map( ( m ) => (
								<option key={ m } value={ m }>
									{ fmtDuration( m ) }
								</option>
							) ) }
						</select>
						{ conflicts.length === 0 && <small className="rt-endhint">Fin : { hour( addMinutes( v.starts_at, Number( v.duration ) ) ) }.</small> }
					</Field>
					<Field label="Emplacement">
						<select value={ v.place } onChange={ ( e ) => set( { place: e.target.value } ) }>
							<option value="">Automatique</option>
							{ event.spaces.flatMap( ( sp ) =>
								range( 1, sp.spot_count ).map( ( n ) => (
									<option key={ `${ sp.id }:${ n }` } value={ `${ sp.id }:${ n }` }>
										{ sp.name }, table { n }
									</option>
								) )
							) }
						</select>
					</Field>
				</div>
				<ConflictBox
					conflicts={ conflicts }
					alternatives={ alternatives }
					days={ event.days }
					onPick={ ( a ) => set( { starts_at: a.starts_at, duration: a.duration, day: eventDayOf( a.starts_at, event.days ), place: '' } ) }
				/>

				<div className="rt-grid2">
					<Field label="Joueureuses min *">
						<select value={ v.players_min } onChange={ ( e ) => set( { players_min: Number( e.target.value ), players_max: Math.max( Number( e.target.value ), v.players_max ) } ) }>
							{ withCurrent( limits, v.players_min ).map( ( n ) => (
								<option key={ n }>{ n }</option>
							) ) }
						</select>
					</Field>
					<Field label="Joueureuses max *">
						<select value={ v.players_max } onChange={ ( e ) => set( { players_max: Number( e.target.value ), players_min: Math.min( Number( e.target.value ), v.players_min ) } ) }>
							{ withCurrent( limits, v.players_max ).map( ( n ) => (
								<option key={ n }>{ n }</option>
							) ) }
						</select>
					</Field>
				</div>

				<TagPicker label="Thèmes *" field="themes" error={ required.errorFor( 'themes' ) } items={ catalog.themes } value={ v.themes } onChange={ ( themes ) => set( { themes } ) } />
				<TagPicker label="Triggers warnings" help="Touche un tag pour voir son explication." items={ catalog.triggers } value={ v.triggers } onChange={ ( triggers ) => set( { triggers } ) } />
				<TagPicker
					label="Outils de sécurité émotionnelle"
					help="Touche un tag pour voir son explication."
					items={ catalog.safety }
					value={ v.safety_tools }
					onChange={ ( safety_tools ) => set( { safety_tools } ) } // eslint-disable-line camelcase
				/>
				<p className="rt-muted rt-small">* Champs obligatoires</p>
				{ error && (
					<p className="rt-error" role="alert">
						{ error }
					</p>
				) }
			</form>

			{ game && (
				<section className="rt-editor__players">
					<h3>
						Inscrit·es ({ game.booked }/{ game.players_max })
					</h3>
					{ game.players.length === 0 && <p className="rt-muted">Personne pour l’instant.</p> }
					<ul>
						{ game.players.map( ( p ) => (
							<li key={ p.id }>
								{ p.pseudo }
								{ ! p.has_email && ' ⚡' }{ ' ' }
								<button
									type="button"
									className="rt-link rt-link--danger"
									disabled={ busy }
									onClick={ () =>
										ask( {
											title: 'Retirer cette personne ?',
											message: `Retirer ${ p.pseudo } de « ${ game.title } » ?`,
											label: 'Oui, retirer',
											action: () => run( () => api.unbook( game.id, p.id ), 'Inscription annulée.' ),
										} )
									}
								>
									Retirer
								</button>
							</li>
						) ) }
					</ul>
					{ game.booked < game.players_max && (
						<div className="rt-editor__add">
							<Field label="Inscrire quelqu’un">
								<select value={ player } onChange={ ( e ) => setPlayer( e.target.value ) }>
									<option value="">Choisir…</option>
									{ free.map( ( p ) => (
										<option key={ p.id } value={ p.id }>
											{ p.pseudo }
											{ p.has_email ? '' : ' ⚡' }
										</option>
									) ) }
								</select>
							</Field>
							<button
								type="button"
								className="rt-btn"
								disabled={ busy || ! player }
								onClick={ async () => {
									if ( await run( () => api.book( game.id, Number( player ) ), 'Inscription enregistrée.' ) ) {
										setPlayer( '' );
									}
								} }
							>
								Inscrire
							</button>
						</div>
					) }
				</section>
			) }
		</Modal>
	);
}
