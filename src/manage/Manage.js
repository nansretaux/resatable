import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { Confirm, Modal, ThemeVars, Toast } from '../front/ui';
import { createManageApi } from './api';
import Occupancy from './Occupancy';
import Tables from './Tables';
import People from './People';
import Person from './Person';
import GameEditor from './GameEditor';

const TABS = [
	{ id: 'occupancy', label: 'Occupation' },
	{ id: 'games', label: 'Tables' },
	{ id: 'people', label: 'Joueureuses & MJs' },
];

const ACTOR_KEY = 'resatable:gestion:prenom';
const readActor = () => {
	try {
		return window.localStorage.getItem( ACTOR_KEY ) || '';
	} catch {
		return '';
	}
};

/** Prénom demandé une fois par appareil : le journal dit qui a fait quoi. */
function ActorForm( { initial, onSave, onClose } ) {
	const [ name, setName ] = useState( initial );
	return (
		<Modal title="Qui es-tu ?" onClose={ onClose } className="rt-modal--small">
			<form
				onSubmit={ ( e ) => {
					e.preventDefault();
					onSave( name.trim() );
				} }
			>
				<p className="rt-muted">Ton prénom apparaîtra dans le journal, à côté de ce que tu fais.</p>
				<label className="rt-field">
					<span>Prénom</span>
					<input type="text" required maxLength={ 40 } autoComplete="given-name" value={ name } onChange={ ( e ) => setName( e.target.value ) } />
				</label>
				<button type="submit" className="rt-btn rt-btn--primary rt-btn--block" disabled={ ! name.trim() }>
					C’est parti !
				</button>
			</form>
		</Modal>
	);
}

/** Ajout d'une personne : mail facultatif (⚡ sans mail). */
function NewPerson( { onCreate, onClose, busy, error } ) {
	const [ draft, setDraft ] = useState( { pseudo: '', email: '', is_gm: false } );
	return (
		<Modal title="⚡ Inscrire quelqu’un" onClose={ onClose } className="rt-modal--small">
			<form
				onSubmit={ ( e ) => {
					e.preventDefault();
					onCreate( draft );
				} }
			>
				<label className="rt-field">
					<span>Pseudo</span>
					<input type="text" required minLength={ 2 } maxLength={ 40 } autoComplete="off" value={ draft.pseudo } onChange={ ( e ) => setDraft( { ...draft, pseudo: e.target.value } ) } />
				</label>
				<label className="rt-field">
					<span>Mail (facultatif)</span>
					<input type="email" maxLength={ 190 } autoComplete="off" value={ draft.email } onChange={ ( e ) => setDraft( { ...draft, email: e.target.value } ) } />
				</label>
				<label className="rt-check-line">
					<input type="checkbox" checked={ draft.is_gm } onChange={ ( e ) => setDraft( { ...draft, is_gm: e.target.checked } ) } /> 📖 Cette personne est MJ
				</label>
				<p className="rt-note">
					{ draft.email
						? 'Avec un mail : la personne reçoit un mail pour accéder à son espace et gérer ses tables elle-même.'
						: 'Sans mail : ni confirmation, ni rappel. La personne devra noter ses réservations et passer par l’accueil pour annuler.' }
				</p>
				{ error && (
					<p className="rt-error" role="alert">
						{ error }
					</p>
				) }
				<button type="submit" className="rt-btn rt-btn--primary rt-btn--block" disabled={ busy }>
					{ busy ? 'Un instant…' : 'Créer son espace' }
				</button>
			</form>
		</Modal>
	);
}

