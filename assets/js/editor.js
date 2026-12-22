/**
 * EO SEO in the block editor: the SEO fields (saved as post metas by the editor itself), the
 * Google preview and the checks (computed by the server from the unsaved values), in one of
 * two places the person chooses with an icon:
 * - below the content (default, like the SEO plugins people know): tabs drawn in the EO SEO
 *   metabox, in the pane of the metaboxes;
 * - in a full sidebar, in place of the Block / Page sidebar.
 * A coloured badge in the top bar (next to the Settings button) gives the level and shows the panel.
 *
 * Plain script, no build step: it only uses the WordPress globals.
 */
( function ( wp, config ) {
	if ( ! wp || ! config ) {
		return;
	}

	const el = wp.element.createElement;
	const { Fragment, createPortal, useEffect, useRef, useState } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const { useSelect, useDispatch } = wp.data;
	const { useInstanceId } = wp.compose;
	const editor = wp.editor || {};
	const PluginSidebar = editor.PluginSidebar || ( wp.editPost && wp.editPost.PluginSidebar );
	const PluginSidebarMoreMenuItem = editor.PluginSidebarMoreMenuItem || ( wp.editPost && wp.editPost.PluginSidebarMoreMenuItem );
	const { TextControl, TextareaControl, ToggleControl, Button, Spinner, BaseControl, PanelBody, TabPanel } = wp.components;
	const { MediaUpload, MediaUploadCheck } = wp.blockEditor;

	if ( ! PluginSidebar ) {
		return;
	}

	// Identifier of the sidebar: plugin name / sidebar name.
	const SIDEBAR = 'eo-seo/sidebar';
	// ?eo-seo=open (admin bar) or ?eo-seo=google (dashboard, Google opportunities): read before the address is cleaned.
	const DEEP_LINK = new URL( window.location.href ).searchParams.get( 'eo-seo' );
	// EO SEO metabox (admin/class-metabox.php): its box, its container, and its panel in the preferences.
	const ZONE_BOX = 'eo-seo';
	const ZONE = 'eo-seo-zone';
	const PANEL = 'meta-box-eo-seo';

	/**
	 * Where the panel is: "bottom" (the EO SEO metabox is on), "side" (turned off), or "none"
	 * when there is no metabox (the sidebar only).
	 *
	 * @param {Function} select Registry select.
	 * @return {string} Place.
	 */
	function currentPlace( select ) {
		const editPost = select( 'core/edit-post' );
		const boxes = editPost && editPost.getMetaBoxesPerLocation ? editPost.getMetaBoxesPerLocation( 'normal' ) || [] : [];
		if ( ! boxes.some( ( box ) => ZONE_BOX === box.id ) ) {
			return 'none';
		}

		return select( 'core/editor' ).isEditorPanelEnabled( PANEL ) ? 'bottom' : 'side';
	}
	const GROUPS = {
		main: [ 'title', 'description', 'focus_keyword' ],
		advanced: [ 'noindex', 'canonical' ],
		social: [ 'og_title', 'og_description', 'og_image_id' ],
	};
	// Families of the checks, in their order: Google recommendations, good practices, readability, advice.
	const FAMILIES = Object.entries( config.families || {} );

	/**
	 * Coloured badge of a level.
	 *
	 * @param {Object} props       Props.
	 * @param {string} props.level problem, improve, good, noindex or unknown.
	 * @param {string} props.size  "small" or "large".
	 */
	function Badge( { level, size } ) {
		return el( 'span', {
			className: 'eo-seo-badge eo-seo-badge--' + ( level || 'unknown' ) + ( 'large' === size ? ' eo-seo-badge--large' : '' ),
			'aria-hidden': true,
		} );
	}

	/**
	 * Character counter under a field. It measures only what is typed: an empty field
	 * says that the text comes from the template instead.
	 *
	 * @param {Object} props             Props.
	 * @param {string} props.value       Text typed.
	 * @param {string} props.placeholder Text given by the template when the field is empty.
	 * @param {Object} props.field       Field definition.
	 */
	function Counter( { value, placeholder, field } ) {
		if ( ! field.max ) {
			return null;
		}
		if ( ! value ) {
			return el(
				'div',
				{ className: 'eo-seo-meter eo-seo-meter--auto' },
				el( 'span', { className: 'eo-seo-meter__bar' }, el( 'span', { style: { width: 0 } } ) ),
				el(
					'span',
					{ className: 'eo-seo-meter__text' },
					placeholder
						? __( 'Empty: the template writes it automatically (grey text). Write your own.', 'eo-seo' )
						: __( 'Empty.', 'eo-seo' )
				)
			);
		}
		const length = value.length;
		const ratio = Math.min( 1, length / field.max );
		const state = length < field.min || length > field.max ? 'bad' : 'good';
		return el(
			'div',
			{ className: 'eo-seo-meter eo-seo-meter--' + state },
			el( 'span', { className: 'eo-seo-meter__bar' }, el( 'span', { style: { width: ratio * 100 + '%' } } ) ),
			el(
				'span',
				{ className: 'eo-seo-meter__text' },
				sprintf(
					/* translators: 1: number of characters, 2: minimum, 3: maximum. */
					__( '%1$d characters (recommended: %2$d to %3$d)', 'eo-seo' ),
					length,
					field.min,
					field.max
				)
			)
		);
	}

	/**
	 * One SEO field.
	 *
	 * @param {Object}   props             Props.
	 * @param {string}   props.name        Field name.
	 * @param {Object}   props.field       Field definition.
	 * @param {*}        props.value       Value.
	 * @param {Function} props.onChange    Change handler.
	 * @param {string}   props.placeholder Placeholder (value given by the template).
	 */
	function Field( { name, field, value, onChange, placeholder } ) {
		const common = {
			label: field.label,
			help: field.help,
			__nextHasNoMarginBottom: true,
		};

		if ( 'checkbox' === field.input ) {
			// A positive switch ("Show to search engines") over a negative value (noindex): reversed.
			const toggle = field.switch
				? { ...common, label: field.switch.label, help: field.switch.help, checked: ! value, onChange: ( checked ) => onChange( ! checked ) }
				: { ...common, checked: !! value, onChange };
			return el( 'div', { className: 'eo-seo-editor-field' }, el( ToggleControl, toggle ) );
		}

		if ( 'image' === field.input ) {
			return el(
				'div',
				{ className: 'eo-seo-editor-field' },
				el(
					BaseControl,
					{ ...common, id: 'eo-seo-' + name },
					el(
						MediaUploadCheck,
						null,
						el( MediaUpload, {
							allowedTypes: [ 'image' ],
							value,
							onSelect: ( media ) => onChange( media.id ),
							render: ( { open } ) =>
								el(
									'div',
									{ className: 'eo-seo-editor-media' },
									el( Button, { variant: 'secondary', onClick: open }, value ? __( 'Replace the image', 'eo-seo' ) : __( 'Choose an image', 'eo-seo' ) ),
									value ? el( Button, { variant: 'link', isDestructive: true, onClick: () => onChange( 0 ) }, __( 'Remove', 'eo-seo' ) ) : null
								),
						} )
					)
				)
			);
		}

		const text = {
			...common,
			value: value || '',
			placeholder: placeholder || '',
			onChange,
		};
		return el(
			'div',
			{ className: 'eo-seo-editor-field' },
			'textarea' === field.input
				? el( TextareaControl, { ...text, rows: 3 } )
				: el( TextControl, { ...text, type: 'url' === field.input ? 'url' : 'text', __next40pxDefaultSize: true } ),
			el( Counter, { value, placeholder, field } )
		);
	}

	/**
	 * Google result preview.
	 *
	 * @param {Object} props         Props.
	 * @param {Object} props.preview Resolved title, description and address.
	 */
	function Preview( { preview } ) {
		return el(
			'div',
			{ className: 'eo-seo-serp', 'aria-label': __( 'Search result preview', 'eo-seo' ) },
			el( 'span', { className: 'eo-seo-serp__url' }, preview.url ),
			el( 'span', { className: 'eo-seo-serp__title' }, preview.title ),
			el( 'span', { className: 'eo-seo-serp__description' }, preview.description )
		);
	}

	/**
	 * Indicator at the top of the sidebar.
	 *
	 * @param {Object} props        Props.
	 * @param {Object} props.result Analysis, or null while loading.
	 */
	function Summary( { result } ) {
		if ( ! result ) {
			return el( 'div', { className: 'eo-seo-summary' }, el( Spinner ) );
		}
		return el(
			'div',
			{ className: 'eo-seo-summary eo-seo-summary--' + result.level },
			el( Badge, { level: result.level, size: 'large' } ),
			el(
				'div',
				null,
				el( 'strong', { className: 'eo-seo-summary__level' }, config.levels[ result.level ] ),
				'noindex' === result.level
					? el( 'span', { className: 'eo-seo-summary__points' }, __( 'Hidden from search engines: nothing to check.', 'eo-seo' ) )
					: el(
						'span',
						{ className: 'eo-seo-summary__points' },
						sprintf(
							/* translators: 1: number of checks passed, 2: number of checks. */
							__( '%1$d/%2$d points OK', 'eo-seo' ),
							result.passed,
							result.total
						)
					)
			)
		);
	}

	/**
	 * Checks to fix, grouped by family (Google recommendations first; advice does not count in the
	 * points); passed checks are folded.
	 *
	 * @param {Object} props        Props.
	 * @param {Object} props.result Analysis.
	 */
	function Checks( { result } ) {
		const failed = result.checks.filter( ( check ) => ! check.passed );
		const passed = result.checks.filter( ( check ) => check.passed );
		const item = ( check ) =>
			el(
				'li',
				{ key: check.id, className: 'eo-seo-check eo-seo-check--' + ( check.passed ? 'ok' : check.severity ) },
				el( 'strong', null, check.label ),
				el( 'span', null, check.message )
			);

		return el(
			Fragment,
			null,
			FAMILIES.map( ( [ family, label ] ) => {
				const list = failed.filter( ( check ) => check.family === family );
				return list.length
					? el( 'div', { key: family, className: 'eo-seo-checks-group eo-seo-checks-group--' + family }, el( 'h3', null, label ), el( 'ul', { className: 'eo-seo-checks' }, list.map( item ) ) )
					: null;
			} ),
			passed.length
				? el(
					'details',
					{ className: 'eo-seo-checks-group eo-seo-checks-group--ok' },
					el(
						'summary',
						null,
						sprintf(
							/* translators: %d: number of checks. */
							_n( '%d point OK', '%d points OK', passed.length, 'eo-seo' ),
							passed.length
						)
					),
					el( 'ul', { className: 'eo-seo-checks' }, passed.map( item ) )
				)
				: null
		);
	}

	/**
	 * Formats a number for the locale of the admin.
	 *
	 * @param {number} value    Number.
	 * @param {number} decimals Decimals.
	 * @return {string} Formatted number.
	 */
	function formatNumber( value, decimals = 0 ) {
		return new Intl.NumberFormat( config.locale || undefined, { minimumFractionDigits: decimals, maximumFractionDigits: decimals } ).format( value );
	}

	/**
	 * Formats a date (Y-m-d) for the locale of the admin.
	 *
	 * @param {string} day Date.
	 * @return {string} Formatted date.
	 */
	function formatDay( day ) {
		return new Intl.DateTimeFormat( config.locale || undefined, { day: 'numeric', month: 'long', timeZone: 'UTC' } ).format( new Date( day + 'T00:00:00Z' ) );
	}

	/**
	 * Change against the period before, as a small coloured text with a tooltip (both values).
	 *
	 * @param {Object}  props          Props.
	 * @param {number}  props.current  Value of the period.
	 * @param {number}  props.previous Value of the period before.
	 * @param {string}  props.label    Name of the figure.
	 * @param {boolean} props.lowerIsBetter Whether a lower value is better (position).
	 */
	function Delta( { current, previous, label, lowerIsBetter } ) {
		const id = useInstanceId( Delta, 'eo-seo-gsc-tip' );
		if ( ! previous || ( lowerIsBetter && ! current ) ) {
			return null;
		}
		const change = lowerIsBetter ? previous - current : ( current - previous ) / previous;
		const stable = Math.abs( change ) < ( lowerIsBetter ? 0.1 : 0.01 );
		const size = lowerIsBetter ? formatNumber( Math.abs( change ), 1 ) : formatNumber( Math.abs( change ) * 100 ) + ' %';
		const figure = ( name, value ) =>
			el( 'span', { className: 'eo-seo-gsc__tip-figure' }, el( 'span', null, name ), ' ', el( 'strong', null, formatNumber( value, lowerIsBetter ? 1 : 0 ) ) );
		return el(
			'span',
			{ className: 'eo-seo-gsc__change', tabIndex: 0, 'aria-describedby': id },
			stable
				? el( 'span', { className: 'eo-seo-gsc__delta' }, __( 'stable', 'eo-seo' ) )
				: el( 'span', { className: 'eo-seo-gsc__delta eo-seo-gsc__delta--' + ( change > 0 ? 'up' : 'down' ) }, ( change > 0 ? '▲ ' : '▼ ' ) + size ),
			el(
				'span',
				{ className: 'eo-seo-gsc__tip', role: 'tooltip', id },
				el( 'span', { className: 'eo-seo-gsc__tip-title' }, label ),
				figure( __( 'Last 28 days', 'eo-seo' ), current ),
				figure( __( '28 days before', 'eo-seo' ), previous ),
				lowerIsBetter ? el( 'span', { className: 'eo-seo-gsc__tip-hint' }, __( 'Position 1 is the top of Google: a lower number is better.', 'eo-seo' ) ) : null
			)
		);
	}

	/**
	 * Tile: a figure, its label and its change.
	 *
	 * @param {string}  label Label.
	 * @param {string}  value Value.
	 * @param {?Object} delta Change (element).
	 */
	function tile( label, value, delta ) {
		return el( 'div', { className: 'eo-seo-gsc__tile' }, el( 'span', { className: 'eo-seo-gsc__label' }, label ), el( 'strong', null, value ), delta );
	}

	/**
	 * Suggestions drawn from the Google figures.
	 *
	 * @param {Array} insights Suggestions.
	 */
	function suggestions( insights ) {
		return insights.length
			? el(
				'div',
				{ className: 'eo-seo-checks-group' },
				el( 'h3', null, __( 'Suggestions', 'eo-seo' ) ),
				el(
					'ul',
					{ className: 'eo-seo-checks' },
					insights.map( ( item, index ) =>
						el( 'li', { key: item.id + index, className: 'eo-seo-check eo-seo-check--' + ( 'good' === item.level ? 'ok' : item.level ) }, el( 'span', null, item.message ) )
					)
				)
			)
			: null;
	}

	/**
	 * Duration of a visit.
	 *
	 * @param {number} value Seconds.
	 * @return {string} Text.
	 */
	function formatDuration( value ) {
		const seconds = Math.round( value );
		return seconds < 60
			/* translators: %d: seconds. */
			? sprintf( __( '%d s', 'eo-seo' ), seconds )
			/* translators: 1: minutes, 2: seconds. */
			: sprintf( __( '%1$d min %2$02d s', 'eo-seo' ), Math.floor( seconds / 60 ), seconds % 60 );
	}

	/**
	 * What the visitors from the search engines do on the page (Analytics, through Site Kit).
	 *
	 * @param {Object} props        Props.
	 * @param {Object} props.visits Figures.
	 */
	function Visits( { visits } ) {
		return el(
			'div',
			{ className: 'eo-seo-gsc__visits' },
			el( 'h3', null, __( 'Once on the page (Google Analytics)', 'eo-seo' ) ),
			visits.sessions || visits.previous
				? el(
					'div',
					{ className: 'eo-seo-gsc__tiles' },
					tile( __( 'Visits', 'eo-seo' ), formatNumber( visits.sessions ), el( Delta, { label: __( 'Visits', 'eo-seo' ), current: visits.sessions, previous: visits.previous } ) ),
					tile( __( 'Engaged visits', 'eo-seo' ), visits.sessions ? formatNumber( visits.engagement * 100 ) + ' %' : '–', null ),
					tile( __( 'Average duration', 'eo-seo' ), visits.sessions ? formatDuration( visits.duration ) : '–', null ),
					tile( __( 'Key events', 'eo-seo' ), formatNumber( visits.key_events ), null )
				)
				: el( 'p', null, __( 'No visit from the search engines started on this page over the period.', 'eo-seo' ) )
		);
	}

	/**
	 * Search Console figures of the content: totals, focus keyphrase, suggestions, searches and
	 * other pages of the site on the same searches. Read from the copy kept by EO SEO.
	 *
	 * @param {Object} props           Props.
	 * @param {number} props.postId    Content.
	 * @param {string} props.keyphrase Focus keyphrase being typed.
	 */
	function GoogleStats( { postId, keyphrase } ) {
		const [ data, setData ] = useState( null );
		const [ failed, setFailed ] = useState( false );
		const [ updates, setUpdates ] = useState( 0 );

		// Analytics figures older than a day: updated in the background, then read again.
		const refresh = !! ( data && data.refresh );
		useEffect( () => {
			if ( refresh && ! updates ) {
				wp.apiFetch( { path: '/eo-seo/v1/analytics/refresh', method: 'POST' } )
					.then( ( answer ) => answer.updated && setUpdates( 1 ) )
					.catch( () => {} );
			}
		}, [ refresh, updates ] );

		useEffect( () => {
			const timer = setTimeout( () => {
				wp.apiFetch( { path: wp.url.addQueryArgs( config.googleRoute + postId, { keyphrase: keyphrase || '' } ) } )
					.then( ( answer ) => {
						setData( answer );
						setFailed( false );
					} )
					.catch( () => setFailed( true ) );
			}, data ? 800 : 0 );
			return () => clearTimeout( timer );
		}, [ postId, keyphrase, updates ] ); // eslint-disable-line react-hooks/exhaustive-deps

		if ( failed ) {
			return el( 'p', { className: 'eo-seo-gsc__empty' }, __( 'The Search Console figures could not be loaded.', 'eo-seo' ) );
		}
		if ( ! data ) {
			return el( Spinner );
		}
		// Without the Search Console figures, those of Analytics are still shown.
		const visits = data.analytics ? el( Visits, { visits: data.analytics } ) : null;
		const alone = ( message ) => ( visits ? el( 'div', { className: 'eo-seo-gsc' }, message, visits, suggestions( data.insights ) ) : message );

		if ( ! data.connected ) {
			return alone( el(
				'div',
				{ className: 'eo-seo-gsc__empty' },
				el( 'p', null, __( 'Connect the site to Google Search Console to see here the searches that show this page, its clicks and its position.', 'eo-seo' ) ),
				data.settings_url
					? el( Button, { variant: 'secondary', href: data.settings_url }, __( 'Connect Search Console', 'eo-seo' ) )
					: el( 'p', null, __( 'Ask an administrator of the site to connect it.', 'eo-seo' ) )
			) );
		}
		if ( ! data.stats ) {
			return alone( el( 'p', { className: 'eo-seo-gsc__empty' }, __( 'The Search Console figures are being copied: come back in a few minutes.', 'eo-seo' ) ) );
		}
		if ( ! data.published ) {
			return el( 'p', { className: 'eo-seo-gsc__empty' }, __( 'Google shows only published pages: the figures appear once the page is online.', 'eo-seo' ) );
		}

		const { stats, insights } = data;
		const { current, previous } = stats;
		const target = stats.keyphrase;

		return el(
			'div',
			{ className: 'eo-seo-gsc' },
			el(
				'p',
				{ className: 'eo-seo-gsc__period' },
				sprintf(
					/* translators: 1: start date, 2: end date. */
					__( 'Google search, from %1$s to %2$s', 'eo-seo' ),
					formatDay( stats.start ),
					formatDay( stats.end )
				)
			),
			el(
				'div',
				{ className: 'eo-seo-gsc__tiles' },
				tile( __( 'Clicks', 'eo-seo' ), formatNumber( current.clicks ), el( Delta, { label: __( 'Clicks', 'eo-seo' ), current: current.clicks, previous: previous.clicks } ) ),
				tile( __( 'Impressions', 'eo-seo' ), formatNumber( current.impressions ), el( Delta, { label: __( 'Impressions', 'eo-seo' ), current: current.impressions, previous: previous.impressions } ) ),
				tile( __( 'Click-through rate', 'eo-seo' ), current.impressions ? formatNumber( current.ctr * 100, 1 ) + ' %' : '–', null ),
				tile( __( 'Average position', 'eo-seo' ), current.position ? formatNumber( current.position, 1 ) : '–', el( Delta, { label: __( 'Average position', 'eo-seo' ), current: current.position, previous: previous.position, lowerIsBetter: true } ) )
			),
			visits,
			target
				? el(
					'div',
					{ className: 'eo-seo-gsc__target' },
					el( 'h3', null, __( 'Focus keyphrase', 'eo-seo' ) ),
					target.stats
						? el(
							'p',
							null,
							sprintf(
								/* translators: 1: focus keyphrase, 2: average position, 3: clicks, 4: impressions. */
								__( '"%1$s": position %2$s, %3$s clicks, %4$s impressions.', 'eo-seo' ),
								target.query,
								formatNumber( target.stats.position, 1 ),
								formatNumber( target.stats.clicks ),
								formatNumber( target.stats.impressions )
							)
						)
						: el(
							'p',
							null,
							sprintf(
								/* translators: %s: focus keyphrase. */
								__( '"%s": Google does not show this page on this search over the period.', 'eo-seo' ),
								target.query
							)
						)
				)
				: null,
			suggestions( insights ),
			stats.queries.length
				? el(
					'div',
					{ className: 'eo-seo-gsc__queries' },
					el(
						'h3',
						null,
						sprintf(
							/* translators: %d: number of searches. */
							_n( 'Search that shows the page', 'Searches that show the page (%d)', stats.query_count, 'eo-seo' ),
							stats.query_count
						)
					),
					el(
						'table',
						null,
						el(
							'thead',
							null,
							el(
								'tr',
								null,
								el( 'th', { scope: 'col' }, __( 'Search', 'eo-seo' ) ),
								el( 'th', { scope: 'col' }, __( 'Clicks', 'eo-seo' ) ),
								el( 'th', { scope: 'col' }, __( 'Impressions', 'eo-seo' ) ),
								el( 'th', { scope: 'col' }, __( 'Position', 'eo-seo' ) )
							)
						),
						el(
							'tbody',
							null,
							stats.queries.map( ( query ) =>
								el(
									'tr',
									{ key: query.query },
									el( 'td', null, query.query ),
									el( 'td', null, formatNumber( query.clicks ) ),
									el( 'td', null, formatNumber( query.impressions ) ),
									el( 'td', null, formatNumber( query.position, 1 ) )
								)
							)
						)
					)
				)
				: null,
			stats.competitors.length
				? el(
					'div',
					{ className: 'eo-seo-gsc__competitors' },
					el( 'h3', null, __( 'Other pages of the site on the same searches', 'eo-seo' ) ),
					el(
						'ul',
						null,
						stats.competitors.map( ( competitor ) =>
							el(
								'li',
								{ key: competitor.query },
								el( 'strong', null, competitor.query ),
								' : ',
								competitor.pages.map( ( page, index ) =>
									el(
										Fragment,
										{ key: page.url },
										index ? ', ' : null,
										el( 'a', { href: page.edit || page.url, target: page.edit ? undefined : '_blank', rel: page.edit ? undefined : 'noopener noreferrer' }, page.title || page.url ),
										' (' +
											sprintf(
												/* translators: %s: average position. */
												__( 'position %s', 'eo-seo' ),
												formatNumber( page.position, 1 )
											) +
											')'
									)
								)
							)
						)
					)
				)
				: null
		);
	}

	/**
	 * Icon of a place of the EO SEO panel: a window with its bottom or right part filled.
	 *
	 * @param {string} place "bottom" or "side".
	 */
	function placeIcon( place ) {
		return el(
			'svg',
			{ xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24', width: 24, height: 24, 'aria-hidden': true, focusable: false },
			el( 'path', {
				d: 'M18 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Zm.5 14a.5.5 0 0 1-.5.5H6a.5.5 0 0 1-.5-.5V6a.5.5 0 0 1 .5-.5h12a.5.5 0 0 1 .5.5v12Z',
			} ),
			'bottom' === place ? el( 'path', { d: 'M5.5 14h13v4.5h-13z' } ) : el( 'path', { d: 'M14 5.5h4.5v13H14z' } )
		);
	}

	/**
	 * Button that moves the EO SEO panel to the other place.
	 *
	 * @param {Object}   props         Props.
	 * @param {string}   props.to      "bottom" or "side".
	 * @param {Function} props.onClick Click handler.
	 */
	function PlaceButton( { to, onClick } ) {
		return el( Button, {
			className: 'eo-seo-place',
			icon: placeIcon( to ),
			label: 'bottom' === to ? __( 'Show below the content', 'eo-seo' ) : __( 'Show in the sidebar', 'eo-seo' ),
			showTooltip: true,
			size: 'compact',
			onClick,
		} );
	}

	/**
	 * Zone below the content: the same panel as the sidebar, in tabs.
	 *
	 * @param {Object}   props          Props.
	 * @param {Object}   props.result   Analysis, or null while loading.
	 * @param {Function} props.fieldsOf Fields of a group.
	 * @param {Function} props.onMove   Moves the panel to the sidebar.
	 * @param {Object}   props.google   Search Console figures (element).
	 */
	function Zone( { result, fieldsOf, onMove, google } ) {
		const failed = result ? result.checks.filter( ( check ) => ! check.passed ).length : 0;
		const tabs = [
			{ name: 'search', title: __( 'Search engines', 'eo-seo' ) },
			{
				name: 'checks',
				title: failed
					? sprintf(
						/* translators: %d: number of points to fix. */
						__( 'Checks (%d)', 'eo-seo' ),
						failed
					)
					: __( 'Checks', 'eo-seo' ),
			},
			{ name: 'google', title: __( 'Google', 'eo-seo' ) },
			{ name: 'social', title: __( 'Social sharing', 'eo-seo' ) },
			{ name: 'advanced', title: __( 'Advanced', 'eo-seo' ) },
		];

		return el(
			'div',
			{ className: 'eo-seo-zone' },
			el( 'div', { className: 'eo-seo-zone__head' }, el( Summary, { result } ), el( PlaceButton, { to: 'side', onClick: onMove } ) ),
			el( TabPanel, { className: 'eo-seo-zone__tabs', tabs, initialTabName: 'google' === DEEP_LINK && google ? 'google' : undefined }, ( tab ) => {
				switch ( tab.name ) {
					case 'search':
						return el(
							'div',
							{ className: 'eo-seo-zone__columns' },
							el( 'div', null, fieldsOf( GROUPS.main ) ),
							el( 'div', null, result ? el( Preview, { preview: result.preview } ) : el( Spinner ) )
						);
					case 'checks':
						return el( 'div', { className: 'eo-seo-zone__checks' }, result ? el( Checks, { result } ) : el( Spinner ) );
					case 'google':
						return el( 'div', { className: 'eo-seo-zone__google' }, google );
					case 'social':
						return el( 'div', { className: 'eo-seo-zone__fields' }, fieldsOf( GROUPS.social ) );
					default:
						return el( 'div', { className: 'eo-seo-zone__fields' }, fieldsOf( GROUPS.advanced ) );
				}
			} )
		);
	}

	/**
	 * Opens the pane of the metaboxes (closed by default in WordPress) and the EO SEO box, and
	 * brings it into view.
	 */
	function revealZone() {
		wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'metaBoxesMainIsOpen', true );
		// The pane is drawn on the next frame.
		setTimeout( () => {
			const box = document.getElementById( ZONE_BOX );
			if ( ! box ) {
				return;
			}
			box.classList.remove( 'closed' );
			box.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			const first = box.querySelector( '.eo-seo-zone input, .eo-seo-zone textarea' );
			if ( first ) {
				first.focus( { preventScroll: true } );
			}
		}, 100 );
	}

	/**
	 * The plugin: badge in the top bar, sidebar, and zone below the content.
	 */
	function EoSeo() {
		const { postId, title, slug, content, excerpt, meta } = useSelect( ( select ) => {
			const store = select( 'core/editor' );
			return {
				postId: store.getCurrentPostId(),
				title: store.getEditedPostAttribute( 'title' ),
				slug: store.getEditedPostSlug ? store.getEditedPostSlug() : store.getEditedPostAttribute( 'slug' ),
				content: store.getEditedPostContent(),
				excerpt: store.getEditedPostAttribute( 'excerpt' ),
				meta: store.getEditedPostAttribute( 'meta' ) || {},
			};
		}, [] );
		const place = useSelect( currentPlace, [] );
		const area = useSelect( ( select ) => select( 'core/interface' ).getActiveComplementaryArea( 'core' ), [] );
		const { editPost, toggleEditorPanelEnabled } = useDispatch( 'core/editor' );
		const { enableComplementaryArea, disableComplementaryArea } = useDispatch( 'core/interface' );
		const [ result, setResult ] = useState( null );
		const [ zone, setZone ] = useState( () => document.getElementById( ZONE ) );
		const previousArea = useRef( null );

		const values = {};
		Object.keys( config.fields ).forEach( ( name ) => {
			values[ name ] = meta[ config.fields[ name ].meta ];
		} );
		const valuesKey = JSON.stringify( values );

		useEffect( () => {
			const timer = setTimeout( () => {
				wp.apiFetch( {
					path: config.route + postId,
					method: 'POST',
					data: { title, slug, content, excerpt, fields: values },
				} )
					.then( setResult )
					.catch( () => setResult( null ) );
			}, 800 );
			return () => clearTimeout( timer );
		}, [ postId, title, slug, content, excerpt, valuesKey ] ); // eslint-disable-line react-hooks/exhaustive-deps

		// The container of the zone is printed by the server with the metaboxes.
		useEffect( () => {
			if ( ! zone ) {
				setZone( document.getElementById( ZONE ) );
			}
		}, [ zone ] );

		// WordPress folds the pane of the metaboxes by default: unfolded once, for the people who
		// never chose (the preference is unset), so that the zone is seen. Their choice wins after.
		useEffect( () => {
			const preferences = wp.data.select( 'core/preferences' );
			if ( 'bottom' === place && undefined === preferences.get( 'core/edit-post', 'metaBoxesMainIsOpen' ) ) {
				wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'metaBoxesMainIsOpen', true );
			}
		}, [ place ] );

		// Placed below the content, the badge of the top bar brings the zone into view instead of
		// opening the sidebar, and the sidebar shown before (Page, Block…) stays.
		useEffect( () => {
			if ( SIDEBAR !== area ) {
				previousArea.current = area;
				return;
			}
			if ( 'bottom' === place ) {
				if ( previousArea.current ) {
					enableComplementaryArea( 'core', previousArea.current );
				} else {
					disableComplementaryArea( 'core' );
				}
				revealZone();
			}
		}, [ area, place ] ); // eslint-disable-line react-hooks/exhaustive-deps

		// Moving the panel: the EO SEO metabox is turned on or off (Preferences › Panels).
		const moveTo = ( to ) => {
			toggleEditorPanelEnabled( PANEL );
			if ( 'side' === to ) {
				enableComplementaryArea( 'core', SIDEBAR );
				wp.a11y?.speak( __( 'EO SEO is now in the sidebar.', 'eo-seo' ) );
			} else {
				wp.a11y?.speak( __( 'EO SEO is now below the content.', 'eo-seo' ) );
			}
		};

		// Before the first analysis, the badge shows the level stored at the last save.
		const level = result ? result.level : meta._eo_seo_status || 'unknown';
		const set = ( name ) => ( value ) => editPost( { meta: { [ config.fields[ name ].meta ]: value } } );
		const placeholders = result ? { title: result.preview.title, description: result.preview.description } : {};
		const fieldsOf = ( names ) =>
			names
				.filter( ( name ) => config.fields[ name ] )
				.map( ( name ) =>
					el( Field, {
						key: name,
						name,
						field: config.fields[ name ],
						value: values[ name ],
						onChange: set( name ),
						placeholder: placeholders[ name ],
					} )
				);

		const google = config.googleRoute ? el( GoogleStats, { postId, keyphrase: values.focus_keyword || '' } ) : null;
		const icon = el( 'span', { className: 'eo-seo-toolbar-icon' }, el( Badge, { level } ) );
		const label = sprintf(
			/* translators: %s: SEO level (Good, Needs improvement…). */
			__( 'EO SEO: %s', 'eo-seo' ),
			config.levels[ level ] || __( 'Not analyzed yet', 'eo-seo' )
		);

		return el(
			Fragment,
			null,
			PluginSidebarMoreMenuItem ? el( PluginSidebarMoreMenuItem, { target: 'sidebar', icon }, __( 'EO SEO', 'eo-seo' ) ) : null,
			el(
				PluginSidebar,
				{ name: 'sidebar', title: label, icon, className: 'eo-seo-sidebar' },
				el(
					'div',
					{ className: 'eo-seo-sidebar__head' },
					el(
						'div',
						{ className: 'eo-seo-sidebar__top' },
						el( Summary, { result } ),
						'none' !== place ? el( PlaceButton, { to: 'bottom', onClick: () => moveTo( 'bottom' ) } ) : null
					),
					result ? el( Preview, { preview: result.preview } ) : null
				),
				el( PanelBody, { title: __( 'Search engines', 'eo-seo' ), initialOpen: true }, fieldsOf( GROUPS.main ) ),
				el( PanelBody, { title: __( 'Checks', 'eo-seo' ), initialOpen: true }, result ? el( Checks, { result } ) : el( Spinner ) ),
				el( PanelBody, { title: __( 'Google', 'eo-seo' ), initialOpen: 'google' === DEEP_LINK }, google ),
				el( PanelBody, { title: __( 'Social sharing', 'eo-seo' ), initialOpen: false }, fieldsOf( GROUPS.social ) ),
				el( PanelBody, { title: __( 'Advanced', 'eo-seo' ), initialOpen: false }, fieldsOf( GROUPS.advanced ) )
			),
			zone && 'bottom' === place ? createPortal( el( Zone, { result, fieldsOf, google, onMove: () => moveTo( 'side' ) } ), zone ) : null
		);
	}

	// A plugin sidebar is pinned in the top bar by default: the badge sits next to the Settings button.
	wp.plugins.registerPlugin( 'eo-seo', { render: EoSeo } );

	/**
	 * "Edit the SEO" from the admin bar of the site (?eo-seo=open), or "Open" from the Google opportunities of the dashboard (?eo-seo=google, Google tab): shows the EO SEO panel where
	 * the person keeps it.
	 *
	 * Run once when the script loads, outside the component: the editor mounts the plugins more
	 * than once while it starts. It also opens its default sidebar (Document) while starting:
	 * the EO SEO sidebar replaces it once the editor is ready.
	 */
	( function openFromAdminBar() {
		const url = new URL( window.location.href );
		if ( 'open' !== DEEP_LINK && 'google' !== DEEP_LINK ) {
			return;
		}

		// Not again when the page is reloaded.
		url.searchParams.delete( 'eo-seo' );
		window.history.replaceState( window.history.state, '', url.toString() );

		let tries = 0;
		let opened = 0;
		const timer = setInterval( () => {
			const editor = wp.data.select( 'core/editor' );
			const ui = wp.data.select( 'core/interface' );
			if ( ++tries > 40 ) {
				clearInterval( timer ); // 10 seconds: give up.
				return;
			}
			if ( ! ui || ! editor || ! editor.getCurrentPostId() ) {
				return; // Editor not started yet.
			}
			if ( 'bottom' === currentPlace( wp.data.select ) ) {
				clearInterval( timer );
				revealZone();
				return;
			}
			if ( SIDEBAR === ui.getActiveComplementaryArea( 'core' ) ) {
				// Kept for a second: the editor has finished starting.
				if ( ++opened >= 4 ) {
					clearInterval( timer );
				}
				return;
			}
			opened = 0;
			wp.data.dispatch( 'core/interface' ).enableComplementaryArea( 'core', SIDEBAR );
		}, 250 );
	} )();
} )( window.wp, window.eoSeoEditor );
