import { createRoot, useState } from '@wordpress/element';
import EventList from './EventList';
import EventEditor from './EventEditor';
import EventPage from './board/EventPage';
import HelpEditor from './HelpEditor';
import PrivacyEditor from './PrivacyEditor';
import './admin.scss';

// L'événement ouvert est gardé dans l'URL (&event=12 ou &event=new) pour survivre à un rechargement.
function readUrl() {
	const value = new URLSearchParams( window.location.search ).get( 'event' );
	if ( value === 'new' ) {
		return 'new';
	}
	return value && /^\d+$/.test( value ) ? Number( value ) : null;
}

function writeUrl( editing ) {
	const url = new URL( window.location.href );
	if ( editing === null ) {
		url.searchParams.delete( 'event' );
		url.searchParams.delete( 'tab' );
	} else {
		url.searchParams.set( 'event', String( editing ) );
	}
	window.history.replaceState( null, '', url );
}

function App() {
	const [ editing, setEditingState ] = useState( readUrl );
	const setEditing = ( value ) => {
		writeUrl( value );
		setEditingState( value );
	};

	if ( editing === null ) {
		return <EventList onEdit={ setEditing } />;
	}
	if ( editing === 'new' ) {
		return <EventEditor id={ null } onBack={ () => setEditing( null ) } onCreated={ ( id ) => setEditing( id ) } />;
	}
	return <EventPage key={ editing } id={ editing } onBack={ () => setEditing( null ) } />;
}

const root = document.getElementById( 'resatable-admin' );
if ( root ) {
	const views = { help: HelpEditor, privacy: PrivacyEditor };
	const View = views[ root.dataset.view ] || App;
	createRoot( root ).render( <View /> );
}
