import { useState } from '@wordpress/element';
import { Modal } from './ui';
import { emailSuggestion } from './format';

/**
 * Identification par mail. Mail connu : connexion directe. Mail inconnu : pseudo, puis mail de vérification.
 * link : jeton d'un lien de mail déjà cliqué dont le pseudo vient d'être pris (il reste à en choisir un autre).
 */
const days = ( n ) => `${ n } jour${ n > 1 ? 's' : '' }`;

export default function Identify( { api, mj, gmContext, link = '', retentionDays = 30, onDone, onClose } ) {
	const [ step, setStep ] = useState( link ? 'rename' : 'email' );
	const [ email, setEmail ] = useState( '' );
	const [ pseudo, setPseudo ] = useState( '' );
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
			setError( e.message );
		} finally {
			setBusy( false );
		}
	};

	const send = ( again = false ) =>
		run( async () => {
			const data = await api.login( { email: email.trim(), pseudo, mj } );
			if ( data.token ) {
				onDone( data );
				return;
			}
			if ( data.step === 'pseudo' ) {
				setStep( 'pseudo' );
				return;
			}
			setStep( 'sent' );
			if ( again ) {
				setInfo( 'Un nouveau mail est parti.' );
			}
		} );

	/** Le lien a été cliqué ailleurs (téléphone par exemple) : le mail est maintenant connu. */
	const check = () =>
		run( async () => {
			const data = await api.login( { email: email.trim(), mj, check: true } );
			if ( data.token ) {
				onDone( data );
			} else {
				setInfo( 'Ton inscription n’est pas encore validée : clique sur le lien du mail, puis réessaie.' );
			}
		} );

	const rename = () => run( async () => onDone( await api.verify( { token: link, pseudo } ) ) );

	const suggestion = emailSuggestion( email );

	const restart = () => {
		setStep( 'email' );
		setPseudo( '' );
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
		sent: 'J’ai cliqué sur le lien',
		rename: 'Choisir ce pseudo',
	}[ step ];

	const onSubmit = ( e ) => {
		e.preventDefault();
		if ( step === 'sent' ) {
			check();
		} else if ( step === 'rename' ) {
			rename();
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
								? 'Pour créer ta table ou t’inscrire, commence par ton mail.'
								: 'Pour réserver, commence par ton mail.' }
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
						<p className="rt-field__hint">
							Ton mail sert uniquement à t’identifier et à t’envoyer les infos sur tes tables. Il sera supprimé de notre base de
							données { days( retentionDays ) } après l’événement.
						</p>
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
							Un mail de vérification vient de partir à <strong>{ email.trim() }</strong> pour{ ' ' }
							<strong>{ pseudo }</strong>. Clique sur le lien qu’il contient pour valider ton inscription et
							commencer à réserver.
						</p>
						<p className="rt-muted rt-small">
							Tu l’as ouvert sur un autre appareil ? Reviens ici et continue avec le bouton ci-dessous.
						</p>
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
