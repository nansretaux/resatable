import { useState } from '@wordpress/element';
import { Modal } from './ui';

/** Texte avec retours à la ligne et liens cliquables (le texte vient des orgas, il n'est jamais interprété comme du HTML). */
export function RichText( { text } ) {
	const parts = String( text || '' ).split( /(https?:\/\/[^\s<]+)/g );
	return (
		<p className="rt-rich">
			{ parts.map( ( part, i ) =>
				/^https?:\/\//.test( part ) ? (
					<a key={ i } href={ part } target="_blank" rel="noopener noreferrer">
						{ part.replace( /^https?:\/\//, '' ) }
					</a>
				) : (
					part
				)
			) }
		</p>
	);
}

function Glossary( { items } ) {
	return (
		<dl className="rt-glossary">
			{ items.map( ( item ) => (
				<div key={ item.id }>
					<dt>{ item.label }</dt>
					{ item.description && <dd>{ item.description }</dd> }
				</div>
			) ) }
		</dl>
	);
}

function ContactForm( { api, me } ) {
	const [ values, setValues ] = useState( { name: me?.pseudo || '', email: me?.email || '', message: '', website: '' } );
	const [ status, setStatus ] = useState( 'idle' ); // idle | sending | sent
	const [ error, setError ] = useState( null );
	const set = ( patch ) => setValues( ( v ) => ( { ...v, ...patch } ) );

	if ( status === 'sent' ) {
		return <p className="rt-done">Ton message est parti ! Les orgas te répondront par mail.</p>;
	}

	return (
		<form
			className="rt-form"
			onSubmit={ async ( e ) => {
				e.preventDefault();
				setStatus( 'sending' );
				setError( null );
				try {
					await api.contact( values );
					setStatus( 'sent' );
				} catch ( err ) {
					setError( err.data?.messages?.join( ' ' ) || err.message );
					setStatus( 'idle' );
				}
			} }
		>
			<div className="rt-grid2">
				<label className="rt-field">
					<span>Pseudo ou prénom</span>
					<input type="text" required minLength={ 2 } maxLength={ 80 } autoComplete="nickname" value={ values.name } onChange={ ( e ) => set( { name: e.target.value } ) } />
				</label>
				<label className="rt-field">
					<span>Mail</span>
					<input type="email" required autoComplete="email" value={ values.email } onChange={ ( e ) => set( { email: e.target.value } ) } />
				</label>
			</div>
			<label className="rt-field">
				<span>Message</span>
				<textarea required minLength={ 10 } maxLength={ 5000 } rows={ 5 } value={ values.message } onChange={ ( e ) => set( { message: e.target.value } ) } />
			</label>
			{ /* Champ piège invisible : seuls les robots le remplissent. */ }
			<label className="rt-hp" aria-hidden="true">
				Site web
				<input type="text" tabIndex={ -1 } autoComplete="off" value={ values.website } onChange={ ( e ) => set( { website: e.target.value } ) } />
			</label>
			{ error && <p className="rt-error">{ error }</p> }
			<button type="submit" className="rt-btn rt-btn--primary" disabled={ status === 'sending' }>
				{ status === 'sending' ? 'Envoi…' : 'Envoyer aux orgas' }
			</button>
		</form>
	);
}

/**
 * Popup « Aide / FAQ » : explication des triggers warnings et des outils de sécurité, FAQ, contact.
 * section : partie à afficher en premier (« triggers » ou « safety »), depuis la fiche d'une table.
 */
export default function Help( { help, catalog, api, me, section, onClose } ) {
	const scrollTo = ( node ) => node?.scrollIntoView?.( { block: 'start' } );

	return (
		<Modal title="Aide / FAQ" onClose={ onClose }>
			<div className="rt-help">
				<nav className="rt-help__nav" aria-label="Sommaire">
					<a href="#rt-help-tw">Triggers warnings</a>
					<a href="#rt-help-safety">Outils de sécurité</a>
					{ help.faq.length > 0 && <a href="#rt-help-faq">Questions fréquentes</a> }
					{ help.contact_enabled && <a href="#rt-help-contact">Écrire aux orgas</a> }
				</nav>

				<section id="rt-help-tw" ref={ section === 'triggers' ? scrollTo : undefined }>
					<h3>Les triggers warnings</h3>
					<RichText text={ help.tw_intro } />
					<Glossary items={ catalog.triggers } />
				</section>

				<section id="rt-help-safety" ref={ section === 'safety' ? scrollTo : undefined }>
					<h3>Les outils de sécurité émotionnelle</h3>
					<RichText text={ help.safety_intro } />
					<Glossary items={ catalog.safety } />
				</section>

				{ help.faq.length > 0 && (
					<section id="rt-help-faq">
						<h3>Questions fréquentes</h3>
						{ help.faq.map( ( item, i ) => (
							<details key={ i } className="rt-faq">
								<summary>{ item.q }</summary>
								<RichText text={ item.a } />
							</details>
						) ) }
					</section>
				) }

				{ help.contact_enabled && (
					<section id="rt-help-contact">
						<h3>Écrire aux orgas</h3>
						<ContactForm api={ api } me={ me } />
					</section>
				) }
			</div>
		</Modal>
	);
}
