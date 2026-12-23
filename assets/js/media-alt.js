/**
 * EO SEO: alternative texts edited in the list view of the media library.
 *
 * Saved with the REST API of WordPress when the field is left or on Enter (which moves to the next image);
 * Escape restores the saved text.
 */
( function () {
	'use strict';

	const { __ } = wp.i18n;
	const selector = '[data-eo-seo-alt]';

	function setStatus( input, text, state ) {
		const status = input.parentNode.querySelector( '[data-eo-seo-alt-status]' );
		if ( status ) {
			status.textContent = text;
			status.className = 'eo-seo-alt__status' + ( state ? ' is-' + state : '' );
		}
	}

	function save( input ) {
		const value = input.value.trim();
		if ( value === input.dataset.saved || input.dataset.saving === value ) {
			return;
		}

		input.dataset.saving = value;
		setStatus( input, __( 'Saving…', 'eo-seo' ), 'busy' );

		wp.apiFetch( {
			path: '/wp/v2/media/' + input.dataset.eoSeoAlt,
			method: 'POST',
			data: { alt_text: value },
		} )
			.then( ( media ) => {
				input.dataset.saved = media.alt_text;
				if ( document.activeElement !== input ) {
					input.value = media.alt_text;
				}
				setStatus( input, __( 'Saved', 'eo-seo' ), 'done' );
				wp.a11y.speak( __( 'Alternative text saved.', 'eo-seo' ) );
			} )
			.catch( ( error ) => {
				const message = ( error && error.message ) || __( 'The alternative text could not be saved.', 'eo-seo' );
				setStatus( input, message, 'error' );
				wp.a11y.speak( message, 'assertive' );
			} )
			.finally( () => {
				delete input.dataset.saving;
			} );
	}

	// "Decorative image": saved as soon as it is ticked, put back when the save fails.
	document.addEventListener( 'change', ( event ) => {
		const box = event.target;
		if ( ! box.matches || ! box.matches( '[data-eo-seo-decorative]' ) ) {
			return;
		}

		const field = box.closest( '.eo-seo-alt' ).querySelector( selector );
		box.disabled = true;
		setStatus( field, __( 'Saving…', 'eo-seo' ), 'busy' );

		wp.apiFetch( {
			path: '/wp/v2/media/' + box.dataset.eoSeoDecorative,
			method: 'POST',
			data: { meta: { _eo_seo_decorative: box.checked } },
		} )
			.then( () => {
				setStatus( field, __( 'Saved', 'eo-seo' ), 'done' );
				wp.a11y.speak( __( 'Saved', 'eo-seo' ) );
			} )
			.catch( ( error ) => {
				const message = ( error && error.message ) || __( 'The change could not be saved.', 'eo-seo' );
				box.checked = ! box.checked;
				setStatus( field, message, 'error' );
				wp.a11y.speak( message, 'assertive' );
			} )
			.finally( () => {
				box.disabled = false;
			} );
	} );

	document.addEventListener( 'focusout', ( event ) => {
		if ( event.target.matches && event.target.matches( selector ) ) {
			save( event.target );
		}
	} );

	document.addEventListener( 'keydown', ( event ) => {
		const input = event.target;
		if ( ! input.matches || ! input.matches( selector ) ) {
			return;
		}

		if ( 'Enter' === event.key ) {
			// The field is inside the filter form of the list: never submit it.
			event.preventDefault();
			save( input );
			const fields = Array.from( document.querySelectorAll( selector ) );
			const next = fields[ fields.indexOf( input ) + 1 ];
			if ( next ) {
				next.focus();
			}
		} else if ( 'Escape' === event.key ) {
			input.value = input.dataset.saved;
			setStatus( input, '', '' );
		}
	} );
}() );
