<?php
/**
 * SEO badge in the admin bar of the front end.
 *
 * @package EoSeo
 */

namespace EoSeo;

use EoSeo\Google\Insights;
use EoSeo\Google\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * On a page of the site, people who can edit it see its SEO level in the admin bar,
 * and the points to fix, the SEO title and the meta description in its menu.
 * Visitors get nothing: no script, and the few styles are added to the admin bar ones.
 */
final class Admin_Bar {

	/**
	 * Failed checks shown in the menu.
	 */
	private const MAX_ISSUES = 10;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'template_redirect', array( self::class, 'capture' ), 99 );
		add_action( 'admin_bar_menu', array( self::class, 'menu' ), 90 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'styles' ) );
	}

	/**
	 * Page subject, captured before the page is rendered.
	 *
	 * @var array{type: string, object: \WP_Post|\WP_Term}|null
	 */
	private static ?array $subject = null;

	/**
	 * Captures the content or term of the page before the rendering: the admin bar is built at the
	 * end of the page, when the queries of the template (query loops, related posts…) may have
	 * replaced the main one.
	 */
	public static function capture(): void {
		self::$subject = self::subject();
	}

	/**
	 * Content or term displayed, when the current user can edit it.
	 *
	 * @return array{type: string, object: \WP_Post|\WP_Term}|null
	 */
	private static function subject(): ?array {
		if ( null !== self::$subject ) {
			return self::$subject;
		}
		if ( is_admin() || ! is_admin_bar_showing() ) {
			return null;
		}

		$object = get_queried_object();
		if ( $object instanceof \WP_Post && ( is_singular() || is_home() ) && isset( Settings::post_types()[ $object->post_type ] ) && current_user_can( 'edit_post', $object->ID ) ) {
			return array(
				'type'   => 'post',
				'object' => $object,
			);
		}
		if ( $object instanceof \WP_Term && isset( Settings::taxonomies()[ $object->taxonomy ] ) && current_user_can( 'edit_term', $object->term_id ) ) {
			return array(
				'type'   => 'term',
				'object' => $object,
			);
		}

		return null;
	}

	/**
	 * Adds the badge and its menu.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public static function menu( \WP_Admin_Bar $bar ): void {
		$subject = self::subject();
		if ( ! $subject ) {
			return;
		}

		// Computed now, from what the page shows (the stored indicator may be older).
		if ( 'post' === $subject['type'] ) {
			$analysis    = new Analysis( $subject['object'] );
			$result      = Checks::run( $analysis );
			$title       = $analysis->seo_title;
			$description = $analysis->description;
			$edit        = (string) get_edit_post_link( $subject['object']->ID, 'raw' );
			// Block editor: the EO SEO sidebar opens by itself; classic editor: straight to the SEO box.
			if ( '' !== $edit ) {
				$edit = use_block_editor_for_post( $subject['object'] ) ? add_query_arg( 'eo-seo', 'open', $edit ) : $edit . '#eo-seo-box';
			}
		} else {
			$analysis    = new Term_Analysis( $subject['object'] );
			$result      = Term_Checks::run( $analysis );
			$title       = $analysis->seo_title;
			$description = $analysis->description;
			$edit        = (string) get_edit_term_link( $subject['object']->term_id, $subject['object']->taxonomy );
			if ( '' !== $edit ) {
				$edit .= '#eo-seo-box'; // Straight to the SEO box of the term screen.
			}
		}

		$levels = Checks::levels();
		$label  = 'noindex' === $result['level']
			? $levels['noindex']
			/* translators: %s: points, as "17/23". */
			: sprintf( __( 'SEO %s', 'eo-seo' ), $result['passed'] . '/' . $result['total'] );

		$bar->add_node(
			array(
				'id'    => 'eo-seo',
				'title' => '<span class="eo-seo-ab-dot eo-seo-ab-dot--' . esc_attr( $result['level'] ) . '" aria-hidden="true"></span><span class="ab-label">' . esc_html( $label ) . '</span>',
				'href'  => $edit,
				'meta'  => array(
					/* translators: %s: SEO level (Good, Needs improvement…). */
					'title' => sprintf( __( 'EO SEO: %s', 'eo-seo' ), $levels[ $result['level'] ] ?? '' ),
					'class' => 'eo-seo-ab eo-seo-ab--' . $result['level'],
				),
			)
		);

		$failed = array_values( array_filter( $result['checks'], static fn( $check ) => ! $check['passed'] && ( $check['scored'] ?? true ) ) );
		$bar->add_group(
			array(
				'parent' => 'eo-seo',
				'id'     => 'eo-seo-checks',
			)
		);

		if ( 'noindex' === $result['level'] ) {
			self::line( $bar, 'eo-seo-checks', 'eo-seo-noindex', '', __( 'Hidden from search engines: nothing to check.', 'eo-seo' ) );
		} elseif ( ! $failed ) {
			self::line( $bar, 'eo-seo-checks', 'eo-seo-all-good', 'ok', __( 'Every check passes.', 'eo-seo' ) );
		}

		foreach ( array_slice( $failed, 0, self::MAX_ISSUES ) as $check ) {
			self::line( $bar, 'eo-seo-checks', 'eo-seo-check-' . $check['id'], $check['severity'], $check['message'], $check['label'] );
		}
		if ( count( $failed ) > self::MAX_ISSUES ) {
			$more = count( $failed ) - self::MAX_ISSUES;
			/* translators: %d: number of other points to fix. */
			self::line( $bar, 'eo-seo-checks', 'eo-seo-more', '', sprintf( _n( 'And %d other point: open it to see them all.', 'And %d other points: open it to see them all.', $more, 'eo-seo' ), $more ) );
		}

		if ( 'post' === $subject['type'] ) {
			self::google( $bar, $subject['object'] );
		}

		// What search engines get.
		$bar->add_group(
			array(
				'parent' => 'eo-seo',
				'id'     => 'eo-seo-meta',
				'meta'   => array( 'class' => 'ab-sub-secondary' ),
			)
		);
		self::line( $bar, 'eo-seo-meta', 'eo-seo-title', '', '' !== $title ? $title : __( '(empty)', 'eo-seo' ), __( 'SEO title', 'eo-seo' ) );
		self::line( $bar, 'eo-seo-meta', 'eo-seo-description', '', '' !== $description ? $description : __( '(empty)', 'eo-seo' ), __( 'Meta description', 'eo-seo' ) );

		if ( '' !== $edit ) {
			$bar->add_node(
				array(
					'parent' => 'eo-seo-meta',
					'id'     => 'eo-seo-edit',
					'title'  => esc_html__( 'Edit the SEO', 'eo-seo' ),
					'href'   => $edit,
				)
			);
		}
	}

	/**
	 * Search Console figures of the content, from the copy in the database (Google is not called).
	 *
	 * @param \WP_Admin_Bar $bar  Admin bar.
	 * @param \WP_Post      $post Content.
	 */
	private static function google( \WP_Admin_Bar $bar, \WP_Post $post ): void {
		if ( 'publish' !== $post->post_status || ! Stats::available() ) {
			return;
		}
		$stats = Stats::for_post( $post->ID, (string) get_post_meta( $post->ID, '_eo_seo_focus_keyword', true ) );
		if ( ! $stats ) {
			return;
		}

		$bar->add_group(
			array(
				'parent' => 'eo-seo',
				'id'     => 'eo-seo-google',
			)
		);
		self::line( $bar, 'eo-seo-google', 'eo-seo-google-title', '', '', __( 'Google, last 28 days', 'eo-seo' ) );

		$current = $stats['current'];
		if ( $current['impressions'] ) {
			[ $delta, $trend ] = Stats::change( $current['clicks'], $stats['previous']['clicks'] );

			/* translators: %s: number of clicks. */
			$clicks = '<strong>' . esc_html( sprintf( _n( '%s click', '%s clicks', $current['clicks'], 'eo-seo' ), number_format_i18n( $current['clicks'] ) ) ) . '</strong>';
			if ( '' !== $delta ) {
				$clicks .= ' <span class="eo-seo-ab-delta eo-seo-ab-delta--' . esc_attr( $trend ) . '">' . esc_html( $delta ) . '</span><span class="screen-reader-text"> ' . esc_html__( 'Compared with the 28 days before', 'eo-seo' ) . '</span>';
			}
			$bar->add_node(
				array(
					'parent' => 'eo-seo-google',
					'id'     => 'eo-seo-google-figures',
					'title'  => '<span class="eo-seo-ab-line">' . $clicks . ' · ' . esc_html(
						sprintf(
							/* translators: 1: number of impressions, 2: average position. */
							__( '%1$s impressions · average position %2$s', 'eo-seo' ),
							number_format_i18n( $current['impressions'] ),
							number_format_i18n( $current['position'], 1 )
						)
					) . '</span>',
				)
			);

			if ( $stats['queries'] ) {
				$queries = array_map(
					/* translators: 1: search, 2: average position. */
					static fn( array $query ): string => sprintf( __( '"%1$s" (%2$s)', 'eo-seo' ), $query['query'], number_format_i18n( $query['position'], 1 ) ),
					array_slice( $stats['queries'], 0, 3 )
				);
				self::line( $bar, 'eo-seo-google', 'eo-seo-google-queries', '', implode( ', ', $queries ), __( 'Main searches', 'eo-seo' ) );
			}
		}

		$insight = Insights::main( Insights::for_post( $stats, $post ) );
		if ( $insight ) {
			self::line( $bar, 'eo-seo-google', 'eo-seo-google-insight', $insight['level'], $insight['message'] );
		}

		// Only the block editor has the Google tab.
		$edit = (string) get_edit_post_link( $post->ID, 'raw' );
		if ( $current['impressions'] && '' !== $edit && use_block_editor_for_post( $post ) ) {
			$bar->add_node(
				array(
					'parent' => 'eo-seo-google',
					'id'     => 'eo-seo-google-open',
					'title'  => esc_html__( 'See the Google figures', 'eo-seo' ),
					'href'   => add_query_arg( 'eo-seo', 'google', $edit ),
				)
			);
		}
	}

	/**
	 * Adds a text line to the menu.
	 *
	 * @param \WP_Admin_Bar $bar      Admin bar.
	 * @param string        $parent   Parent group.
	 * @param string        $id       Node ID.
	 * @param string        $severity problem, improve, readability, ok or empty (no dot).
	 * @param string        $text     Text.
	 * @param string        $label    Bold label before the text.
	 */
	private static function line( \WP_Admin_Bar $bar, string $parent, string $id, string $severity, string $text, string $label = '' ): void {
		$html = '' !== $severity ? '<span class="eo-seo-ab-dot eo-seo-ab-dot--' . esc_attr( $severity ) . '" aria-hidden="true"></span>' : '';
		if ( '' !== $label ) {
			$html .= '<strong>' . esc_html( $label ) . '</strong> ';
		}

		$bar->add_node(
			array(
				'parent' => $parent,
				'id'     => $id,
				'title'  => '<span class="eo-seo-ab-line">' . $html . esc_html( $text ) . '</span>',
			)
		);
	}

	/**
	 * Styles of the badge, added to the admin bar styles (no extra file, nothing for visitors).
	 */
	public static function styles(): void {
		if ( ! self::subject() ) {
			return;
		}

		$css = '
			#wpadminbar .eo-seo-ab > .ab-item { display: flex; align-items: center; gap: 6px; }
			#wpadminbar .eo-seo-ab-dot { display: inline-block; flex: none; width: 10px; height: 10px; border-radius: 50%; background: #a7aaad; vertical-align: middle; }
			#wpadminbar .eo-seo-ab > .ab-item .eo-seo-ab-dot { width: 12px; height: 12px; box-shadow: 0 0 0 2px rgba(255,255,255,.25); }
			#wpadminbar .eo-seo-ab-dot--problem { background: #d63638; }
			#wpadminbar .eo-seo-ab-dot--improve, #wpadminbar .eo-seo-ab-dot--readability { background: #dba617; }
			#wpadminbar .eo-seo-ab-dot--good, #wpadminbar .eo-seo-ab-dot--ok { background: #00a32a; }
			#wpadminbar #wp-admin-bar-eo-seo .ab-submenu { width: 420px; max-width: 90vw; }
			#wpadminbar #wp-admin-bar-eo-seo .ab-submenu .ab-item { height: auto; min-height: 26px; padding-top: 4px; padding-bottom: 4px; line-height: 18px; white-space: normal; }
			#wpadminbar .eo-seo-ab-line { display: block; }
			#wpadminbar #wp-admin-bar-eo-seo .ab-submenu .eo-seo-ab-line, #wpadminbar #wp-admin-bar-eo-seo .ab-submenu .eo-seo-ab-line * { line-height: 18px; }
			#wpadminbar .eo-seo-ab-line .eo-seo-ab-dot { margin-right: 6px; }
			#wpadminbar .eo-seo-ab-line strong { font-weight: 600; }
			#wpadminbar #wp-admin-bar-eo-seo-google { margin-top: 4px; padding-top: 6px; border-top: 1px solid rgba(255,255,255,.15); }
			#wpadminbar .eo-seo-ab-delta--up { color: #68de7c; }
			#wpadminbar .eo-seo-ab-delta--down { color: #ff8085; }
			@media screen and (max-width: 782px) {
				#wpadminbar #wp-admin-bar-eo-seo { display: block; }
				#wpadminbar .eo-seo-ab > .ab-item { padding: 0 8px; }
				#wpadminbar .eo-seo-ab .ab-label { display: none; }
				#wpadminbar .eo-seo-ab > .ab-item .eo-seo-ab-dot { width: 16px; height: 16px; margin: 15px 0; }
			}
		';

		wp_add_inline_style( 'admin-bar', (string) preg_replace( '/\s+/', ' ', $css ) );
	}
}
