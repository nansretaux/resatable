import { useState } from '@wordpress/element';
import { Modal } from './ui';

/**
 * Identification par pseudo seul. Retaper le même pseudo (sur un autre appareil par exemple)
 * permet de retrouver ses tables.
 */
export default function Identify( { api, mj, gmContext, onDone, onClose } ) {
	const [ pseudo, setPseudo ] = useState( '' );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	const submit = async () => {
		setBusy( true );
		setError( null );
		try {
			onDone( await api.identify( { pseudo, mj } ) );
		} catch ( e ) {
			setError( e.message );
		} finally {
			setBusy( false );
		}
	};

	return (
		<Modal title="M’identifier" onClose={ onClose } className="rt-modal--small">
			<form
				className="rt-form"
				onSubmit={ ( e ) => {
					e.preventDefault();
					submit();
				} }
			>
				<p className="rt-muted">
					{ gmContext
						? 'Choisis un pseudo pour créer ta table ou t’inscrire.'
						: 'Choisis un pseudo pour t’inscrire à une table.' }
				</p>

				<label className="rt-field">
					<span>Pseudo</span>
					<input
						type="text"
						autoComplete="nickname"
						autoCapitalize="words"
						required
						minLength={ 2 }
						maxLength={ 40 }
						value={ pseudo }
						onChange={ ( e ) => setPseudo( e.target.value ) }
					/>
				</label>

				<div className="rt-note">
					<strong>Retiens bien ton pseudo</strong> : il te servira d’identifiant pour
					retrouver tes tables plus tard, depuis n’importe quel appareil. Il est visible
					des autres participant·es.
				</div>

				{ error && <p className="rt-error">{ error }</p> }

				<button type="submit" className="rt-btn rt-btn--primary rt-btn--block" disabled={ busy }>
					{ busy ? 'Un instant…' : 'C’est parti !' }
				</button>
			</form>
		</Modal>
	);
}
