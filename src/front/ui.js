import {
	createContext,
	createPortal,
	useContext,
	useEffect,
	useRef,
} from '@wordpress/element';

/** Couleurs de l'événement, à reporter sur les popups (rendues hors de la page). */
export const ThemeVars = createContext( {} );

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
						✕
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
			{ on ? '★' : '☆' }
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
