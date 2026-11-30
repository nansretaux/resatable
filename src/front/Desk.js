import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { createApi } from './api';
import { Confirm, ThemeVars, Toast } from './ui';
import { EMPTY_FILTERS, Filters, applyFilters } from './Filters';
import { FillBadge } from './Games';
import Hero from './Hero';
import { dayLong, dayShort, duration, eventDayOf, hour } from './format';

const norm = ( s ) =>
	s
		.toLowerCase()
		.normalize( 'NFD' )
		.replace( /\p{M}/gu, '' );

function Row( { game, days, children } ) {
	return (
		<div className="rt-desk__row">
			<div>
				<strong>{ game.title }</strong>
				<div className="rt-muted rt-small">
					{ dayShort( eventDayOf( game.starts_at, days ) ) } · { hour( game.starts_at ) }–{ hour( game.ends_at ) } (
					{ duration( game.duration ) }) · { game.space.name }, table n°{ game.spot } · MJ : { game.gm.pseudo }
				</div>
				<FillBadge game={ game } />
			</div>
			{ children }
		</div>
	);
}

/**
 * Inscription Rapide ⚡ (lien secret ?inscription-rapide=…) : les bénévoles ajoutent une personne, mail facultatif,
 * et gèrent ses inscriptions. Les mails ne sont jamais affichés.
 */
