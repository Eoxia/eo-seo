<?php
/**
 * Settings of the plugin (one option, eo_seo_settings).
 *
 * @package EoSeo
 */

namespace EoSeo;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, sanitizes and registers the settings.
 */
final class Settings {

	public const OPTION = 'eo_seo_settings';

	/**
	 * Settings tabs and the keys each one saves.
	 */
	public const TABS = array(
		'appearance' => array( 'separator', 'templates' ),
		'indexing'   => array( 'index', 'noindex_search', 'noindex_date', 'author_archives', 'hide_noindex', 'robots_rules', 'cleanup' ),
		'identity'   => array( 'identity' ),
		'social'     => array( 'default_og_image', 'x_username', 'profiles', 'same_as' ),
		'webmaster'  => array( 'verification', 'google_alert' ),
		'report'     => array( 'report' ),
		'tools'      => array( 'not_found_retention', 'gsc_retention', 'delete_data' ),
	);

	/**
	 * Allowed title separators.
	 */
	public const SEPARATORS = array( '-', '–', '—', '|', '·', '•', '/', '»' );

	/**
	 * Days of the opening hours, as schema.org names them (lower case).
	 */
	public const DAYS = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );

	/**
	 * Most time ranges kept for one day.
	 */
	public const MAX_RANGES = 4;

	/**
	 * Settings merged with the defaults, cached for the request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'update_option_' . self::OPTION, array( self::class, 'flush' ) );
		add_action( 'add_option_' . self::OPTION, array( self::class, 'flush' ) );
		// The defaults depend on the registered post types and taxonomies.
		add_action( 'registered_post_type', array( self::class, 'flush' ) );
		add_action( 'registered_taxonomy', array( self::class, 'flush' ) );
	}

	/**
	 * Registers the option.
	 */
	public static function register(): void {
		register_setting(
			'eo_seo',
			self::OPTION,
			array(
				'type'              => 'object',
				'description'       => __( 'EO SEO settings.', 'eo-seo' ),
				'sanitize_callback' => array( self::class, 'sanitize_input' ),
				'show_in_rest'      => false,
				'default'           => array(),
			)
		);
	}

	/**
	 * Empties the request cache.
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Post types EO SEO handles (public, with an admin interface).
	 *
	 * @return \WP_Post_Type[] Keyed by name.
	 */
	public static function post_types(): array {
		// Every public post type with an admin screen: pages, posts and the custom post types (products, events…).
		$types = get_post_types(
			array(
				'public'  => true,
				'show_ui' => true,
			),
			'objects'
		);
		unset( $types['attachment'] );

		/**
		 * Filters the post types handled by EO SEO (fields, indicator, sitemap, settings).
		 *
		 * @param \WP_Post_Type[] $types Post types keyed by name.
		 */
		return array_filter( (array) apply_filters( 'eo_seo_post_types', $types ), static fn( $type ) => $type instanceof \WP_Post_Type );
	}

	/**
	 * Taxonomies EO SEO handles.
	 *
	 * @return \WP_Taxonomy[] Keyed by name.
	 */
	public static function taxonomies(): array {
		$taxonomies = get_taxonomies(
			array(
				'public'  => true,
				'show_ui' => true,
			),
			'objects'
		);
		unset( $taxonomies['post_format'] );

		/**
		 * Filters the taxonomies handled by EO SEO (fields, indicator, sitemap, settings).
		 *
		 * @param \WP_Taxonomy[] $taxonomies Taxonomies keyed by name.
		 */
		return array_filter( (array) apply_filters( 'eo_seo_taxonomies', $taxonomies ), static fn( $taxonomy ) => $taxonomy instanceof \WP_Taxonomy );
	}

	/**
	 * Social networks of the accounts of the site (sameAs of the structured data).
	 * X has its own field (x_username), also used by the X card.
	 *
	 * @return array<string, array{label: string, placeholder: string}>
	 */
	public static function networks(): array {
		return array(
			'facebook'  => array(
				'label'       => 'Facebook',
				'placeholder' => 'https://www.facebook.com/…',
			),
			'instagram' => array(
				'label'       => 'Instagram',
				'placeholder' => 'https://www.instagram.com/…',
			),
			'linkedin'  => array(
				'label'       => 'LinkedIn',
				'placeholder' => 'https://www.linkedin.com/company/…',
			),
			'youtube'   => array(
				'label'       => 'YouTube',
				'placeholder' => 'https://www.youtube.com/@…',
			),
			'tiktok'    => array(
				'label'       => 'TikTok',
				'placeholder' => 'https://www.tiktok.com/@…',
			),
			'pinterest' => array(
				'label'       => 'Pinterest',
				'placeholder' => 'https://www.pinterest.com/…',
			),
		);
	}

	/**
	 * Site verification tools, most used first: label, name of the meta tag printed on the
	 * home page, page of the tool where the code is given, and what the tool is for.
	 *
	 * @return array<string, array{label: string, meta: string, url: string, tool: string, purpose: string}>
	 */
	public static function verification_tools(): array {
		return array(
			'google'    => array(
				'label'   => 'Google',
				'meta'    => 'google-site-verification',
				'url'     => 'https://search.google.com/search-console',
				'tool'    => 'Google Search Console',
				'purpose' => __( 'Performance of the site in Google, indexing, errors.', 'eo-seo' ),
			),
			'bing'      => array(
				'label'   => 'Bing',
				'meta'    => 'msvalidate.01',
				'url'     => 'https://www.bing.com/webmasters',
				'tool'    => 'Bing Webmaster Tools',
				'purpose' => __( 'Bing, and the search engines that use it (DuckDuckGo, Ecosia…).', 'eo-seo' ),
			),
			'ahrefs'    => array(
				'label'   => 'Ahrefs',
				'meta'    => 'ahrefs-site-verification',
				'url'     => 'https://ahrefs.com/webmaster-tools',
				'tool'    => 'Ahrefs Webmaster Tools',
				'purpose' => __( 'Backlinks and SEO audit of the site, free for verified sites.', 'eo-seo' ),
			),
			'pinterest' => array(
				'label'   => 'Pinterest',
				'meta'    => 'p:domain_verify',
				'url'     => 'https://www.pinterest.com/settings/claim',
				'tool'    => 'Pinterest',
				'purpose' => __( 'Statistics and rich pins of the site on Pinterest.', 'eo-seo' ),
			),
			'facebook'  => array(
				'label'   => 'Facebook (Meta)',
				'meta'    => 'facebook-domain-verification',
				'url'     => 'https://business.facebook.com/settings/owned-domains',
				'tool'    => 'Meta Business Suite',
				'purpose' => __( 'Advertising, and editing of the link previews on Facebook and Instagram.', 'eo-seo' ),
			),
			'yandex'    => array(
				'label'   => 'Yandex',
				'meta'    => 'yandex-verification',
				'url'     => 'https://webmaster.yandex.com/',
				'tool'    => 'Yandex Webmaster',
				'purpose' => __( 'Search engine used in Russia and nearby countries.', 'eo-seo' ),
			),
			'baidu'     => array(
				'label'   => 'Baidu',
				'meta'    => 'baidu-site-verification',
				'url'     => 'https://ziyuan.baidu.com/',
				'tool'    => 'Baidu Webmaster Tools',
				'purpose' => __( 'Search engine used in China.', 'eo-seo' ),
			),
		);
	}

	/**
	 * Addresses of the accounts of the site on other sites (social networks, X, other profiles).
	 *
	 * @return string[]
	 */
	public static function profile_urls(): array {
		$urls = array_values( array_filter( (array) self::get( 'profiles' ) ) );

		$x = (string) self::get( 'x_username' );
		if ( '' !== $x ) {
			$urls[] = 'https://x.com/' . rawurlencode( $x );
		}

		return array_values( array_unique( array_merge( $urls, (array) self::get( 'same_as' ) ) ) );
	}

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$templates = array(
			'home'   => array(
				'title'       => '%sitename% %sep% %tagline%',
				'description' => '%tagline%',
			),
			'author' => array(
				'title'       => '%author% %sep% %sitename%',
				'description' => '',
			),
			'date'   => array(
				'title'       => '%date% %sep% %sitename%',
				'description' => '',
			),
			'search' => array(
				'title'       => '%search% %sep% %sitename%',
				'description' => '',
			),
		);
		$index     = array(
			'post_types' => array(),
			'taxonomies' => array(),
		);

		foreach ( self::post_types() as $name => $type ) {
			$templates[ 'post_type:' . $name ] = array(
				'title'       => '%title% %page% %sep% %sitename%',
				'description' => '%excerpt%',
			);
			if ( $type->has_archive ) {
				$templates[ 'archive:' . $name ] = array(
					'title'       => '%archive% %page% %sep% %sitename%',
					'description' => '',
				);
			}
			$index['post_types'][ $name ] = true;
		}

		foreach ( array_keys( self::taxonomies() ) as $name ) {
			$templates[ 'taxonomy:' . $name ] = array(
				'title'       => '%term% %page% %sep% %sitename%',
				'description' => '%excerpt%',
			);
			$index['taxonomies'][ $name ]     = true;
		}

		return array(
			'separator'           => '–',
			'templates'           => $templates,
			'index'               => $index,
			'noindex_search'      => true,
			'noindex_date'        => true,
			'author_archives'     => true,
			'hide_noindex'        => false,
			'robots_rules'        => '',
			'cleanup'             => array(
				'extra_feeds'   => false,
				'head_links'    => false,
				'replytocom'    => true,
				'comment_pages' => true,
			),
			'default_og_image'    => 0,
			'x_username'          => '',
			'profiles'            => array_fill_keys( array_keys( self::networks() ), '' ),
			'same_as'             => array(),
			'identity'            => array(
				'type'        => 'organization',
				'name'        => '',
				'logo'        => 0,
				'street'      => '',
				'postal_code' => '',
				'city'        => '',
				'country'     => '',
				'phone'       => '',
				'hours'       => array_fill_keys( self::DAYS, array() ),
			),
			'verification'        => array_fill_keys( array_keys( self::verification_tools() ), '' ),
			'google_alert'        => true,
			'report'              => array(
				'frequency'  => 'off',
				'search'     => true,
				'analytics'  => true,
				'actions'    => true,
				'recipients' => '',
			),
			'not_found_retention' => 90,
			'gsc_retention'       => 180,
			'delete_data'         => false,
		);
	}

	/**
	 * JSON schema of the settings (top-level keys). Static: also the input schema of
	 * eo-seo/update-settings, which MCP clients cache.
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		$template = array(
			'type'       => 'object',
			'properties' => array(
				'title'       => array( 'type' => 'string' ),
				'description' => array( 'type' => 'string' ),
			),
		);
		$switches = array(
			'type'                 => 'object',
			'additionalProperties' => array( 'type' => 'boolean' ),
		);

		return array(
			'type'       => 'object',
			'properties' => array(
				'separator'           => array(
					'type' => 'string',
					'enum' => self::SEPARATORS,
				),
				'templates'           => array(
					'type'                 => 'object',
					'description'          => 'Title and description templates, keyed by context: home, post_type:{name}, archive:{name}, taxonomy:{name}, author, date, search. Variables: %title%, %excerpt%, %term%, %archive%, %author%, %date%, %search%, %sitename%, %tagline%, %sep%, %page%.',
					'additionalProperties' => $template,
				),
				'index'               => array(
					'type'        => 'object',
					'description' => 'Shown to search engines (false: noindex and out of the sitemap), per post type and per taxonomy.',
					'properties'  => array(
						'post_types' => $switches,
						'taxonomies' => $switches,
					),
				),
				'noindex_search'      => array( 'type' => 'boolean' ),
				'noindex_date'        => array( 'type' => 'boolean' ),
				'author_archives'     => array(
					'type'        => 'boolean',
					'description' => 'false: author archives redirect to the home page.',
				),
				'hide_noindex'        => array(
					'type'        => 'boolean',
					'description' => 'true: contents set to noindex are left out of the main lists of the site (blog, categories, archives, internal search).',
				),
				'robots_rules'        => array(
					'type'        => 'string',
					'description' => 'Extra lines of the virtual robots.txt.',
				),
				'cleanup'             => array(
					'type'       => 'object',
					'properties' => array(
						'extra_feeds'   => array( 'type' => 'boolean' ),
						'head_links'    => array( 'type' => 'boolean' ),
						'replytocom'    => array( 'type' => 'boolean' ),
						'comment_pages' => array( 'type' => 'boolean' ),
					),
				),
				'default_og_image'    => array(
					'type'        => 'integer',
					'description' => 'Attachment ID of the default sharing image.',
				),
				'x_username'          => array(
					'type'        => 'string',
					'description' => 'Name of the X account, without @.',
				),
				'profiles'            => array(
					'type'        => 'object',
					'description' => 'Addresses of the accounts of the site on the social networks.',
					'properties'  => array(
						'facebook'  => array( 'type' => 'string' ),
						'instagram' => array( 'type' => 'string' ),
						'linkedin'  => array( 'type' => 'string' ),
						'youtube'   => array( 'type' => 'string' ),
						'tiktok'    => array( 'type' => 'string' ),
						'pinterest' => array( 'type' => 'string' ),
					),
				),
				'same_as'             => array(
					'type'        => 'array',
					'description' => 'Other profiles of the organization (Wikipedia, directories…), full addresses.',
					'items'       => array( 'type' => 'string' ),
				),
				'identity'            => array(
					'type'       => 'object',
					'properties' => array(
						'type'        => array(
							'type' => 'string',
							'enum' => array( 'organization', 'person', 'local_business' ),
						),
						'name'        => array( 'type' => 'string' ),
						'logo'        => array( 'type' => 'integer' ),
						'street'      => array( 'type' => 'string' ),
						'postal_code' => array( 'type' => 'string' ),
						'city'        => array( 'type' => 'string' ),
						'country'     => array( 'type' => 'string' ),
						'phone'       => array( 'type' => 'string' ),
						'hours'       => array(
							'type'        => 'object',
							'description' => 'Opening hours of a local business, per day: a list of time ranges, 24-hour "HH:MM" (closes before opens = past midnight). An empty list = closed that day. A day sent replaces its ranges.',
							'properties'  => array_fill_keys(
								self::DAYS,
								array(
									'type'     => 'array',
									'maxItems' => self::MAX_RANGES,
									'items'    => array(
										'type'       => 'object',
										'properties' => array(
											'opens'  => array(
												'type'    => 'string',
												'pattern' => '^([01]?[0-9]|2[0-3]):[0-5][0-9]$',
											),
											'closes' => array(
												'type'    => 'string',
												'pattern' => '^([01]?[0-9]|2[0-3]):[0-5][0-9]$',
											),
										),
										'required'   => array( 'opens', 'closes' ),
									),
								)
							),
						),
					),
				),
				'verification'        => array(
					'type'        => 'object',
					'description' => 'Verification codes printed on the home page.',
					'properties'  => array(
						'google'    => array( 'type' => 'string' ),
						'bing'      => array( 'type' => 'string' ),
						'pinterest' => array( 'type' => 'string' ),
						'facebook'  => array( 'type' => 'string' ),
						'ahrefs'    => array( 'type' => 'string' ),
						'yandex'    => array( 'type' => 'string' ),
						'baidu'     => array( 'type' => 'string' ),
					),
				),
				'google_alert'        => array(
					'type'        => 'boolean',
					'description' => 'Email the administrator once when the access to Search Console is lost.',
				),
				'not_found_retention' => array(
					'type'    => 'integer',
					'minimum' => 7,
					'maximum' => 365,
				),
				'gsc_retention'       => array(
					'type'        => 'integer',
					'minimum'     => 60,
					'maximum'     => 480,
					'description' => 'Days of daily Search Console figures kept in the database.',
				),
				'delete_data'         => array( 'type' => 'boolean' ),
			),
		);
	}

	/**
	 * Changes some settings (code, abilities): only the given keys change, the others are kept.
	 * Each change is logged with its old value.
	 *
	 * @param array<string, mixed> $changes Settings keyed by top-level key; nested objects may be partial.
	 * @param string               $source  Who changes them, for the log (ai, …).
	 * @return array<string, array{before: mixed, after: mixed}> Changes really made.
	 */
	public static function update( array $changes, string $source = 'ai' ): array {
		$current = self::all();
		$next    = $current;

		foreach ( $changes as $key => $value ) {
			if ( ! array_key_exists( $key, $current ) || in_array( $key, array( 'delete_data', 'report' ), true ) ) {
				continue; // Unknown keys, the deletion of the data at uninstallation and who gets the reports by email (human only).
			}
			// Partial nested values: the missing sub-keys keep their current value.
			if ( is_array( $value ) && is_array( $current[ $key ] ) && ! array_is_list( $current[ $key ] ) ) {
				$value = self::replace_nested( $current[ $key ], $value );
			}
			$next[ $key ] = self::sanitize_value( $key, $value, $current[ $key ] );
		}

		$made = array();
		foreach ( $next as $key => $value ) {
			if ( $value !== $current[ $key ] ) {
				$made[ $key ] = array(
					'before' => $current[ $key ],
					'after'  => $value,
				);
			}
		}

		if ( $made ) {
			update_option( self::OPTION, $next );
			self::log( $made, $source );
		}

		return $made;
	}

	/**
	 * Partial update of a nested setting: the keys sent replace the current ones,
	 * the missing keys are kept. A list (the ranges of a day…) is replaced as a
	 * whole, never merged item by item.
	 *
	 * @param array<mixed> $current Current value.
	 * @param array<mixed> $changes Sent value.
	 * @return array<mixed>
	 */
	private static function replace_nested( array $current, array $changes ): array {
		foreach ( $changes as $key => $value ) {
			$is_object = isset( $current[ $key ] ) && is_array( $current[ $key ] ) && ! array_is_list( $current[ $key ] );
			if ( $is_object && array() === $value ) {
				continue; // "{}" sent for an object: nothing to change.
			}
			if ( $is_object && is_array( $value ) && ! array_is_list( $value ) ) {
				$value = self::replace_nested( $current[ $key ], $value );
			}
			$current[ $key ] = $value;
		}

		return $current;
	}

	/**
	 * Keeps the last changes made outside the settings screen, with their old value.
	 *
	 * @param array<string, array{before: mixed, after: mixed}> $changes Changes.
	 * @param string                                            $source  Who made them.
	 */
	private static function log( array $changes, string $source ): void {
		$log   = get_option( 'eo_seo_settings_log', array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			'time'    => time(),
			'user'    => get_current_user_id(),
			'source'  => $source,
			'changes' => $changes,
		);

		update_option( 'eo_seo_settings_log', array_slice( $log, -50 ), false );
	}

	/**
	 * Last changes made outside the settings screen, newest first.
	 *
	 * @return array<int, array{time: int, user: int, source: string, changes: array<string, array{before: mixed, after: mixed}>}>
	 */
	public static function get_log(): array {
		$log = get_option( 'eo_seo_settings_log', array() );

		return is_array( $log ) ? array_reverse( $log ) : array();
	}

	/**
	 * All the settings, merged with the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$stored = get_option( self::OPTION, array() );
		$all    = self::merge( self::defaults(), is_array( $stored ) ? $stored : array() );

		// Post types and taxonomies are only all known once init has run.
		if ( did_action( 'init' ) ) {
			self::$cache = $all;
		}

		return $all;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Top-level key.
	 * @return mixed
	 */
	public static function get( string $key ): mixed {
		$all = self::all();

		return $all[ $key ] ?? null;
	}

	/**
	 * Title and description templates of a context.
	 *
	 * @param string $key Template key (home, post_type:page, taxonomy:category…).
	 * @return array{title: string, description: string}
	 */
	public static function template( string $key ): array {
		$templates = (array) self::get( 'templates' );

		return wp_parse_args(
			$templates[ $key ] ?? array(),
			array(
				'title'       => '%title% %sep% %sitename%',
				'description' => '',
			)
		);
	}

	/**
	 * Whether a post type is shown to search engines.
	 *
	 * @param string $post_type Post type.
	 */
	public static function is_post_type_indexed( string $post_type ): bool {
		$index = (array) self::get( 'index' );

		return ! empty( $index['post_types'][ $post_type ] );
	}

	/**
	 * Whether a taxonomy is shown to search engines.
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public static function is_taxonomy_indexed( string $taxonomy ): bool {
		$index = (array) self::get( 'index' );

		return ! empty( $index['taxonomies'][ $taxonomy ] );
	}

	/**
	 * Recursive merge where the stored values win, and only known keys are kept.
	 *
	 * @param array<string, mixed> $defaults Defaults.
	 * @param array<string, mixed> $stored   Stored values.
	 * @return array<string, mixed>
	 */
	private static function merge( array $defaults, array $stored ): array {
		foreach ( $defaults as $key => $default ) {
			if ( ! array_key_exists( $key, $stored ) ) {
				continue;
			}
			if ( is_array( $default ) && is_array( $stored[ $key ] ) && ! array_is_list( $default ) ) {
				$defaults[ $key ] = self::merge( $default, $stored[ $key ] );
			} elseif ( is_array( $default ) === is_array( $stored[ $key ] ) ) {
				$defaults[ $key ] = $stored[ $key ];
			}
		}

		return $defaults;
	}

	/**
	 * Sanitizes the input of a settings form (one tab at a time).
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed> Stored value: the current settings with the submitted tab replaced.
	 */
	public static function sanitize_input( mixed $input ): array {
		$current = self::all();

		if ( ! is_array( $input ) ) {
			return $current;
		}

		if ( isset( $input['_tab'] ) ) {
			$tabs = array( sanitize_key( $input['_tab'] ) );
		} else {
			// Settings saved by code (update_option()): a missing setting keeps its value, it is not a switch turned off.
			$tabs  = array_keys( self::TABS );
			$input = self::merge( $current, $input ) + $input;
		}

		foreach ( $tabs as $tab ) {
			if ( ! isset( self::TABS[ $tab ] ) ) {
				continue;
			}
			foreach ( self::TABS[ $tab ] as $key ) {
				$current[ $key ] = self::sanitize_value( $key, $input[ $key ] ?? null, $current[ $key ] );
			}
		}

		// Attachment pages are a WordPress option (6.4+), set from the Indexing tab.
		if ( in_array( 'indexing', $tabs, true ) && array_key_exists( 'attachment_pages', $input ) ) {
			update_option( 'wp_attachment_pages_enabled', empty( $input['attachment_pages'] ) ? '0' : '1' );
		}

		return $current;
	}

	/**
	 * Sanitizes one top-level setting.
	 *
	 * @param string $key      Setting.
	 * @param mixed  $value    Submitted value (null when a checkbox was not sent).
	 * @param mixed  $previous Current value.
	 * @return mixed
	 */
	public static function sanitize_value( string $key, mixed $value, mixed $previous ): mixed {
		switch ( $key ) {
			case 'separator':
				return in_array( $value, self::SEPARATORS, true ) ? $value : $previous;

			case 'templates':
				$clean = (array) $previous;
				foreach ( (array) $value as $context => $template ) {
					$context = preg_replace( '/[^a-z0-9_:\-]/', '', strtolower( (string) $context ) );
					if ( ! isset( $clean[ $context ] ) || ! is_array( $template ) ) {
						continue;
					}
					$clean[ $context ] = array(
						'title'       => Variables::sanitize( (string) ( $template['title'] ?? '' ) ),
						'description' => Variables::sanitize( (string) ( $template['description'] ?? '' ), true ),
					);
				}
				return $clean;

			case 'index':
				$clean = (array) $previous;
				foreach ( array( 'post_types', 'taxonomies' ) as $group ) {
					foreach ( array_keys( (array) ( $clean[ $group ] ?? array() ) ) as $name ) {
						$clean[ $group ][ $name ] = ! empty( $value[ $group ][ $name ] );
					}
				}
				return $clean;

			case 'cleanup':
				$clean = array();
				foreach ( array_keys( (array) $previous ) as $name ) {
					$clean[ $name ] = ! empty( $value[ $name ] );
				}
				return $clean;

			case 'report':
				$value  = (array) $value;
				$emails = array_filter( array_map( 'sanitize_email', (array) preg_split( '/[\s,;]+/', (string) ( $value['recipients'] ?? '' ) ) ) );
				return array(
					'frequency'  => in_array( $value['frequency'] ?? '', Periodic_Report::FREQUENCIES, true ) ? $value['frequency'] : 'off',
					'search'     => ! empty( $value['search'] ),
					'analytics'  => ! empty( $value['analytics'] ),
					'actions'    => ! empty( $value['actions'] ),
					'recipients' => implode( ', ', array_unique( $emails ) ),
				);

			case 'noindex_search':
			case 'noindex_date':
			case 'author_archives':
			case 'google_alert':
			case 'hide_noindex':
			case 'delete_data':
				return ! empty( $value );

			case 'robots_rules':
				return sanitize_textarea_field( (string) $value );

			case 'default_og_image':
				return absint( $value );

			case 'not_found_retention':
				return min( 365, max( 7, absint( $value ) ) );

			case 'gsc_retention':
				return min( 480, max( 60, absint( $value ) ) ); // 60: the last 28 days compared with the 28 before.

			case 'x_username':
				return ltrim( sanitize_text_field( (string) $value ), '@' );

			case 'profiles':
				$value = (array) $value;
				$clean = array();
				foreach ( array_keys( self::networks() ) as $network ) {
					$clean[ $network ] = self::sanitize_profile_url( (string) ( $value[ $network ] ?? '' ) );
				}
				return $clean;

			case 'same_as':
				$urls = is_array( $value ) ? $value : preg_split( '/\R/', (string) $value );
				return array_values( array_unique( array_filter( array_map( array( self::class, 'sanitize_profile_url' ), (array) $urls ) ) ) );

			case 'identity':
				$value = (array) $value;
				$type  = sanitize_key( (string) ( $value['type'] ?? '' ) );
				return array(
					'type'        => in_array( $type, array( 'organization', 'person', 'local_business' ), true ) ? $type : 'organization',
					'name'        => sanitize_text_field( (string) ( $value['name'] ?? '' ) ),
					'logo'        => absint( $value['logo'] ?? 0 ),
					'street'      => sanitize_text_field( (string) ( $value['street'] ?? '' ) ),
					'postal_code' => sanitize_text_field( (string) ( $value['postal_code'] ?? '' ) ),
					'city'        => sanitize_text_field( (string) ( $value['city'] ?? '' ) ),
					'country'     => sanitize_text_field( (string) ( $value['country'] ?? '' ) ),
					'phone'       => sanitize_text_field( (string) ( $value['phone'] ?? '' ) ),
					'hours'       => self::sanitize_hours( $value['hours'] ?? array() ),
				);

			case 'verification':
				$value = (array) $value;
				$clean = array();
				foreach ( array_keys( self::verification_tools() ) as $tool ) {
					$clean[ $tool ] = self::sanitize_verification( (string) ( $value[ $tool ] ?? '' ) );
				}
				return $clean;
		}

		return $previous;
	}

	/**
	 * Opening hours: per day, the valid time ranges sorted by opening time.
	 *
	 * A day is either a list of ranges (abilities), or the shape of the settings
	 * form: array( 'open' => '1', 'ranges' => list ). A closed day keeps no range.
	 *
	 * @param mixed $value Submitted hours.
	 * @return array<string, list<array{opens: string, closes: string}>>
	 */
	public static function sanitize_hours( mixed $value ): array {
		$value = (array) $value;
		$clean = array();

		foreach ( self::DAYS as $day ) {
			$ranges = (array) ( $value[ $day ] ?? array() );
			if ( array_key_exists( 'ranges', $ranges ) ) {
				$ranges = empty( $ranges['open'] ) ? array() : (array) $ranges['ranges'];
			}

			$day_ranges = array();
			foreach ( $ranges as $range ) {
				$opens  = self::sanitize_time( (string) ( $range['opens'] ?? '' ) );
				$closes = self::sanitize_time( (string) ( $range['closes'] ?? '' ) );
				if ( '' !== $opens && '' !== $closes && $opens !== $closes ) {
					$day_ranges[ $opens . $closes ] = array(
						'opens'  => $opens,
						'closes' => $closes,
					);
				}
			}
			ksort( $day_ranges );
			$clean[ $day ] = array_slice( array_values( $day_ranges ), 0, self::MAX_RANGES );
		}

		return $clean;
	}

	/**
	 * A time of day as "HH:MM" (24-hour), else empty.
	 *
	 * @param string $time Typed time ("9:00", "09:00", "09:00:00").
	 */
	private static function sanitize_time( string $time ): string {
		if ( ! preg_match( '/^\s*([01]?\d|2[0-3])[:hH]([0-5]\d)(?::[0-5]\d)?\s*$/', $time, $parts ) ) {
			return '';
		}

		return sprintf( '%02d:%s', (int) $parts[1], $parts[2] );
	}

	/**
	 * Address of a profile: a full http(s) address with a domain, else empty.
	 *
	 * @param string $url Typed address.
	 */
	public static function sanitize_profile_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url || preg_match( '/\s/', $url ) ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . $url; // "linkedin.com/company/…" typed without the protocol.
		}

		$host = (string) wp_parse_url( $url, PHP_URL_HOST );

		return str_contains( $host, '.' ) ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';
	}

	/**
	 * Keeps only the code of a verification tag (the whole <meta> tag may be pasted).
	 *
	 * @param string $value Code or tag.
	 */
	private static function sanitize_verification( string $value ): string {
		if ( preg_match( '/content=["\']([^"\']+)["\']/i', $value, $match ) ) {
			$value = $match[1];
		}

		return preg_replace( '/[^A-Za-z0-9_\-]/', '', $value );
	}
}
