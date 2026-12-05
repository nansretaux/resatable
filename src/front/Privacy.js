import { Modal } from './ui';
import { RichText } from './Help';

/**
 * Popup « Politique de confidentialité » : textes modifiables par les orgas (page « Politique de confidentialité »),
 * avec le délai de suppression des mails et le mail de contact de l'événement.
 */
export default function Privacy( { parts, contactForm, event, onClose } ) {
	const n = Number( event.retention_days ) || 30;
	// Sans mail de contact renseigné : le formulaire de l'aide, s'il est proposé.
	const contact =
		event.contact_email || ( contactForm ? 'nos orgas via le formulaire « Écrire aux orgas » de l’Aide / FAQ' : 'nos orgas, sur place ou sur le site de l’événement' );
	const fill = ( text ) =>
		String( text )
			.split( '{jours}' )
			.join( `${ n } jour${ n > 1 ? 's' : '' }` )
			.split( '{contact}' )
			.join( contact );

	return (
		<Modal title="Politique de confidentialité" onClose={ onClose }>
			<div className="rt-help rt-privacy">
				{ parts.map( ( part, i ) => (
					<section key={ i }>
						<h3>{ part.q }</h3>
						<RichText text={ fill( part.a ) } />
					</section>
				) ) }
			</div>
		</Modal>
	);
}
