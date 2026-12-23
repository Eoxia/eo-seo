<?php
/**
 * REST route of the editor panel (live analysis).
 *
 * @package EoSeo
 */

namespace EoSeo;

defined( 'ABSPATH' ) || exit;

/**
 * Analyzes the unsaved values of the editor. The fields themselves are saved by the
 * block editor as registered metas: no custom route writes anything.
 */
final class Rest {

	public const NAMESPACE = 'eo-seo/v1';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/analyze/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'analyze' ),
				'permission_callback' => static fn( \WP_REST_Request $request ) => current_user_can( 'edit_post', (int) $request['id'] ),
				'args'                => array(
					'id'      => array(
						'type'     => 'integer',
						'required' => true,
					),
					'title'   => array( 'type' => 'string' ),
					'slug'    => array( 'type' => 'string' ),
					'content' => array( 'type' => 'string' ),
					'excerpt' => array( 'type' => 'string' ),
					'fields'  => array(
						'type'       => 'object',
						'properties' => Fields::json_schema(),
					),
				),
			)
		);

		// Search Console figures of a content (copied once a day: no request to Google here).
		register_rest_route(
			self::NAMESPACE,
			'/google/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'google' ),
				'permission_callback' => static fn( \WP_REST_Request $request ) => current_user_can( 'edit_post', (int) $request['id'] ),
				'args'                => array(
					'id'        => array(
						'type'     => 'integer',
						'required' => true,
					),
					'keyphrase' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		// Copy of the Analytics figures, with the access of the user in Site Kit (at most once a day).
		register_rest_route(
			self::NAMESPACE,
			'/analytics/refresh',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'refresh_analytics' ),
				'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
			)
		);

		$can_scan = static fn() => current_user_can( 'manage_options' );

		// Speed of the home page: slow, so asked by the open dashboard, one device per request.
		register_rest_route(
			self::NAMESPACE,
			'/page-speed',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'measure_speed' ),
				'permission_callback' => $can_scan,
				'args'                => array(
					'device' => array(
						'type'     => 'string',
						'enum'     => Google\Page_Speed::DEVICES,
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/scan',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static fn() => rest_ensure_response( Site_Scan::state() ),
					'permission_callback' => $can_scan,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => static fn() => rest_ensure_response( Site_Scan::start() ),
					'permission_callback' => $can_scan,
				),
			)
		);

		// The dashboard runs the batches one after the other while it is open.
		register_rest_route(
			self::NAMESPACE,
			'/scan/step',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => static fn() => rest_ensure_response( Site_Scan::run_batch() ),
				'permission_callback' => $can_scan,
			)
		);
	}

	/**
	 * Updates the Analytics figures when they are old.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function refresh_analytics(): \WP_REST_Response|\WP_Error {
		// Already done by someone else, or not possible for this user: nothing to do.
		$result = Google\Analytics::should_refresh() ? Google\Analytics::refresh() : false;

		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'updated' => $result ) );
	}

	/**
	 * Measures the speed of the home page on a device.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function measure_speed( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = Google\Page_Speed::measure( (string) $request['device'] );

		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'measured' => true ) );
	}

	/**
	 * Search Console figures and suggestions of a content.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function google( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post = get_post( (int) $request['id'] );
		if ( ! $post ) {
			return new \WP_Error( 'eo_seo_not_found', __( 'Content not found.', 'eo-seo' ), array( 'status' => 404 ) );
		}

		$connected = Google\Connection::is_connected() && '' !== Google\Connection::data()['property'];
		$stats     = $connected ? Google\Stats::for_post( $post->ID, sanitize_text_field( (string) $request['keyphrase'] ) ) : null;

		$published = 'publish' === $post->post_status;
		$analytics = $published ? Google\Analytics::for_post( $post->ID ) : null;

		return rest_ensure_response(
			array(
				'connected'    => $connected,
				// Only the administrators can connect the site.
				'settings_url' => current_user_can( 'manage_options' ) ? Admin\Google_Actions::screen_url() : '',
				'published'    => $published,
				'stats'        => $stats,
				'analytics'    => $analytics,
				'refresh'      => Google\Analytics::should_refresh(),
				'insights'     => array_merge(
					$stats ? Google\Insights::for_post( $stats, $post ) : array(),
					$analytics ? Google\Insights::for_visits( $analytics ) : array()
				),
			)
		);
	}

	/**
	 * Analysis of the content being edited.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function analyze( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post = get_post( (int) $request['id'] );
		if ( ! $post ) {
			return new \WP_Error( 'eo_seo_not_found', __( 'Content not found.', 'eo-seo' ), array( 'status' => 404 ) );
		}

		$overrides = array();
		foreach ( array( 'title', 'slug', 'content', 'excerpt', 'fields' ) as $key ) {
			if ( null !== $request[ $key ] ) {
				$overrides[ $key ] = $request[ $key ];
			}
		}

		$analysis = new Analysis( $post, $overrides );
		$result   = Checks::run( $analysis );

		return rest_ensure_response(
			$result + array(
				'preview' => array(
					'title'       => $analysis->seo_title,
					'description' => $analysis->description,
					'url'         => (string) get_permalink( $post ),
				),
			)
		);
	}
}
