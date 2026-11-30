import { useEffect, useState } from '@wordpress/element';
import { Button, Notice, Spinner, TabPanel } from '@wordpress/components';
import { createPage, errorMessages, getBoard, regenerateToken } from '../api';
import EventEditor from '../EventEditor';
import LinksPanel from '../LinksPanel';
import Occupancy from './Occupancy';
import GameModal from './GameModal';
import { GamesList, LogList, PeopleList } from './Lists';

const TABS = [
	{ name: 'occupancy', title: 'Occupation' },
	{ name: 'games', title: 'Tables' },
	{ name: 'gms', title: 'MJ' },
	{ name: 'players', title: 'Joueureuses' },
	{ name: 'links', title: 'Liens & Shortcodes' },
	{ name: 'log', title: 'Journal' },
	{ name: 'settings', title: 'Réglages' },
];

/**
 * Page d'un événement : tableau de bord des orgas (occupation, tables, personnes) + réglages.
 */
export default function EventPage( { id, onBack } ) {
	const [ board, setBoard ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ modal, setModal ] = useState( null ); // { game } ou { initial }
	const [ notice, setNotice ] = useState( null );
	const [ acting, setActing ] = useState( false );

	const load = () =>
		getBoard( id )
			.then( setBoard )
			.catch( ( e ) => setError( errorMessages( e ).join( ' ' ) ) );

	useEffect( () => {
		load();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ id ] );

	const initialTab = new URLSearchParams( window.location.search ).get( 'tab' ) || 'occupancy';
	const rememberTab = ( tab ) => {
		const url = new URL( window.location.href );
		url.searchParams.set( 'tab', tab );
		window.history.replaceState( null, '', url );
	};

	if ( ! board ) {
		return (
			<div className="rt-admin">
				<Button variant="link" onClick={ onBack }>
					← Tous les événements
				</Button>
				{ error ? <Notice status="error" isDismissible={ false }>{ error }</Notice> : <Spinner /> }
			</div>
		);
	}

	// Actions de l'onglet « Liens & Shortcodes » : elles renvoient l'événement, on recharge le tableau de bord.
	const linkAction = async ( action, message ) => {
		setActing( true );
		setNotice( null );
		try {
			await action();
			await load();
			setNotice( { status: 'success', text: message } );
		} catch ( e ) {
			setNotice( { status: 'error', text: errorMessages( e ).join( ' ' ) } );
		} finally {
			setActing( false );
		}
	};

	const openGame = ( game ) => setModal( { game } );
	const createAt = ( initial ) => setModal( { initial } );

	return (
		<div className="rt-admin rt-admin--wide">
			<div className="rt-header">
				<div>
					<Button variant="link" onClick={ onBack }>
						← Tous les événements
					</Button>
					<h1>{ board.event.name }</h1>
				</div>
				<div className="rt-header__stats">
					<span>
						<strong>{ board.games.length }</strong> tables
					</span>
					<span>
						<strong>{ board.people.filter( ( p ) => p.is_gm ).length }</strong> MJ
					</span>
					<span>
						<strong>{ board.games.reduce( ( n, g ) => n + g.booked, 0 ) }</strong> inscriptions
					</span>
				</div>
			</div>

			<TabPanel className="rt-tabs" tabs={ TABS } initialTabName={ initialTab } onSelect={ rememberTab }>
				{ ( tab ) => (
					<div className="rt-tab">
						{ tab.name === 'occupancy' && <Occupancy board={ board } onEdit={ openGame } onCreateAt={ createAt } /> }
						{ tab.name === 'games' && <GamesList board={ board } onEdit={ openGame } onCreate={ () => createAt( null ) } /> }
						{ tab.name === 'gms' && <PeopleList board={ board } mode="gm" onBoard={ setBoard } onEdit={ openGame } /> }
						{ tab.name === 'players' && <PeopleList board={ board } mode="players" onBoard={ setBoard } onEdit={ openGame } /> }
						{ tab.name === 'links' && (
							<>
								{ notice && (
									<Notice status={ notice.status } onRemove={ () => setNotice( null ) }>
										{ notice.text }
									</Notice>
								) }
								<LinksPanel
									event={ board.event }
									busy={ acting }
									onRegenerate={ ( which ) =>
										linkAction( () => regenerateToken( id, which ), which === 'desk' ? 'Nouveau lien Inscription Rapide généré.' : 'Nouveau lien MJ généré.' )
									}
									onCreatePage={ () =>
										linkAction( () => createPage( id ), 'Page créée en brouillon : publie-la depuis « Pages » quand tu es prêt·e.' )
									}
								/>
							</>
						) }
						{ tab.name === 'log' && <LogList board={ board } /> }
						{ tab.name === 'settings' && <EventEditor id={ id } embedded onBack={ onBack } onCreated={ () => {} } onSaved={ load } /> }
					</div>
				) }
			</TabPanel>

			{ modal && (
				<GameModal
					board={ board }
					game={ modal.game || null }
					initial={ modal.initial || null }
					onBoard={ setBoard }
					onClose={ () => setModal( null ) }
				/>
			) }
		</div>
	);
}
