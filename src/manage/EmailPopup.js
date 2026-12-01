import { useEffect, useState } from '@wordpress/element';
import { Modal } from '../front/ui';

/** Mail d'une personne, chargé seulement à l'ouverture. La consultation est notée dans le journal. */
export default function EmailPopup( { person, api, onClose } ) {
	const [ email, setEmail ] = useState( null );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		let closed = false;
		api.revealEmail( person.id )
			.then( ( data ) => ! closed && setEmail( data.email ) )
			.catch( ( e ) => ! closed && setError( e.message ) );
		return () => {
			closed = true;
		};
	}, [ api, person.id ] );

	return (
		<Modal title={ `Mail de ${ person.pseudo }` } onClose={ onClose } className="rt-modal--small">
			{ error && (
				<p className="rt-error" role="alert">
					{ error }
				</p>
			) }
			{ ! error && <p className="rt-email">{ email || 'Un instant…' }</p> }
			<div className="rt-stack">
				<button type="button" className="rt-btn rt-btn--primary rt-btn--block" onClick={ onClose }>
					Fermer
				</button>
			</div>
		</Modal>
	);
}
