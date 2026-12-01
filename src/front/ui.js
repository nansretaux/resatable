import {
	createContext,
	createPortal,
	useContext,
	useEffect,
	useRef,
} from '@wordpress/element';

/** Couleurs de l'événement, à reporter sur les popups (rendues hors de la page). */
export const ThemeVars = createContext( {} );

const svg = {
	viewBox: '0 0 24 24',
	fill: 'none',
	stroke: 'currentColor',
	strokeWidth: 2,
	strokeLinecap: 'round',
	strokeLinejoin: 'round',
	'aria-hidden': true,
	focusable: 'false',
};
export const IconFilter = () => (
	<svg { ...svg } width="18" height="18">
		<path d="M4 7h16M7 12h10M10 17h4" />
	</svg>
);
const IconClose = () => (
	<svg { ...svg } width="22" height="22">
		<path d="M6 6l12 12M18 6L6 18" />
	</svg>
);
export const IconTrash = () => (
	<svg { ...svg } width="20" height="20">
		<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5" />
	</svg>
);
const IconShare = () => (
	<svg { ...svg } width="22" height="22">
		<circle cx="18" cy="5" r="3" />
		<circle cx="6" cy="12" r="3" />
		<circle cx="18" cy="19" r="3" />
		<path d="M8.600 10.500l6.800-4M8.600 13.500l6.800 4" />
	</svg>
);
const IconStar = ( { on } ) => (
	<svg { ...svg } width="24" height="24" strokeWidth={ 1.8 } fill={ on ? 'currentColor' : 'none' }>
		<path d="M12 3l2.8 5.8 6.2.9-4.500 4.400 1.100 6.300L12 17.400l-5.600 3 1.100-6.300L3 9.700l6.200-.9z" />
	</svg>
);

// Seule la popup du dessus réagit à Échap.
const stack = [];

export function Modal( { title, onClose, children, footer, className = '' } ) {
	const vars = useContext( ThemeVars );
	const ref = useRef();
	const closeRef = useRef( onClose );
	closeRef.current = onClose;

	useEffect( () => {
		const id = Symbol( 'modal' );
		stack.push( id );
		const previousFocus = document.activeElement;
		const previousOverflow = document.body.style.overflow;
		document.body.style.overflow = 'hidden';
		ref.current?.focus();

		const onKey = ( e ) => {
			if ( e.key === 'Escape' && stack[ stack.length - 1 ] === id ) {
				closeRef.current();
			}
		};
		document.addEventListener( 'keydown', onKey );
		return () => {
			document.removeEventListener( 'keydown', onKey );
			stack.splice( stack.indexOf( id ), 1 );
			document.body.style.overflow = previousOverflow;
			previousFocus?.focus?.();
		};
	}, [] );

	return createPortal(
		<div
			className="rt-scope rt-overlay"
			style={ vars }
			onMouseDown={ ( e ) => e.target === e.currentTarget && onClose() }
		>
			<div
				className={ `rt-modal ${ className }` }
				role="dialog"
				aria-modal="true"
				aria-label={ title }
				tabIndex={ -1 }
				ref={ ref }
			>
				<div className="rt-modal__head">
					<h2>{ title }</h2>
					<button type="button" className="rt-icon-btn" aria-label="Fermer" onClick={ onClose }>
						<IconClose />
					</button>
				</div>
				<div className="rt-modal__body">{ children }</div>
				{ footer && <div className="rt-modal__foot">{ footer }</div> }
			</div>
		</div>,
		document.body
	);
}

export function Confirm( { title, message, confirmLabel, cancelLabel = 'Non, garder', onConfirm, onCancel, busy } ) {
	return (
		<Modal
			title={ title }
			onClose={ onCancel }
			className="rt-modal--small"
			footer={
				<>
					<button type="button" className="rt-btn rt-btn--ghost" onClick={ onCancel }>
						{ cancelLabel }
					</button>
					<button type="button" className="rt-btn rt-btn--danger" disabled={ busy } onClick={ onConfirm }>
						{ confirmLabel }
					</button>
				</>
			}
		>
			<p>{ message }</p>
		</Modal>
	);
}

export function Star( { on, onClick, title } ) {
	return (
		<button
			type="button"
			className={ `rt-star${ on ? ' is-on' : '' }` }
			aria-pressed={ on }
			aria-label={ on ? `Retirer « ${ title } » des favoris` : `Mettre « ${ title } » en favori` }
			onClick={ ( e ) => {
				e.stopPropagation();
				onClick();
			} }
		>
			<IconStar on={ on } />
		</button>
	);
}

/** Partage le lien d'une table : menu du téléphone, sinon copie du lien. */
export function Share( { game, url, onCopied } ) {
	const share = async ( e ) => {
		e.stopPropagation();
		const link = `${ url || window.location.href.split( '#' )[ 0 ] }#table-${ game.id }`;
		if ( window.navigator.share && window.matchMedia?.( '(pointer: coarse)' ).matches ) {
			try {
				await window.navigator.share( { title: game.title, url: link } );
			} catch {
				// Partage fermé sans choisir.
			}
			return;
		}
		try {
			await window.navigator.clipboard.writeText( link );
			onCopied( 'Lien de la table copié.', 'success' );
		} catch {
			// eslint-disable-next-line no-alert
			window.prompt( 'Copie ce lien :', link );
		}
	};
	return (
		<button type="button" className="rt-star rt-share" aria-label={ `Partager « ${ game.title } »` } title="Partager" onClick={ share }>
			<IconShare />
		</button>
	);
}

export function Toast( { toast } ) {
	if ( ! toast ) {
		return null;
	}
	return (
		<div className={ `rt-toast rt-toast--${ toast.tone }` } role="status" key={ toast.id }>
			{ toast.message }
		</div>
	);
}
