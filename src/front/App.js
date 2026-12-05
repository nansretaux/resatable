import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { createApi, tokenStore } from './api';
import { Confirm, Modal, ThemeVars, Toast } from './ui';
import GameForm from './GameForm';
import Help from './Help';
import Privacy from './Privacy';
import Hero from './Hero';
import Identify from './Identify';
import Planning from './Planning';
import { GameCard, GameDetail } from './Games';
import { EMPTY_FILTERS, Filters, applyFilters } from './Filters';
import { STATUS_LABELS, dayLong, dayShort, eventDayOf, hour } from './format';

function Section( { title, id, action, children } ) {
	return (
		<section className="rt-section" id={ id }>
			<div className="rt-section__head">
				<h2 className="rt-h2">{ title }</h2>
				{ action }
			</div>
			{ children }
		</section>
	);
}

/** Lien d'un mail de connexion : #connexion=jeton (après le #, il n'apparaît dans aucun journal de serveur). */
const readLoginLink = () => window.location.hash.match( /^#connexion=([A-Za-z0-9]+)$/ )?.[ 1 ] || '';

const readHashId = () => {
	const m = window.location.hash.match( /^#table-(\d+)$/ );
	return m ? Number( m[ 1 ] ) : null;
};

/**
 * Page publique. En mode « list » (shortcode affichage="liste"), seulement les tables et les filtres :
 * pas d'identification, pas d'inscription, cartes non cliquables.
 */
export default function App( { slug, mode = 'full', themeVars } ) {
	const listOnly = mode === 'list';
	const mj = useMemo( () => ( listOnly ? '' : new URLSearchParams( window.location.search ).get( 'mj' ) || '' ), [ listOnly ] );
	const tokenRef = useRef( listOnly ? null : tokenStore.get( slug ) );
	const api = useMemo( () => createApi( slug, () => tokenRef.current ), [ slug ] );

	const [ state, setState ] = useState( null );
	const [ loadError, setLoadError ] = useState( null );
	const [ identifying, setIdentifying ] = useState( false ); // false | true | jeton de lien (pseudo à rechoisir)
	const [ detailId, setDetailId ] = useState( readHashId );
	const [ filters, setFilters ] = useState( EMPTY_FILTERS );
	const [ busy, setBusy ] = useState( false );
	const [ toast, setToast ] = useState( null );
	const [ form, setForm ] = useState( null ); // { game } : null pour une création
	const [ cancelTarget, setCancelTarget ] = useState( null );
	const [ dismissed, setDismissed ] = useState( () => {
		try {
			return JSON.parse( window.localStorage.getItem( `resatable:${ slug }:dismissed` ) || '[]' );
		} catch {
			return [];
		}
	} );
	const [ help, setHelp ] = useState( () => ( window.location.hash === '#aide' ? { section: null } : null ) );
	const [ privacy, setPrivacy ] = useState( false );
	const [ linkError, setLinkError ] = useState( null );
	const [ validated, setValidated ] = useState( false );
	const pending = useRef( null );
	const toastTimer = useRef();

	const notify = useCallback( ( message, tone = 'info' ) => {
		clearTimeout( toastTimer.current );
		setToast( { message, tone, id: Date.now() } );
		toastTimer.current = setTimeout( () => setToast( null ), 4000 );
	}, [] );

	const forgetIdentity = () => {
		tokenRef.current = null;
		tokenStore.set( slug, null );
	};

	const apply = useCallback( ( data ) => {
		if ( ! data.me && tokenRef.current ) {
			forgetIdentity(); // Jeton périmé.
		}
		setState( data );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	useEffect( () => {
		( async () => {
			try {
				const link = listOnly ? '' : readLoginLink();
				let data = null;
				if ( link ) {
					window.history.replaceState( null, '', window.location.pathname + window.location.search );
					try {
						data = await api.verify( { token: link } );
						tokenRef.current = data.token;
						tokenStore.set( slug, data.token );
						notify( `Bienvenue ${ data.me.pseudo } !`, 'success' );
						setValidated( true );
						data = mj ? await api.load( mj ) : data;
					} catch ( e ) {
						data = null;
						if ( e.code === 'pseudo_taken' ) {
							setIdentifying( link );
						} else if ( ! tokenRef.current ) {
							// Déjà connecté·e (lien cliqué deux fois) : pas la peine d'inquiéter.
							setLinkError( e.message );
						}
					}
				}
				data = data || ( await api.load( mj ) );
				// Une personne déjà identifiée qui arrive par le lien MJ devient MJ.
				if ( data.gm_link === 'valid' && data.me && ! data.me.is_gm ) {
					data = await api.becomeGm( mj );
				}
				apply( data );
			} catch ( e ) {
				setLoadError( e.message );
			}
		} )();
	}, [ api, mj, apply, listOnly, slug, notify ] );

	// Lien du mail collé dans un onglet déjà ouvert sur la page : seul le « # » change, on recharge.
	useEffect( () => {
		const onHash = () => {
			if ( readLoginLink() ) {
				window.location.reload();
			} else if ( readHashId() ) {
				setDetailId( readHashId() ); // Lien de table partagé, collé dans un onglet déjà ouvert.
			}
		};
		window.addEventListener( 'hashchange', onHash );
		return () => window.removeEventListener( 'hashchange', onHash );
	}, [] );

	// Lien du mail ouvert dans un autre onglet : celui-ci se connecte aussi.
	const identifiedRef = useRef( null );
	useEffect( () => {
		if ( listOnly ) {
			return undefined;
		}
		const onStorage = async ( e ) => {
			if ( e.key !== `resatable:${ slug }` || ! e.newValue || tokenRef.current === e.newValue ) {
				return;
			}
			tokenRef.current = e.newValue;
			try {
				const data = await api.load( mj );
				if ( data.me ) {
					identifiedRef.current?.( { ...data, token: e.newValue } );
				}
			} catch {
				// La page se mettra à jour à la prochaine action.
			}
		};
		window.addEventListener( 'storage', onStorage );
		return () => window.removeEventListener( 'storage', onStorage );
	}, [ api, mj, slug, listOnly ] );

	const openDetail = ( id ) => {
		setDetailId( id );
		window.history.replaceState( null, '', id ? `#table-${ id }` : window.location.pathname + window.location.search );
	};

	if ( loadError ) {
		return (
			<ThemeVars.Provider value={ themeVars }>
				<div className="rt-scope rt-app" style={ themeVars }>
					<p className="rt-empty">{ loadError }</p>
				</div>
			</ThemeVars.Provider>
		);
	}
	if ( ! state ) {
		return (
			<div className="rt-scope rt-app" style={ themeVars } aria-busy="true">
				<p className="rt-empty">Chargement des tables…</p>
			</div>
		);
	}

	const { event, games, me, catalog } = state;
	const days = event.days;
	const gmLinkValid = state.gm_link === 'valid';
	const gmContext = !! me?.is_gm || gmLinkValid;
	const eventOpen = event.status === 'open';

	const isBooked = ( id ) => !! me?.bookings.includes( id );
	const isFavorite = ( id ) => !! me?.favorites.includes( id );

	const myGmGames = me ? games.filter( ( g ) => g.gm.id === me.id ) : [];
	const myBookings = me ? games.filter( ( g ) => isBooked( g.id ) ) : [];

	// Le filtre « Favoris » ne vaut que pour une personne identifiée.
	const activeFilters = me ? filters : { ...filters, favOnly: false };
	const shown = applyFilters( games, activeFilters, days, me?.favorites );
	const byDay = days
		.map( ( d ) => ( { date: d.date, games: shown.filter( ( g ) => eventDayOf( g.starts_at, days ) === d.date ) } ) )
		.filter( ( d ) => d.games.length );

	const detail = detailId ? games.find( ( g ) => g.id === detailId ) : null;

	const allTables = ( mode ) => {
		const interactive = mode === 'full';
		return (
		<Section title={ `Toutes les tables (${ games.length })` } id={ `rt-all-${ slug }` }>
			<Filters
				filters={ activeFilters }
				withFavorites={ interactive && !! me }
				onChange={ setFilters }
				games={ games }
				days={ days }
				catalog={ catalog }
				shown={ shown.length }
			/>
			{ ! games.length && <p className="rt-empty">Aucune table proposée pour l’instant. Reviens bientôt !</p> }
			{ games.length > 0 && ! shown.length && (
				<p className="rt-empty">
					Aucune table ne correspond à tes filtres.{ ' ' }
					<button type="button" className="rt-link" onClick={ () => setFilters( EMPTY_FILTERS ) }>
						Tout effacer
					</button>
				</p>
			) }
			{ byDay.map( ( d ) => (
				<div key={ d.date } className="rt-day">
					{ days.length > 1 && <h3 className="rt-day__title">{ dayLong( d.date ) }</h3> }
					<div className="rt-cards">
						{ d.games.map( ( g ) => (
							<GameCard
								key={ g.id }
								game={ g }
								catalog={ catalog }
								favorite={ interactive && isFavorite( g.id ) }
								booked={ interactive && isBooked( g.id ) }
								onOpen={ mode === 'list' ? undefined : openDetail }
								onFavorite={ interactive ? toggleFavorite : undefined }
								share={ mode !== 'browse' }
								pageUrl={ event.page_url }
								onNotify={ notify }
								booking={
									interactive
										? { me, eventOpen, busy, onBook: book, onUnbook: unbook, onEdit: openEdit, onCancel: askCancel }
										: undefined
								}
							/>
						) ) }
					</div>
				</div>
			) ) }
		</Section>
		);
	};

	if ( listOnly ) {
		return (
			<ThemeVars.Provider value={ themeVars }>
				<div className="rt-scope rt-app rt-app--list" style={ themeVars }>
					<Hero event={ event } />
					{ allTables( 'list' ) }
					<Toast toast={ toast } />
				</div>
			</ThemeVars.Provider>
		);
	}

	// Ouvert aux MJ seulement : le lien joueureuses montre les tables déjà créées, sans aucune action.
	if ( event.status === 'gm_open' && ! gmContext && ! state.preview ) {
		return (
			<ThemeVars.Provider value={ themeVars }>
				<div className="rt-scope rt-app" style={ themeVars }>
					<p className="rt-banner">📖Les MJs préparent leur table. Les inscriptions ne sont pas encore ouvertes. Reviens bientôt !</p>
					<Hero event={ event } />
					{ allTables( 'browse' ) }
					{ detail && <GameDetail game={ detail } days={ days } catalog={ catalog } readOnly onClose={ () => openDetail( null ) } /> }
				</div>
			</ThemeVars.Provider>
		);
	}

	/** Exécute l'action tout de suite si la personne est identifiée, sinon après l'identification. */
	const requireIdentity = ( action ) => {
		if ( me ) {
			action();
			return;
		}
		pending.current = action;
		setIdentifying( true );
	};

	const run = async ( request, success ) => {
		setBusy( true );
		try {
			apply( await request() );
			if ( success ) {
				notify( success, 'success' );
			}
		} catch ( e ) {
			if ( e.status === 401 ) {
				forgetIdentity();
				setState( ( s ) => ( { ...s, me: null } ) );
			}
			notify( e.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	const toggleFavorite = ( game ) =>
		requireIdentity( () => run( () => api.favorite( game.id, ! isFavorite( game.id ) ) ) );
	const book = ( game ) =>
		requireIdentity( () => run( () => api.book( game.id ), `Tu es inscrit·e à « ${ game.title } » !` ) );
	const unbook = ( game ) => run( () => api.unbook( game.id ), 'Ton inscription est annulée.' );

	const openCreate = () => {
		if ( ! event.can_create ) {
			notify( 'La création de tables est fermée pour cet événement.', 'error' );
			return;
		}
		setForm( { game: null } );
	};
	const openEdit = ( game ) => {
		openDetail( null );
		setForm( { game } );
	};
	const askCancel = ( game ) => setCancelTarget( game );
	const confirmCancel = async () => {
		const game = cancelTarget;
		await run( () => api.cancelGame( game.id ), `Ta table « ${ game.title } » est annulée.` );
		setCancelTarget( null );
		if ( detailId === game.id ) {
			openDetail( null );
		}
	};

	const onIdentified = ( data ) => {
		tokenRef.current = data.token;
		tokenStore.set( slug, data.token );
		apply( data );
		setIdentifying( false );
		setLinkError( null );
		notify( `Bienvenue ${ data.me.pseudo } !`, 'success' );
		const action = pending.current;
		pending.current = null;
		if ( action ) {
			// Le favori ou l'inscription demandé·e avant l'identification.
			setTimeout( action, 0 );
		}
	};

	identifiedRef.current = onIdentified;

	const logout = () => {
		forgetIdentity();
		setState( ( s ) => ( { ...s, me: null } ) );
	};

	const scrollToAll = () =>
		document.getElementById( `rt-all-${ slug }` )?.scrollIntoView( { behavior: 'smooth', block: 'start' } );

	const emptyNote = ( text ) => <p className="rt-empty">{ text }</p>;

	return (
		<ThemeVars.Provider value={ themeVars }>
			<div className="rt-scope rt-app" style={ themeVars }>
				{ state.gm_link === 'invalid' && (
					<p className="rt-banner rt-banner--warn">
						Ce lien MJ n’est plus valide. Tu peux t’inscrire comme joueureuse ; pour
						créer une table, demande le nouveau lien aux orgas.
					</p>
				) }

				{ /* « Ouvert aux MJ et aux joueureuses » ne s'affiche que sur la page de gestion. */ }
				{ 'open' !== event.status && (
					<p className={ `rt-banner rt-status rt-status--${ event.status }` }>Statut : { STATUS_LABELS[ event.status ] }</p>
				) }
				<Hero event={ event } />

				<div className="rt-welcome">
					{ me ? (
						<>
							<p>
								Bienvenue <strong>{ me.pseudo }</strong>
								{ me.email && <span className="rt-muted"> ({ me.email })</span> } !
							</p>
							<button type="button" className="rt-link" onClick={ logout }>
								Ce n’est pas moi
							</button>
						</>
					) : (
						<>
							<p>
								Bienvenue ! Avant de { gmContext ? 'créer ou ' : '' }t’inscrire à une table, tu
								dois t’identifier.
							</p>
							<button type="button" className="rt-btn rt-btn--primary" onClick={ () => setIdentifying( true ) }>
								M’identifier
							</button>
						</>
					) }
					{ ( gmContext ? event.ticket_gms : event.ticket_players ) && (
						<p className="rt-welcome__ticket">
							🎟️L’accès aux tables nécessite un billet.
							{ event.ticket_url && (
								<>
									{ ' ' }
									<a className="rt-link" href={ event.ticket_url } target="_blank" rel="noopener noreferrer">
										Voir billetterie.
									</a>
								</>
							) }
						</p>
					) }
				</div>

				{ linkError && ! me && <p className="rt-banner rt-banner--warn">{ linkError }</p> }
				{ validated && (
					<Modal title="✅ Identification validée !" onClose={ () => setValidated( false ) } className="rt-modal--small">
						<p>Tu peux fermer l’onglet précédent.</p>
						<div className="rt-stack">
							<button type="button" className="rt-btn rt-btn--primary rt-btn--block" onClick={ () => setValidated( false ) }>
								Compris
							</button>
						</div>
					</Modal>
				) }

				{ me?.cancelled
					?.filter( ( c ) => ! dismissed.includes( c.id ) )
					.map( ( c ) => (
						<p key={ c.id } className="rt-banner rt-banner--warn rt-banner--row">
							<span>
								La table « { c.title } » ({ dayShort( eventDayOf( c.starts_at, days ) ) }, { hour( c.starts_at ) }) à
								laquelle tu étais inscrit·e a été annulée.
							</span>
							<button
								type="button"
								className="rt-link"
								onClick={ () => {
									const next = [ ...dismissed, c.id ];
									setDismissed( next );
									try {
										window.localStorage.setItem( `resatable:${ slug }:dismissed`, JSON.stringify( next ) );
									} catch {
										// Stockage indisponible : le bandeau reviendra à la prochaine visite.
									}
								} }
							>
								Compris
							</button>
						</p>
					) ) }


				<Section
					title="Mes tables"
					action={
						me &&
						gmContext && (
							<button type="button" className="rt-btn rt-btn--secondary" onClick={ openCreate }>
								Créer une table
							</button>
						)
					}
				>
					{ ! me && emptyNote( gmContext ? 'Identifie-toi pour créer une table ou t’inscrire.' : 'Identifie-toi pour choisir une table.' ) }
					{ me && myBookings.length + myGmGames.length > 0 && (
						<Planning played={ myBookings } led={ myGmGames } days={ days } onOpen={ openDetail } />
					) }
					{ me && myBookings.length + myGmGames.length === 0 && (
						<p className="rt-empty">
							Rien de prévu pour l’instant.{ ' ' }
							<button type="button" className="rt-link" onClick={ scrollToAll }>
								Voir les tables
							</button>
						</p>
					) }
				</Section>

				{ allTables( 'full' ) }

				{ detail && (
					<GameDetail
						game={ detail }
						days={ days }
						catalog={ catalog }
						me={ me }
						eventOpen={ eventOpen }
						favorite={ isFavorite( detail.id ) }
						booked={ isBooked( detail.id ) }
						busy={ busy }
						onClose={ () => openDetail( null ) }
						onFavorite={ toggleFavorite }
						onBook={ book }
						onUnbook={ unbook }
						onEdit={ openEdit }
						onCancel={ askCancel }
						pageUrl={ event.page_url }
						onNotify={ notify }
						onHelp={ ( section ) => setHelp( { section } ) }
					/>
				) }

				{ form && (
					<GameForm
						api={ api }
						event={ event }
						catalog={ catalog }
						game={ form.game }
						booked={ form.game?.booked || 0 }
						onSaved={ apply }
						onClose={ () => setForm( null ) }
					/>
				) }

				{ cancelTarget && (
					<Confirm
						title="Annuler ta table ?"
						message={
							`Es-tu sûr·e de vouloir annuler ta table « ${ cancelTarget.title } » ?` +
							( cancelTarget.booked
								? ` ${ cancelTarget.booked } joueureuse${ cancelTarget.booked > 1 ? 's sont inscrites' : ' est inscrite' } : un message les avertira sur la page.`
								: '' )
						}
						confirmLabel="Oui, annuler ma table"
						busy={ busy }
						onCancel={ () => setCancelTarget( null ) }
						onConfirm={ confirmCancel }
					/>
				) }

				{ identifying && (
					<Identify
						api={ api }
						mj={ gmLinkValid ? mj : '' }
						gmContext={ gmContext }
						retentionDays={ event.retention_days }
						link={ typeof identifying === 'string' ? identifying : '' }
						onDone={ onIdentified }
						onClose={ () => {
							pending.current = null;
							setIdentifying( false );
						} }
					/>
				) }

				<footer className="rt-footer">
					<button type="button" className="rt-link" onClick={ () => setHelp( { section: null } ) }>
						Aide / FAQ
					</button>
					{ state.privacy?.length > 0 && (
						<>
							<span className="rt-footer__sep" aria-hidden="true">
								·
							</span>
							<button type="button" className="rt-link" onClick={ () => setPrivacy( true ) }>
								Politique de confidentialité
							</button>
						</>
					) }
				</footer>

				{ privacy && <Privacy parts={ state.privacy } contactForm={ state.help.contact_enabled } event={ event } onClose={ () => setPrivacy( false ) } /> }

				{ help && (
					<Help
						help={ state.help }
						catalog={ catalog }
						api={ api }
						me={ me }
						section={ help.section }
						onClose={ () => setHelp( null ) }
					/>
				) }

				<Toast toast={ toast } />
			</div>
		</ThemeVars.Provider>
	);
}
