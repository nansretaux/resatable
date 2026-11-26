import { useState } from '@wordpress/element';
import { Modal } from './ui';
import { emailSuggestion } from './format';

export default function Identify( { api, mj, gmContext, retentionDays, onDone, onClose } ) {
	const [ pseudo, setPseudo ] = useState( '' );
	const [ email, setEmail ] = useState( '' );
	const [ error, setError ] = useState( null );
	const [ knownPseudo, setKnownPseudo ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	const suggestion = emailSuggestion( email );

	const submit = async ( choice = '' ) => {
		setBusy( true );
		setError( null );
		try {
			const data = await api.identify( { pseudo, email, mj, pseudo_choice: choice } );
			onDone( data );
		} catch ( e ) {
			if ( e.code === 'pseudo_differs' ) {
				setKnownPseudo( e.data?.known_pseudo || '' );
			} else {
				setError( e.message );
			}
		} finally {
			setBusy( false );
		}
	};

	if ( knownPseudo !== null ) {
		return (
			<Modal title="Content·e de te revoir !" onClose={ onClose } className="rt-modal--small">
				<p>
					Avec ce mail, ton pseudo était <strong>{ knownPseudo }</strong>.
				</p>
				{ error && <p className="rt-error">{ error }</p> }
				<div className="rt-stack">
					<button type="button" className="rt-btn rt-btn--primary" disabled={ busy } onClick={ () => submit( 'keep' ) }>
						Garder « { knownPseudo } »
					</button>
					<button type="button" className="rt-btn rt-btn--ghost" disabled={ busy } onClick={ () => submit( 'update' ) }>
						Utiliser « { pseudo.trim() } »
					</button>
				</div>
			</Modal>
		);
	}

	return (
		<Modal title="M’identifier" onClose={ onClose }>
			<form
				className="rt-form"
				onSubmit={ ( e ) => {
					e.preventDefault();
					submit();
				} }
			>
				<p className="rt-muted">
					{ gmContext
						? 'Pour créer ta table ou t’inscrire, indique ton pseudo et ton mail.'
						: 'Pour t’inscrire à une table, indique ton pseudo et ton mail.' }
				</p>

				<label className="rt-field">
					<span>Pseudo</span>
					<input
						type="text"
						autoComplete="nickname"
						required
						minLength={ 2 }
						maxLength={ 40 }
						value={ pseudo }
						onChange={ ( e ) => setPseudo( e.target.value ) }
					/>
				</label>

				<label className="rt-field">
					<span>Mail</span>
					<input
						type="email"
						autoComplete="email"
						inputMode="email"
						required
						value={ email }
						onChange={ ( e ) => setEmail( e.target.value ) }
					/>
				</label>
				{ suggestion && (
					<button type="button" className="rt-suggest" onClick={ () => setEmail( suggestion ) }>
						Tu voulais dire <strong>{ suggestion }</strong> ?
					</button>
				) }

				<div className="rt-note">
					<strong>Retiens bien ton pseudo et ton mail</strong> : ils te serviront
					d’identifiants pour retrouver tes tables plus tard. Ton mail sert aussi à
					t’envoyer le récapitulatif de tes tables et des rappels. Il n’est jamais
					affiché publiquement, ne sert qu’à l’organisation de cet événement et
					sera effacé { retentionDays } jours après sa fin.
				</div>

				{ error && <p className="rt-error">{ error }</p> }

				<button type="submit" className="rt-btn rt-btn--primary rt-btn--block" disabled={ busy }>
					{ busy ? 'Un instant…' : 'C’est parti !' }
				</button>
			</form>
		</Modal>
	);
}
