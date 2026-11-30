import { useState } from '@wordpress/element';
import { Modal } from './ui';
import { emailSuggestion } from './format';

/**
 * Identification par mail vérifié, en étapes : mail → pseudo (mail inconnu seulement) → mail envoyé (lien ou code).
 * link : jeton d'un lien de mail déjà cliqué dont le pseudo vient d'être pris (il reste à en choisir un autre).
 */
export default function Identify( { api, mj, gmContext, link = '', onDone, onClose } ) {
	const [ step, setStep ] = useState( link ? 'rename' : 'email' );
	const [ email, setEmail ] = useState( '' );
	const [ pseudo, setPseudo ] = useState( '' );
	const [ code, setCode ] = useState( '' );
	const [ request, setRequest ] = useState( '' );
	const [ error, setError ] = useState( link ? 'Ce pseudo vient d’être pris : choisis-en un autre.' : null );
	const [ info, setInfo ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	const run = async ( action ) => {
		setBusy( true );
		setError( null );
		setInfo( null );
		try {
			await action();
		} catch ( e ) {
			if ( e.code === 'pseudo_taken' && ( step === 'sent' || step === 'rename' ) ) {
				setStep( 'rename' );
			}
			setError( e.message );
		} finally {
			setBusy( false );
		}
	};

	const send = ( again = false ) =>
		run( async () => {
			const data = await api.login( { email: email.trim(), pseudo, mj } );
			if ( data.step === 'pseudo' ) {
				setStep( 'pseudo' );
				return;
			}
			setRequest( data.request );
			setCode( '' );
			setStep( 'sent' );
			if ( again ) {
				setInfo( 'Un nouveau mail est parti. Utilise le code le plus récent.' );
			}
		} );

	const verify = ( withPseudo ) =>
		run( async () =>
			onDone( await api.verify( { ...( link ? { token: link } : { request, code } ), ...( withPseudo ? { pseudo } : {} ) } ) )
		);

	const suggestion = emailSuggestion( email );

	const restart = () => {
		setStep( 'email' );
		setPseudo( '' );
		setCode( '' );
		setError( null );
		setInfo( null );
	};

	const pseudoField = (
		<label className="rt-field">
			<span>Ton pseudo</span>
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
	);

	const submitLabel = {
		email: 'Continuer',
		pseudo: 'Recevoir le mail de vérification',
		sent: 'Valider le code',
		rename: 'Choisir ce pseudo',
	}[ step ];

	const onSubmit = ( e ) => {
		e.preventDefault();
		if ( step === 'sent' ) {
			verify( false );
		} else if ( step === 'rename' ) {
			verify( true );
		} else {
			send();
		}
	};

	return (
		<Modal title={ step === 'sent' ? 'Regarde tes mails' : 'M’identifier' } onClose={ onClose } className="rt-modal--small">
			<form className="rt-form" onSubmit={ onSubmit }>
				{ step === 'email' && (
					<>
						<p className="rt-muted">
							{ gmContext
								? 'Pour créer ta table ou t’inscrire, commence par ton mail. Tu es déjà venu·e ? Le même mail retrouve tes tables.'
								: 'Pour réserver, commence par ton mail. Tu es déjà venu·e ? Le même mail retrouve tes tables.' }
						</p>
						<label className="rt-field">
							<span>Ton mail</span>
							<input
								type="email"
								autoComplete="email"
								required
								maxLength={ 190 }
								value={ email }
								onChange={ ( e ) => setEmail( e.target.value ) }
							/>
						</label>
						{ suggestion && (
							<button type="button" className="rt-suggest" onClick={ () => setEmail( suggestion ) }>
								Tu voulais dire { suggestion } ?
							</button>
						) }
					</>
				) }

				{ step === 'pseudo' && (
					<>
						<p>
							C’est ta première fois ici avec <strong>{ email.trim() }</strong>.
						</p>
						<div className="rt-note">
							<strong>Retiens bien ce mail</strong> : c’est lui qui te permettra de retrouver tes tables,
							depuis n’importe quel appareil. Ton pseudo, lui, est visible des autres participant·es.
						</div>
						{ pseudoField }
					</>
				) }

				{ step === 'rename' && pseudoField }

				{ step === 'sent' && (
					<>
						<p>
							Un mail vient de partir à <strong>{ email.trim() }</strong>
							{ pseudo && (
								<>
									{ ' ' }
									pour <strong>{ pseudo }</strong>
								</>
							) }
							. Clique sur le lien qu’il contient { pseudo ? 'pour valider ton inscription et commencer à réserver' : 'pour te connecter' }.
						</p>
						<label className="rt-field">
							<span>Ou tape ici le code à 4 chiffres du mail</span>
							<input
								className="rt-code"
								type="text"
								inputMode="numeric"
								autoComplete="one-time-code"
								required
								pattern="[0-9]{4}"
								maxLength={ 4 }
								value={ code }
								onChange={ ( e ) => setCode( e.target.value.replace( /[^0-9]/g, '' ) ) }
							/>
						</label>
						<p className="rt-muted rt-small">
							Rien reçu ? Regarde dans les indésirables.{ ' ' }
							<button type="button" className="rt-link" disabled={ busy } onClick={ () => send( true ) }>
								Renvoyer le mail
							</button>
						</p>
					</>
				) }

				{ info && <p className="rt-note">{ info }</p> }
				{ error && (
					<p className="rt-error" role="alert">
						{ error }
					</p>
				) }

				<button type="submit" className="rt-btn rt-btn--primary rt-btn--block" disabled={ busy }>
					{ busy ? 'Un instant…' : submitLabel }
				</button>
				{ ( step === 'pseudo' || step === 'sent' ) && (
					<button type="button" className="rt-btn rt-btn--ghost rt-btn--block rt-btn--after" disabled={ busy } onClick={ restart }>
						Changer de mail
					</button>
				) }
			</form>
		</Modal>
	);
}
