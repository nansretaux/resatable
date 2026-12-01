import { createRoot } from '@wordpress/element';
import '@fontsource/roboto/latin-400.css';
import '@fontsource/roboto/latin-500.css';
import '@fontsource/roboto/latin-700.css';
import '@fontsource/roboto/latin-900.css';
import { readTheme } from '../front/theme';
import '../front/front.scss';
import './manage.scss';
import Manage from './Manage';

// Page « Gestion des réservations » : séparée de la page des joueureuses, qui n'a pas à charger ce code.
document.querySelectorAll( '.rt-root[data-mode="manage"]' ).forEach( ( el ) => {
	const token = new URLSearchParams( window.location.search ).get( 'gestion' ) || '';
	createRoot( el ).render( <Manage slug={ el.dataset.event } token={ token } themeVars={ readTheme( el ) } /> );
} );
