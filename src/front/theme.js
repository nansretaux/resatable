import { textOn } from './colors';

// Couleurs choisies par les orgas : posées par le shortcode sur .rt-root, reprises sur la page et les popups.
const VARS = [ '--rt-primary', '--rt-secondary', '--rt-bg', '--rt-text' ];

export function readTheme( el ) {
	const vars = {};
	VARS.forEach( ( name ) => {
		const value = el.style.getPropertyValue( name ).trim();
		if ( value ) {
			vars[ name ] = value;
		}
	} );
	// Texte posé sur les couleurs choisies : clair ou foncé, pour rester lisible.
	vars[ '--rt-on-primary' ] = textOn( vars[ '--rt-primary' ] );
	vars[ '--rt-on-secondary' ] = textOn( vars[ '--rt-secondary' ] );
	return vars;
}