export default function Manage( { slug, token, themeVars } ) {
	const [ actor, setActor ] = useState( readActor );
	const [ askActor, setAskActor ] = useState( ! actor );
	const actorRef = useRef( actor );
	actorRef.current = actor;
	const api = useMemo( () => createManageApi( slug, token, () => actorRef.current ), [ slug, token ] );

	const [ data, setData ] = useState( null );
	const [ loadError, setLoadError ] = useState( null );
	const [ tab, setTab ] = useState( 'occupancy' );
	const [ personId, setPersonId ] = useState( null );
	const [ editor, setEditor ] = useState( null ); // { gameId } ou { initial }
	const [ adding, setAdding ] = useState( false );
	const [ confirm, setConfirm ] = useState( null ); // { title, message, label, action, done }
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ toast, setToast ] = useState( null );
	const timer = useRef();

	const notify = useCallback( ( message, tone = 'success' ) => {
		clearTimeout( timer.current );
		setToast( { message, tone, id: Date.now() } );
		timer.current = setTimeout( () => setToast( null ), 4000 );
	}, [] );

	useEffect( () => {
		api.load()
			.then( setData )
			.catch( ( e ) => setLoadError( e.message ) );
	}, [ api ] );

	// Plusieurs orgas à la fois : on rafraîchit en revenant sur la page et chaque minute.
	useEffect( () => {
		const refresh = () => {
			if ( ! document.hidden ) {
				api.load()
					.then( setData )
					.catch( () => {} );
			}
		};
		const every = setInterval( refresh, 60000 );
		document.addEventListener( 'visibilitychange', refresh );
		return () => {
			clearInterval( every );
			document.removeEventListener( 'visibilitychange', refresh );
		};
	}, [ api ] );

	/** Exécute une action ; en cas d'erreur, la renvoie à la popup ouverte ou l'affiche en bas. */
	const run = async ( request, message ) => {
		setBusy( true );
		setError( null );
		try {
			const next = await request();
			setData( next );
			if ( message ) {
				notify( message );
			}
			return next;
		} catch ( e ) {
			setError( e.message );
			notify( e.message, 'error' );
			return null;
		} finally {
			setBusy( false );
		}
	};

	const ask = ( options ) => setConfirm( options );

	const wrap = ( children ) => (
		<ThemeVars.Provider value={ themeVars }>
			<div className="rt-scope rt-app rt-manage" style={ themeVars }>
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

	const person = data.people.find( ( p ) => p.id === personId );
	const openPerson = ( id ) => {
		setPersonId( id );
		setError( null );
	};
	const cancelGame = ( game, done ) =>
		ask( {
			title: 'Annuler cette table ?',
			message:
				`« ${ game.title } » (MJ ${ game.gm.pseudo }) sera annulée.` +
				( game.booked ? ` ${ game.booked } personne${ game.booked > 1 ? 's inscrites seront prévenues' : ' inscrite sera prévenue' }.` : '' ),
			label: 'Oui, annuler la table',
			action: () => run( () => api.cancelGame( game.id ), `« ${ game.title } » est annulée.` ),
			done,
		} );

	return wrap(
		<>
			{ data.event.status === 'draft' && <p className="rt-banner rt-banner--warn">⚠️ L’événement est en brouillon. La création de tables et les inscriptions sont désactivées.</p> }
			<header className="rt-manage__head">
				<h1 className="rt-h1">Gestion des réservations</h1>
				<div className="rt-manage__actions">
					{ person ? (
						<button type="button" className="rt-btn rt-btn--primary" onClick={ () => openPerson( null ) }>
							Terminé
						</button>
					) : (
						<button type="button" className="rt-btn rt-btn--secondary" onClick={ () => setAdding( true ) }>
							⚡ Inscrire quelqu’un
						</button>
					) }
				</div>
			</header>

			{ person ? (
				<Person
					key={ person.id }
					data={ data }
					person={ person }
					api={ api }
					run={ run }
					ask={ ask }
					busy={ busy }
					notify={ notify }
					onEdit={ ( g ) => setEditor( { gameId: g.id } ) }
					onCreate={ () => setEditor( { initial: { gmId: person.id } } ) }
				/>
			) : (
				<>
					<nav className="rt-tabs" aria-label="Sections">
						{ TABS.map( ( t ) => (
							<button type="button" key={ t.id } className={ `rt-chip${ tab === t.id ? ' is-on' : '' }` } aria-pressed={ tab === t.id } onClick={ () => setTab( t.id ) }>
								{ t.label }
							</button>
						) ) }
					</nav>
					{ tab === 'occupancy' && (
						<Occupancy data={ data } onEdit={ ( g ) => setEditor( { gameId: g.id } ) } onCreateAt={ ( initial ) => setEditor( { initial } ) } />
					) }
					{ tab === 'games' && <Tables data={ data } notify={ notify } onEdit={ ( g ) => setEditor( { gameId: g.id } ) } onCancel={ cancelGame } /> }
					{ tab === 'people' && (
						<People data={ data } api={ api } run={ run } ask={ ask } busy={ busy } onOpen={ openPerson } onEditGame={ ( g ) => setEditor( { gameId: g.id } ) } />
					) }
				</>
			) }

			<footer className="rt-footer">
				{ actor && `Connecté·e en tant que ${ actor } · ` }
				<button type="button" className="rt-link" onClick={ () => setAskActor( true ) }>
					{ actor ? 'Changer' : 'Indiquer mon prénom' }
				</button>
			</footer>

			{ editor && (
				<GameEditor
					key={ editor.gameId || 'new' }
					data={ data }
					game={ editor.gameId ? data.games.find( ( g ) => g.id === editor.gameId ) : null }
					initial={ editor.initial || null }
					api={ api }
					run={ run }
					ask={ ask }
					busy={ busy }
					error={ error }
					onCancelGame={ ( g ) => cancelGame( g, () => setEditor( null ) ) }
					onClose={ () => {
						setEditor( null );
						setError( null );
					} }
				/>
			) }

			{ adding && (
				<NewPerson
					busy={ busy }
					error={ error }
					onClose={ () => {
						setAdding( false );
						setError( null );
					} }
					onCreate={ async ( draft ) => {
						const next = await run( () => api.addPerson( draft ) );
						if ( next ) {
							setAdding( false );
							openPerson( next.saved );
						}
					} }
				/>
			) }

			{ confirm && (
				<Confirm
					title={ confirm.title }
					message={ confirm.message }
					confirmLabel={ confirm.label }
					cancelLabel="Non, revenir"
					busy={ busy }
					onCancel={ () => setConfirm( null ) }
					onConfirm={ async () => {
						const ok = await confirm.action();
						setConfirm( null );
						if ( ok ) {
							confirm.done?.();
						}
					} }
				/>
			) }

			{ askActor && (
				<ActorForm
					initial={ actor }
					onClose={ () => setAskActor( false ) }
					onSave={ ( name ) => {
						setActor( name );
						setAskActor( false );
						try {
							window.localStorage.setItem( ACTOR_KEY, name );
						} catch {
							// Stockage bloqué : le prénom sera redemandé à la prochaine visite.
						}
					} }
				/>
			) }
		</>
	);
}
