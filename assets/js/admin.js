/**
 * EO SEO admin screens: media picker, character counters, template variables and
 * the address section of a local business. No dependency besides wp.media and wp.i18n.
 */
( function () {
	const { __, _n, sprintf } = wp.i18n;

	// Media picker.
	document.querySelectorAll( '[data-eo-seo-media]' ).forEach( ( field ) => {
		const input = field.querySelector( '[data-eo-seo-media-input]' );
		const preview = field.querySelector( '[data-eo-seo-media-preview]' );
		const remove = field.querySelector( '[data-eo-seo-media-remove]' );
		const large = field.classList.contains( 'eo-seo-media--large' );
		let frame;

		field.querySelector( '[data-eo-seo-media-select]' ).addEventListener( 'click', () => {
			if ( ! frame ) {
				frame = wp.media( {
					title: __( 'Choose an image', 'eo-seo' ),
					library: { type: 'image' },
					multiple: false,
				} );
				frame.on( 'select', () => {
					const image = frame.state().get( 'selection' ).first().toJSON();
					const sizes = image.sizes || {};
					const size = ( large ? sizes.medium_large || sizes.large : sizes.thumbnail ) || image;
					const img = document.createElement( 'img' );
					img.src = size.url;
					img.alt = '';
					preview.replaceChildren( img );
					input.value = image.id;
					remove.hidden = false;
					field.classList.add( 'has-image' );
				} );
			}
			frame.open();
		} );

		remove.addEventListener( 'click', () => {
			input.value = '0';
			preview.replaceChildren();
			remove.hidden = true;
			field.classList.remove( 'has-image' );
		} );
	} );

	// Length gauges of the SEO box: they measure only what is typed (an empty field uses the template).
	document.querySelectorAll( '[data-eo-seo-counter]' ).forEach( ( field ) => {
		const [ min, max ] = field.dataset.eoSeoCounter.split( ',' ).map( Number );
		const meter = document.createElement( 'div' );
		const bar = document.createElement( 'span' );
		const fill = document.createElement( 'span' );
		const text = document.createElement( 'span' );
		meter.className = 'eo-seo-meter';
		bar.className = 'eo-seo-meter__bar';
		text.className = 'eo-seo-meter__text';
		bar.append( fill );
		meter.append( bar, text );
		field.after( meter );

		const update = () => {
			const length = field.value.length;
			fill.style.width = Math.min( 100, ( 100 * length ) / max ) + '%';
			meter.className = 'eo-seo-meter';
			if ( ! length ) {
				text.textContent = field.placeholder
					? __( 'Empty: the template writes it automatically (grey text). Write your own.', 'eo-seo' )
					: __( 'Empty.', 'eo-seo' );
				return;
			}
			meter.classList.add( length < min || length > max ? 'eo-seo-meter--bad' : 'eo-seo-meter--good' );
			text.textContent = sprintf(
				/* translators: 1: number of characters, 2: minimum, 3: maximum. */
				__( '%1$d characters (recommended: %2$d to %3$d)', 'eo-seo' ),
				length,
				min,
				max
			);
		};
		field.addEventListener( 'input', update );
		update();
	} );

	// Live Google preview of the SEO box: what is typed, else the value of the template.
	document.querySelectorAll( '[data-eo-seo-box]' ).forEach( ( box ) => {
		const vars = { sitename: box.dataset.sitename, sep: box.dataset.sep, title: box.dataset.title, term: box.dataset.title };
		const render = ( value ) =>
			value
				.replace( /%([a-z_]+)%/g, ( match, name ) => ( name in vars ? vars[ name ] : '' ) )
				.replace( /\s+/g, ' ' )
				.trim();

		box.querySelectorAll( '[data-eo-seo-preview]' ).forEach( ( field ) => {
			const target = box.querySelector( '[data-eo-seo-serp="' + field.dataset.eoSeoPreview + '"]' );
			if ( target ) {
				field.addEventListener( 'input', () => {
					target.textContent = render( field.value || field.placeholder );
				} );
			}
		} );
	} );

	// Template variables: a click inserts the variable in the last focused template field.
	const templates = document.querySelectorAll( '[data-eo-seo-template]' );
	let lastField = templates[ 0 ];
	templates.forEach( ( field ) => field.addEventListener( 'focus', () => ( lastField = field ) ) );
	document.querySelectorAll( '[data-eo-seo-variable]' ).forEach( ( chip ) => {
		chip.addEventListener( 'click', () => {
			if ( ! lastField ) {
				return;
			}
			const variable = chip.dataset.eoSeoVariable;
			const start = lastField.selectionStart ?? lastField.value.length;
			const end = lastField.selectionEnd ?? start;
			const before = lastField.value.slice( 0, start );
			const glue = before && ! before.endsWith( ' ' ) ? ' ' : '';
			lastField.value = before + glue + variable + lastField.value.slice( end );
			lastField.focus();
			const caret = start + glue.length + variable.length;
			lastField.setSelectionRange( caret, caret );
		} );
	} );

	// Site scan: the dashboard runs the batches one after the other while it is open, then reloads
	// to show the new figures. Without JavaScript, the form starts the scan in the background (WP-Cron).
	const scan = document.querySelector( '[data-eo-seo-scan]' );
	if ( scan && wp.apiFetch ) {
		const status = scan.querySelector( '[data-eo-seo-scan-status]' );
		const bar = scan.querySelector( '[data-eo-seo-scan-bar]' );
		const button = scan.querySelector( '[data-eo-seo-scan-button]' );

		const show = ( state ) => {
			const total = Math.max( state.total, 1 );
			bar.hidden = false;
			bar.firstElementChild.style.width = Math.round( ( 100 * state.done ) / total ) + '%';
			status.textContent = sprintf(
				/* translators: 1: contents analyzed, 2: contents to analyze. */
				__( 'Scan in progress: %1$d of %2$d contents.', 'eo-seo' ),
				Math.min( state.done, state.total ),
				state.total
			);
		};

		const step = () =>
			wp.apiFetch( { path: '/eo-seo/v1/scan/step', method: 'POST' } ).then( ( state ) => {
				show( state );
				if ( 'running' === state.status ) {
					// A batch of the background scan may hold the lock: try again shortly.
					return new Promise( ( resolve ) => setTimeout( resolve, 400 ) ).then( step );
				}
				status.textContent = __( 'Scan finished. Updating the figures…', 'eo-seo' );
				window.location.reload();
			} );

		const fail = () => {
			status.textContent = __( 'The scan could not continue from this page: it goes on in the background.', 'eo-seo' );
			button.disabled = false;
			scan.classList.remove( 'is-running' );
		};

		scan.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			button.disabled = true;
			scan.classList.add( 'is-running' );
			wp.apiFetch( { path: '/eo-seo/v1/scan', method: 'POST' } )
				.then( ( state ) => {
					show( state );
					return step();
				} )
				.catch( fail );
		} );

		// A scan already running (nightly or after a change): this page helps it along.
		if ( '1' === scan.dataset.running ) {
			step().catch( fail );
		}
	}

	// Address, phone and opening hours: only for a local business.
	const types = document.querySelector( '[data-eo-seo-identity-type]' );
	const local = document.querySelectorAll( '[data-eo-seo-local-business]' );
	if ( types && local.length ) {
		types.addEventListener( 'change', ( event ) => {
			local.forEach( ( section ) => {
				section.hidden = 'local_business' !== event.target.value;
			} );
		} );
	}

	// Opening hours: the ranges of an open day, "Closed" otherwise.
	const hours = document.querySelector( '[data-eo-seo-hours]' );
	if ( hours ) {
		const days = [ ...hours.querySelectorAll( '[data-eo-seo-day]' ) ];
		const sync = ( day ) => {
			const open = day.querySelector( '.eo-seo-switch__input' ).checked;
			day.querySelector( '[data-eo-seo-ranges]' ).hidden = ! open;
			day.querySelector( '[data-eo-seo-closed]' ).hidden = open;
		};
		days.forEach( ( day ) => {
			day.querySelector( '.eo-seo-switch__input' ).addEventListener( 'change', () => sync( day ) );
		} );

		// Shortcut: Tuesday to Friday take the hours of Monday.
		const copy = document.querySelector( '[data-eo-seo-copy-monday]' );
		copy.hidden = false;
		copy.addEventListener( 'click', () => {
			const monday = days[ 0 ];
			const times = [ ...monday.querySelectorAll( 'input[type="time"]' ) ].map( ( input ) => input.value );
			days.slice( 1, 5 ).forEach( ( day ) => {
				day.querySelector( '.eo-seo-switch__input' ).checked = monday.querySelector( '.eo-seo-switch__input' ).checked;
				const inputs = [ ...day.querySelectorAll( 'input[type="time"]' ) ];
				inputs.forEach( ( input, index ) => {
					input.value = times[ index ] ?? '';
				} );
				sync( day );
			} );
			wp.a11y?.speak( __( 'Tuesday to Friday now have the hours of Monday.', 'eo-seo' ) );
		} );
	}

	// Copy buttons (redirect address of the Google Cloud client). Hidden without JavaScript.
	document.querySelectorAll( '[data-eo-seo-copy]' ).forEach( ( button ) => {
		const input = document.getElementById( button.dataset.eoSeoCopy );
		if ( ! input || ! navigator.clipboard ) {
			return;
		}
		button.hidden = false;
		button.addEventListener( 'click', () => {
			navigator.clipboard.writeText( input.value ).then( () => {
				wp.a11y?.speak( __( 'Address copied.', 'eo-seo' ) );
				const label = button.textContent;
				button.textContent = __( 'Copied', 'eo-seo' );
				setTimeout( () => {
					button.textContent = label;
				}, 2000 );
			} );
		} );
	} );

	// Bulk actions of a table: "select all", number of ticked rows. Without JavaScript: the boxes one by one.
	const bulk = document.querySelector( '[data-eo-seo-bulk]' );
	if ( bulk ) {
		const all = document.querySelector( '[data-eo-seo-bulk-all]' );
		const items = [ ...document.querySelectorAll( '[data-eo-seo-bulk-item]' ) ];
		const count = bulk.querySelector( '[data-eo-seo-bulk-count]' );
		const submit = bulk.querySelector( '[data-eo-seo-bulk-submit]' );
		const refresh = () => {
			const ticked = items.filter( ( item ) => item.checked ).length;
			all.checked = ticked > 0 && ticked === items.length;
			all.indeterminate = ticked > 0 && ticked < items.length;
			submit.disabled = ! ticked;
			count.textContent = ticked
				/* translators: %d: number of ticked rows. */
				? sprintf( _n( '%d ticked', '%d ticked', ticked, 'eo-seo' ), ticked )
				: '';
		};
		all.addEventListener( 'change', () => {
			items.forEach( ( item ) => {
				item.checked = all.checked;
			} );
			refresh();
		} );
		items.forEach( ( item ) => item.addEventListener( 'change', refresh ) );
		refresh();
	}

	// Dashboard, speed of the home page: one device per request (up to a minute each), then only
	// this card is replaced. Started by the button, or on its own when the measures are old.
	const setUpSpeed = ( card ) => {
		const button = card.querySelector( '[data-eo-seo-speed-measure]' );
		if ( ! button ) {
			return;
		}
		const status = card.querySelector( '[data-eo-seo-speed-status]' );
		const measure = ( device ) => wp.apiFetch( { path: '/eo-seo/v1/page-speed', method: 'POST', data: { device } } );
		const run = () => {
			button.disabled = true;
			status.textContent = __( 'Google is loading the home page on a mobile, then on a computer: up to two minutes. You can keep working on this page.', 'eo-seo' );
			measure( 'mobile' )
				.then( () => measure( 'desktop' ) )
				.then( () => fetch( window.location.href, { credentials: 'same-origin' } ) )
				.then( ( page ) => ( page.ok ? page.text() : '' ) )
				.then( ( html ) => {
					const fresh = html && new DOMParser().parseFromString( html, 'text/html' ).querySelector( '[data-eo-seo-speed]' );
					if ( ! fresh ) {
						throw new Error( __( 'Reload the page to see the measures.', 'eo-seo' ) );
					}
					const node = document.adoptNode( fresh );
					card.replaceWith( node );
					node.removeAttribute( 'data-refresh' );
					setUpSpeed( node );
					wp.a11y.speak( __( 'Speed measured.', 'eo-seo' ) );
				} )
				.catch( ( error ) => {
					button.disabled = false;
					status.textContent = ( error && error.message ) || __( 'The speed could not be measured.', 'eo-seo' );
				} );
		};
		button.hidden = false;
		button.addEventListener( 'click', run );
		if ( card.hasAttribute( 'data-refresh' ) ) {
			run();
		}
	};
	document.querySelectorAll( '[data-eo-seo-speed]' ).forEach( setUpSpeed );

	// Dashboard, Google opportunities: one list per type, the filters show one.
	document.querySelectorAll( '[data-eo-seo-opps]' ).forEach( ( card ) => {
		// One page per list, the others behind "Show the N other pages". Without JavaScript: the whole list.
		card.querySelectorAll( '[data-eo-seo-opps-more]' ).forEach( ( button ) => {
			const items = [ ...button.closest( '.eo-seo-opps__panel' ).querySelectorAll( '.eo-seo-opps__item' ) ].slice( 1 );
			const show = ( open ) => {
				items.forEach( ( item ) => {
					item.hidden = ! open;
				} );
				button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				button.textContent = open ? button.dataset.less : button.dataset.more;
			};
			show( false );
			button.hidden = false;
			button.addEventListener( 'click', () => show( 'false' === button.getAttribute( 'aria-expanded' ) ) );
		} );

		// Analytics figures older than a day: updated in the background with the access of the
		// person in Site Kit, then only this block is replaced. A failure keeps the old figures
		// (the reason is shown in the settings).
		const analytics = card.querySelector( '[data-eo-seo-analytics][data-refresh]' );
		if ( analytics ) {
			wp.apiFetch( { path: '/eo-seo/v1/analytics/refresh', method: 'POST' } )
				.then( ( answer ) => ( answer.updated ? fetch( window.location.href, { credentials: 'same-origin' } ) : null ) )
				.then( ( page ) => ( page && page.ok ? page.text() : '' ) )
				.then( ( html ) => {
					const fresh = html && new DOMParser().parseFromString( html, 'text/html' ).querySelector( '[data-eo-seo-analytics]' );
					if ( fresh ) {
						analytics.replaceWith( document.adoptNode( fresh ) );
					}
				} )
				.catch( () => {} );
		}

		const filters = card.querySelector( '[data-eo-seo-opps-filters]' );
		if ( ! filters ) {
			return;
		}
		filters.hidden = false;
		filters.addEventListener( 'click', ( event ) => {
			const button = event.target.closest( 'button[data-type]' );
			if ( ! button ) {
				return;
			}
			filters.querySelectorAll( 'button' ).forEach( ( other ) => {
				other.setAttribute( 'aria-pressed', other === button ? 'true' : 'false' );
			} );
			card.querySelectorAll( '.eo-seo-opps__panel' ).forEach( ( panel ) => {
				panel.hidden = panel.dataset.type !== button.dataset.type;
			} );
		} );
	} );
} )();
