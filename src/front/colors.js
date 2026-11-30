/** Luminance d'une couleur #rrggbb (WCAG). */
function luminance( hex ) {
	const v = [ 1, 3, 5 ]
		.map( ( i ) => parseInt( hex.slice( i, i + 2 ), 16 ) / 255 )
		.map( ( c ) => ( c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 ) ) );
	return 0.2126 * v[ 0 ] + 0.7152 * v[ 1 ] + 0.0722 * v[ 2 ];
}

/** Texte lisible sur une couleur choisie par les orgas : clair ou foncé. */
export function textOn( color ) {
	let hex = ( color || '' ).trim();
	if ( /^#[0-9a-f]{3}$/i.test( hex ) ) {
		hex = `#${ hex[ 1 ] }${ hex[ 1 ] }${ hex[ 2 ] }${ hex[ 2 ] }${ hex[ 3 ] }${ hex[ 3 ] }`;
	}
	return /^#[0-9a-f]{6}$/i.test( hex ) && luminance( hex ) > 0.179 ? '#121214' : '#ffffff';
}