export default function Desk( { slug, token, themeVars } ) {
	const api = useMemo( () => createApi( slug, () => null, token ), [ slug, token ] );
	const [ data, setData ] = useState( null );
	const [ loadError, setLoadError ] = useState( null );
	const [ personId, setPersonId ] = useState( null );
	const [ draft, setDraft ] = useState( { pseudo: '', email: '' } );
	const [ newEmail, setNewEmail ] = useState( '' );
	const [ q, setQ ] = useState( '' );
	const [ filters, setFilters ] = useState( EMPTY_FILTERS );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ cancel, setCancel ] = useState( null );
	const [ toast, setToast ] = useState( null );
	const timer = useRef();

	useEffect( () => {
		api.desk
			.load()
			.then( setData )
			.catch( ( e ) => setLoadError( e.message ) );
	}, [ api ] );

	const run = async ( request, message ) => {
		setBusy( true );
		setError( null );
		try {
			const next = await request();
			setData( next );
			if ( message ) {
				clearTimeout( timer.current );
				setToast( { message, tone: 'success', id: Date.now() } );
				timer.current = setTimeout( () => setToast( null ), 4000 );
			}
			return next;
		} catch ( e ) {
			setError( e.message );
			return null;
		} finally {
			setBusy( false );
		}
	};

	const select = ( id ) => {
		setPersonId( id );
		setError( null );
		setNewEmail( '' );
		setFilters( EMPTY_FILTERS );
	};

	const create = async ( e ) => {
		e.preventDefault();
		const next = await run( () => api.desk.addPerson( draft ) );
		if ( next ) {
			setDraft( { pseudo: '', email: '' } );
			select( next.saved );
		}
	};

	const wrap = ( children ) => (
		<ThemeVars.Provider value={ themeVars }>
			<div className="rt-scope rt-app rt-desk" style={ themeVars }>
				{ children }
				<Toast toast={ toast } />
			</div>
		</ThemeVars.Provider>
	);

	if ( loadError ) {
		return wrap( <p className="rt-empty">{ loadError }</p> );
	}
	if ( ! data ) {
		return wrap( <p className="rt-empty">Chargement…</p> );
	}

	const { event, games, people, catalog } = data;
	const days = event.days;
	const person = people.find( ( p ) => p.id === personId );
	const errorLine = error && (
		<p className="rt-error" role="alert">
			{ error }
		</p>
	);

	if ( ! person ) {
		const found = people.filter( ( p ) => ! q || norm( p.pseudo ).includes( norm( q ) ) );
		return wrap(
			<>
				<Hero event={ event } />
				<section className="rt-section">
					<h2 className="rt-h2">⚡ Inscription Rapide</h2>
					<form className="rt-desk__form" onSubmit={ create }>
						<label className="rt-field">
							<span>Pseudo</span>
							<input
								type="text"
								required
								minLength={ 2 }
								maxLength={ 40 }
								autoComplete="off"
								value={ draft.pseudo }
								onChange={ ( e ) => setDraft( { ...draft, pseudo: e.target.value } ) }
							/>
						</label>
						<label className="rt-field">
							<span>Mail (facultatif)</span>
							<input
								type="email"
								maxLength={ 190 }
								autoComplete="off"
								value={ draft.email }
								onChange={ ( e ) => setDraft( { ...draft, email: e.target.value } ) }
							/>
						</label>
						<p className="rt-note">
							{ draft.email
								? 'Avec un mail : la personne reçoit un mail pour accéder à son espace et gérer ses tables elle-même.'
								: 'Sans mail : ni confirmation, ni rappel. La personne devra noter ses réservations et passer par l’accueil pour annuler.' }
						</p>
						{ errorLine }
						<button type="submit" className="rt-btn rt-btn--primary" disabled={ busy }>
							{ busy ? 'Un instant…' : 'Créer son espace' }
						</button>
					</form>
				</section>

				<section className="rt-section">
					<h2 className="rt-h2">Personne déjà inscrite</h2>
					<input
						type="search"
						className="rt-search rt-desk__search"
						placeholder="Chercher un pseudo…"
						aria-label="Chercher un pseudo"
						value={ q }
						onChange={ ( e ) => setQ( e.target.value ) }
					/>
					<div className="rt-chips">
						{ found.slice( 0, 60 ).map( ( p ) => (
							<button type="button" key={ p.id } className="rt-chip" onClick={ () => select( p.id ) }>
								{ ! p.has_email && '⚡ ' }
								{ p.pseudo }
							</button>
						) ) }
					</div>
					{ found.length === 0 && <p className="rt-empty">Personne ne correspond.</p> }
					{ found.length > 60 && <p className="rt-muted rt-small">Précise la recherche pour voir les autres.</p> }
				</section>
			</>
		);
	}

	const booked = games.filter( ( g ) => person.bookings.includes( g.id ) );
	const open = games.filter( ( g ) => ! g.ended && ! person.bookings.includes( g.id ) );
	const shown = applyFilters( open, filters, days );
	const byDay = days
		.map( ( d ) => ( { date: d.date, games: shown.filter( ( g ) => eventDayOf( g.starts_at, days ) === d.date ) } ) )
		.filter( ( d ) => d.games.length );

	return wrap(
		<>
			<Hero event={ event } />
			<div className="rt-welcome">
				<p>
					{ ! person.has_email && '⚡ ' }
					<strong>{ person.pseudo }</strong>
				</p>
				<button type="button" className="rt-btn rt-btn--primary" onClick={ () => select( null ) }>
					Terminé, personne suivante
				</button>
			</div>

			{ person.has_email ? (
				<p className="rt-banner">
					À dire à { person.pseudo } : iel reçoit ses confirmations par mail, et peut réserver ou modifier ses tables
					directement depuis son téléphone avec ce mail.
				</p>
			) : (
				<>
					<p className="rt-banner rt-banner--warn">
						⚡ Pas de mail : { person.pseudo } doit noter ses réservations (aucun récapitulatif ne lui sera envoyé).
						Pour annuler, il faudra repasser à l’accueil.
					</p>
					<form
						className="rt-desk__inline"
						onSubmit={ async ( e ) => {
							e.preventDefault();
							if ( await run( () => api.desk.setEmail( person.id, newEmail ), 'Mail ajouté : un lien vers son espace est parti.' ) ) {
								setNewEmail( '' );
							}
						} }
					>
						<label className="rt-field">
							<span>Finalement un mail ?</span>
							<input type="email" required maxLength={ 190 } autoComplete="off" value={ newEmail } onChange={ ( e ) => setNewEmail( e.target.value ) } />
						</label>
						<button type="submit" className="rt-btn" disabled={ busy }>
							Ajouter ce mail
						</button>
					</form>
				</>
			) }

			{ errorLine }

			<section className="rt-section">
				<h2 className="rt-h2">Ses tables</h2>
				{ booked.length === 0 && <p className="rt-empty">Aucune inscription pour l’instant.</p> }
				{ booked.map( ( g ) => (
					<Row key={ g.id } game={ g } days={ days }>
						<button type="button" className="rt-btn rt-btn--ghost" disabled={ busy } onClick={ () => setCancel( g ) }>
							Annuler
						</button>
					</Row>
				) ) }
			</section>

			<section className="rt-section">
				<h2 className="rt-h2">Inscrire à une table</h2>
				<p className="rt-muted rt-small">Ici, tu peux prendre les places gardées pour le jour J, dans la limite du maximum de la table.</p>
				<Filters filters={ filters } onChange={ setFilters } games={ open } days={ days } catalog={ catalog } shown={ shown.length } />
				{ shown.length === 0 && <p className="rt-empty">Aucune table ne correspond.</p> }
				{ byDay.map( ( d ) => (
					<div key={ d.date } className="rt-day">
						{ days.length > 1 && <h3 className="rt-day__title">{ dayLong( d.date ) }</h3> }
						{ d.games.map( ( g ) => (
							<Row key={ g.id } game={ g } days={ days }>
								<button
									type="button"
									className="rt-btn rt-btn--primary"
									disabled={ busy || g.booked >= g.players_max }
									onClick={ () => run( () => api.desk.book( g.id, person.id ), `${ person.pseudo } est inscrit·e à « ${ g.title } ».` ) }
								>
									{ g.booked >= g.players_max ? 'Complète' : 'Inscrire' }
								</button>
							</Row>
						) ) }
					</div>
				) ) }
			</section>

			{ error && <div className="rt-desk__error">{ errorLine }</div> }

			{ cancel && (
				<Confirm
					title="Annuler cette inscription ?"
					message={ `Retirer ${ person.pseudo } de « ${ cancel.title } » ?` }
					confirmLabel="Oui, annuler"
					busy={ busy }
					onCancel={ () => setCancel( null ) }
					onConfirm={ async () => {
						await run( () => api.desk.unbook( cancel.id, person.id ), 'Inscription annulée.' );
						setCancel( null );
					} }
				/>
			) }
		</>
	);
}
