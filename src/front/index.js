import { createRoot } from '@wordpress/element';
import '@fontsource/roboto/latin-400.css';
import '@fontsource/roboto/latin-500.css';
import '@fontsource/roboto/latin-700.css';
import App from './App';
import './front.scss';

document.querySelectorAll( '.rt-root[data-event]' ).forEach( ( el ) => {
	createRoot( el ).render(
		<App
			slug={ el.dataset.event }
			themeVars={ {
				'--rt-primary': el.style.getPropertyValue( '--rt-primary' ),
				'--rt-secondary': el.style.getPropertyValue( '--rt-secondary' ),
			} }
		/>
	);
} );
