import { createRoot } from '@wordpress/element';
import '@fontsource/roboto/latin-400.css';
import '@fontsource/roboto/latin-500.css';
import '@fontsource/roboto/latin-700.css';
import '@fontsource/roboto/latin-900.css';
import App from './App';
import { readTheme } from './theme';
import './front.scss';

document.querySelectorAll( '.rt-root[data-event]:not([data-mode="manage"])' ).forEach( ( el ) => {
	createRoot( el ).render(
		<App slug={ el.dataset.event } mode={ el.dataset.mode === 'list' ? 'list' : 'full' } themeVars={ readTheme( el ) } />
	);
} );
