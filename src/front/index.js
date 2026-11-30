import { createRoot } from '@wordpress/element';
import '@fontsource/roboto/latin-400.css';
import '@fontsource/roboto/latin-500.css';
import '@fontsource/roboto/latin-700.css';
import App from './App';
import Desk from './Desk';
import './front.scss';

// Couleurs choisies par les orgas : posées par le shortcode sur .rt-root, reprises sur la page et les popups.
const VARS = [ '--rt-primary', '--rt-secondary', '--rt-bg', '--rt-text' ];

document.querySelectorAll( '.rt-root[data-event]' ).forEach( ( el ) => {
	const themeVars = {};
	VARS.forEach( ( name ) => {
		const value = el.style.getPropertyValue( name ).trim();
		if ( value ) {
			themeVars[ name ] = value;
		}
	} );
	const mode = el.dataset.mode === 'list' ? 'list' : 'full';
	const desk = mode === 'full' ? new URLSearchParams( window.location.search ).get( 'inscription-rapide' ) : '';
	createRoot( el ).render(
		desk ? (
			<Desk slug={ el.dataset.event } token={ desk } themeVars={ themeVars } />
		) : (
			<App slug={ el.dataset.event } mode={ mode } themeVars={ themeVars } />
		)
	);
} );
