<?php
/**
 * Content checks and SEO indicator.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Analysis;
use EoSeo\Checks;
use EoSeo\Fields;
use EoSeo\Status;

/**
 * Checks and Analysis.
 */
final class ChecksTest extends TestCase {

	/**
	 * Check definition that always gives the same result.
	 *
	 * @param string    $severity problem, improve or readability.
	 * @param bool|null $passed   Result (null: not applicable).
	 * @param bool      $scored   Whether it counts.
	 * @return array<string, mixed>
	 */
	private static function stub( string $severity, ?bool $passed, bool $scored = true ): array {
		return array(
			'label'    => 'Stub',
			'group'    => 'content',
			'severity' => $severity,
			'scored'   => $scored,
			'callback' => static fn() => array( $passed, 'Stub' ),
		);
	}

	/**
	 * Levels: red when a "problem" check fails, green from 80% of the checks passed, orange otherwise.
	 */
	public function test_levels(): void {
		$subject = new \stdClass();

		$good = Checks::evaluate(
			array(
				'a' => self::stub( 'problem', true ),
				'b' => self::stub( 'improve', true ),
			),
			$subject
		);
		$this->assertSame( Checks::LEVEL_GOOD, $good['level'] );
		$this->assertSame( array( 2, 2 ), array( $good['passed'], $good['total'] ) );

		$improve = Checks::evaluate(
			array(
				'a' => self::stub( 'problem', true ),
				'b' => self::stub( 'improve', false ),
			),
			$subject
		);
		$this->assertSame( Checks::LEVEL_IMPROVE, $improve['level'] );
		$this->assertSame( 1, $improve['passed'] );

		$problem = Checks::evaluate(
			array(
				'a' => self::stub( 'problem', false ),
				'b' => self::stub( 'improve', false ),
			),
			$subject
		);
		$this->assertSame( Checks::LEVEL_PROBLEM, $problem['level'] );
	}

	/**
	 * Green from 80% of the counted checks, whatever fails, unless it is a serious error.
	 *
	 * @dataProvider data_threshold
	 *
	 * @param int    $passed   Checks passed.
	 * @param int    $total    Checks.
	 * @param string $severity Severity of the failed checks.
	 * @param string $level    Expected level.
	 */
	public function test_green_threshold( int $passed, int $total, string $severity, string $level ): void {
		$checks = array( 'advice' => self::stub( 'improve', false, false ) );
		for ( $i = 0; $i < $total; $i++ ) {
			$checks[ 'c' . $i ] = self::stub( $severity, $i < $passed );
		}

		$result = Checks::evaluate( $checks, new \stdClass() );

		$this->assertSame( $level, $result['level'] );
		$this->assertSame( array( $passed, $total ), array( $result['passed'], $result['total'] ) );
	}

	/**
	 * Data of test_green_threshold().
	 *
	 * @return array<string, array{0: int, 1: int, 2: string, 3: string}>
	 */
	public function data_threshold(): array {
		return array(
			'17/18'               => array( 17, 18, 'improve', 'good' ),
			'15/18, 83%'          => array( 15, 18, 'improve', 'good' ),
			'14/18, 78%'          => array( 14, 18, 'improve', 'improve' ),
			'9/18'                => array( 9, 18, 'improve', 'improve' ),
			'4/5, exactly 80%'    => array( 4, 5, 'readability', 'good' ),
			'79/100, just below'  => array( 79, 100, 'readability', 'improve' ),
			'17/18, serious one'  => array( 17, 18, 'problem', 'problem' ),
			'nothing to check'    => array( 0, 0, 'improve', 'good' ),
		);
	}

	/**
	 * After an update of the plugin, the stored indicators are computed again.
	 */
	public function test_update_scans_the_site_again(): void {
		$page = $this->publish();
		update_post_meta( $page->ID, Fields::STATUS_META, 'good' );
		update_option( \EoSeo\Installer::DB_OPTION, '3' );

		\EoSeo\Installer::maybe_upgrade();
		$this->assertSame( 'running', \EoSeo\Site_Scan::state()['status'] );
		while ( 'running' === \EoSeo\Site_Scan::run_batch()['status'] ) {
			continue;
		}

		$this->assertSame( Checks::LEVEL_PROBLEM, Status::get( $page->ID )['level'] );

		// Once only.
		\EoSeo\Installer::maybe_upgrade();
		$this->assertSame( 'idle', \EoSeo\Site_Scan::state()['status'] );
	}

	/**
	 * Readability turns the indicator orange, never red.
	 */
	public function test_readability_never_red(): void {
		$result = Checks::evaluate(
			array(
				'a' => self::stub( 'readability', false ),
				'b' => self::stub( 'readability', false ),
			),
			new \stdClass()
		);

		$this->assertSame( Checks::LEVEL_IMPROVE, $result['level'] );
	}

	/**
	 * Advice is shown but never counted; checks that do not apply are left out.
	 */
	public function test_advice_and_not_applicable(): void {
		$result = Checks::evaluate(
			array(
				'a' => self::stub( 'improve', true ),
				'b' => self::stub( 'problem', false, false ),
				'c' => self::stub( 'problem', null ),
			),
			new \stdClass()
		);

		$this->assertSame( Checks::LEVEL_GOOD, $result['level'] );
		$this->assertSame( array( 1, 1 ), array( $result['passed'], $result['total'] ) );
		$this->assertCount( 2, $result['checks'] );
		$this->assertSame( 'advice', $result['checks'][0]['family'] ); // Failed checks first.
	}

	/**
	 * Capped: without a focus keyphrase the indicator does not go above orange.
	 */
	public function test_cap(): void {
		$result = Checks::evaluate( array( 'a' => self::stub( 'improve', true ) ), new \stdClass(), true );

		$this->assertSame( Checks::LEVEL_IMPROVE, $result['level'] );
	}

	/**
	 * Advice about the writing: shown, not counted. Files loaded with http:// do count.
	 */
	public function test_writing_advice(): void {
		$text  = str_repeat( '<p>Some words about another subject of the site.</p>', 45 );
		$links = str_repeat( '<a href="/a/">a</a> ', 101 );
		$page  = $this->publish( array( 'post_content' => $text . $links ) );
		$run   = static fn( string $content ) => Checks::run(
			new Analysis(
				$page,
				array(
					'content' => $content,
					'fields'  => array( 'focus_keyword' => 'Crème brûlée' ),
				)
			)
		);

		$result = $run( $page->post_content );
		foreach ( array( 'keyword_density', 'h2_count', 'has_image', 'too_many_links' ) as $id ) {
			$check = self::check( $result, $id );
			$this->assertFalse( $check['passed'], $id );
			$this->assertFalse( $check['scored'], $id );
		}
		$this->assertNotContains( 'mixed_content', array_column( $result['checks'], 'id' ) );

		// Accents and case do not matter; whole words only.
		$result = $run( '<h2>A</h2><h2>B</h2><img src="a.jpg" alt="a">' . $text . str_repeat( '<p>creme BRULEE</p>', 4 ) . '<p>creme bruleeeee</p>' );
		foreach ( array( 'keyword_density', 'h2_count', 'has_image' ) as $id ) {
			$this->assertTrue( self::check( $result, $id )['passed'], $id );
		}
		$this->assertStringContainsString( '4 times', self::check( $result, 'keyword_density' )['message'] );
		$this->assertFalse( self::check( $run( str_repeat( '<p>creme brulee maison</p>', 60 ) ), 'keyword_density' )['passed'] );

		update_option( 'home', 'https://example.org' );
		$check = self::check( $run( $text . '<img src="http://elsewhere.example/a.jpg" alt="a"><a href="http://elsewhere.example/">b</a>' ), 'mixed_content' );
		$this->assertFalse( $check['passed'] );
		$this->assertTrue( $check['scored'] );
		$this->assertStringContainsString( 'elsewhere.example/a.jpg', $check['message'] );
	}

	/**
	 * Points of the site review about the contents: hidden ones, last post.
	 */
	public function test_site_review_of_the_contents(): void {
		$items = static fn() => array_column( \EoSeo\Site_Audit::run(), null, 'id' );
		$this->assertArrayNotHasKey( 'last_post', $items() );
		$this->assertArrayHasKey( 'php_version', $items() );

		$page = $this->publish();
		Fields::save( 'post', $page->ID, array( 'noindex' => true ) );
		Status::refresh( $page );
		$this->publish(
			array(
				'post_type' => 'post',
				'post_date' => gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ),
			)
		);

		$this->assertStringContainsString( 'Pages (1)', $items()['noindex_contents']['message'] );
		$this->assertStringContainsString( 'post_type=page', $items()['noindex_contents']['view_url'] );
		$this->assertSame( 'warning', $items()['last_post']['status'] );
	}

	/**
	 * Every check is classified in a family.
	 */
	public function test_every_check_has_a_family(): void {
		$families = array_keys( Checks::families() );

		foreach ( Checks::definitions() as $id => $check ) {
			$this->assertContains( $check['family'], $families, $id );
			$this->assertContains( $check['severity'], array( 'problem', 'improve', 'readability' ), $id );
		}
	}

	/**
	 * An almost empty page is red.
	 */
	public function test_almost_empty_page_is_red(): void {
		$result = Checks::run( new Analysis( $this->publish( array( 'post_content' => '<p>Short.</p>' ) ) ) );

		$this->assertSame( Checks::LEVEL_PROBLEM, $result['level'] );
		$this->assertContains( 'content_not_empty', self::failed( $result ) );
	}

	/**
	 * The page of the posts: WordPress lists the posts, the text of the page is never shown.
	 */
	public function test_posts_page_text_is_not_checked(): void {
		$page = $this->publish( array( 'post_content' => '<h1>Old</h1><p>Short.</p><img src="a.jpg">' ) );
		$this->assertContains( 'content_not_empty', self::failed( Checks::run( new Analysis( $page ) ) ) );

		update_option( 'page_for_posts', $page->ID );
		update_option( 'show_on_front', 'page' );
		$result = Checks::run( new Analysis( $page, array( 'fields' => array( 'focus_keyword' => 'news' ) ) ) );
		$ids    = array_column( $result['checks'], 'id' );

		$this->assertSame( Checks::LEVEL_IMPROVE, $result['level'] );
		foreach ( array( 'content_not_empty', 'internal_links', 'keyword_in_intro', 'h1', 'images_alt' ) as $id ) {
			$this->assertNotContains( $id, $ids );
		}
		foreach ( array( 'title_length', 'description_present', 'keyword_in_title' ) as $id ) {
			$this->assertContains( $id, $ids );
		}
		// The reason is shown, and does not count.
		$check = self::check( $result, 'content_length' );
		$this->assertTrue( $check['passed'] );
		$this->assertFalse( $check['scored'] );

		// The setting is ignored by WordPress while the home page shows the posts.
		update_option( 'show_on_front', 'posts' );
		$this->assertContains( 'content_not_empty', self::failed( Checks::run( new Analysis( $page ) ) ) );
	}

	/**
	 * A page that lists contents with a block: no text is required, but the one it has is checked.
	 */
	public function test_page_with_a_list_block(): void {
		$page   = $this->publish( array( 'post_content' => '<!-- wp:query {"queryId":1} --><div class="wp-block-query"></div><!-- /wp:query -->' ) );
		$fields = array( 'focus_keyword' => 'news' );

		$result = Checks::run( new Analysis( $page, array( 'fields' => $fields ) ) );
		$this->assertNotContains( 'content_not_empty', array_column( $result['checks'], 'id' ) );
		$this->assertNotContains( 'keyword_in_intro', array_column( $result['checks'], 'id' ) );
		$this->assertContains( 'h1', array_column( $result['checks'], 'id' ) );

		$result = Checks::run(
			new Analysis(
				$page,
				array(
					'fields'  => $fields,
					'content' => '<p>Our articles.</p>' . $page->post_content,
				)
			)
		);
		$this->assertContains( 'keyword_in_intro', self::failed( $result ) );
	}

	/**
	 * Pages of the shop plugins: the pages they fill, only while the plugin is active; not the terms of sale.
	 */
	public function test_shop_pages(): void {
		$cart  = $this->publish();
		$terms = $this->publish();
		$woo   = $this->publish();
		update_option(
			'wps_page_ids',
			array(
				'cart_id'                    => $cart->ID,
				'my_account_id'              => 0,
				'general_conditions_of_sale' => $terms->ID,
			)
		);
		update_option( 'woocommerce_myaccount_page_id', (string) $woo->ID );
		$this->assertFalse( ( new Analysis( $cart ) )->is_archive );
		$this->assertFalse( ( new Analysis( $woo ) )->is_archive );

		define( 'PLUGIN_WPSHOP_PATH', '/wpshop/' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Constant of WPshop.
		define( 'WC_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Constant of WooCommerce.
		$this->assertTrue( ( new Analysis( $cart ) )->is_archive );
		$this->assertTrue( ( new Analysis( $woo ) )->is_archive );
		$this->assertFalse( ( new Analysis( $terms ) )->is_archive );
		$this->assertContains( 'content_not_empty', self::failed( Checks::run( new Analysis( $terms ) ) ) );
	}

	/**
	 * Other plugins can declare their pages.
	 */
	public function test_archive_page_filter(): void {
		$page = $this->publish();
		add_filter( 'eo_seo_is_archive_page', static fn( bool $archive, \WP_Post $post ): bool => $archive || $post->ID === $page->ID, 10, 2 );

		$this->assertNotContains( 'content_not_empty', self::failed( Checks::run( new Analysis( $page ) ) ) );
	}

	/**
	 * Choosing another page of the posts schedules a new scan.
	 */
	public function test_posts_page_setting_schedules_a_scan(): void {
		$page = $this->publish();
		wp_clear_scheduled_hook( \EoSeo\Site_Scan::BATCH_HOOK );

		update_option( 'page_for_posts', $page->ID );

		$this->assertNotFalse( wp_next_scheduled( \EoSeo\Site_Scan::BATCH_HOOK ) );
	}

	/**
	 * A page hidden from search engines is not evaluated.
	 */
	public function test_noindex(): void {
		$page = $this->publish( array( 'post_content' => '<p>Short.</p>' ) );
		Fields::save( 'post', $page->ID, array( 'noindex' => true ) );

		$result = Checks::run( new Analysis( $page ) );

		$this->assertSame( Checks::LEVEL_NOINDEX, $result['level'] );
		$this->assertSame( 0, $result['total'] );
	}

	/**
	 * Without a focus keyphrase, the keyphrase checks are skipped.
	 */
	public function test_keyword_checks_need_a_keyphrase(): void {
		$page = $this->publish( array( 'post_content' => '<p>' . self::words( 80 ) . '</p>' ) );

		$ids = array_column( Checks::run( new Analysis( $page ) )['checks'], 'id' );
		$this->assertNotContains( 'keyword_in_title', $ids );

		$ids = array_column( Checks::run( new Analysis( $page, array( 'fields' => array( 'focus_keyword' => 'lorem' ) ) ) )['checks'], 'id' );
		$this->assertContains( 'keyword_in_title', $ids );
	}

	/**
	 * Two published pages with the same title (and no custom SEO title) are red.
	 */
	public function test_duplicate_title_is_red(): void {
		$content = '<p>' . self::words( 80 ) . '</p>';
		$this->publish(
			array(
				'post_title'   => 'Our offer',
				'post_content' => $content,
			)
		);
		$page = $this->publish(
			array(
				'post_title'   => 'Our offer',
				'post_content' => $content,
			)
		);

		$result = Checks::run( new Analysis( $page ) );
		$this->assertContains( 'title_unique', self::failed( $result ) );
		$this->assertSame( Checks::LEVEL_PROBLEM, $result['level'] );

		// A custom SEO title solves it.
		$result = Checks::run( new Analysis( $page, array( 'fields' => array( 'title' => 'Our offer for companies' ) ) ) );
		$this->assertNotContains( 'title_unique', self::failed( $result ) );
	}

	/**
	 * Images without an alternative text are counted.
	 */
	public function test_images_without_alt(): void {
		$page = $this->publish( array( 'post_content' => '<p>' . self::words( 80 ) . '</p><img src="a.jpg" alt="A cat"><img src="b.jpg"><img src="c.jpg" alt="">' ) );

		$check = self::check( Checks::run( new Analysis( $page ) ), 'images_alt' );

		$this->assertFalse( $check['passed'] );
		$this->assertStringContainsString( '2', $check['message'] );
	}

	/**
	 * Editor values that are not saved yet are analyzed in place of the stored ones.
	 */
	public function test_unsaved_editor_values(): void {
		$page     = $this->publish( array( 'post_content' => '<p>Short.</p>' ) );
		$analysis = new Analysis( $page, array( 'content' => '<p>' . self::words( 80 ) . '</p>' ) );

		$this->assertSame( 80, $analysis->word_count );
		$this->assertNotContains( 'content_not_empty', self::failed( Checks::run( $analysis ) ) );
		$this->assertSame( '<p>Short.</p>', get_post( $page->ID )->post_content );
	}

	/**
	 * The indicator is stored when a content is saved.
	 */
	public function test_indicator_stored_on_save(): void {
		$page = $this->publish( array( 'post_content' => '<p>Short.</p>' ) );

		$status = Status::get( $page->ID );

		$this->assertSame( Checks::LEVEL_PROBLEM, $status['level'] );
		$this->assertMatchesRegularExpression( '#^\d+/\d+$#', $status['points'] );
		$this->assertContains( 'content_not_empty', array_column( $status['issues'], 'id' ) );
	}

	/**
	 * Words are counted in every language that uses spaces.
	 */
	public function test_count_words(): void {
		$this->assertSame( 0, Analysis::count_words( '' ) );
		$this->assertSame( 5, Analysis::count_words( "L'été, à Paris : 25 °C !" ) );
		$this->assertSame( 3, Analysis::count_words( 'Grüße aus Köln' ) );
	}

	/**
	 * Sentences end with . ! ? or …
	 */
	public function test_sentences(): void {
		$this->assertSame( array( 'One.', 'Two!', 'Three?', 'Four…', 'Five' ), Analysis::sentences( 'One. Two! Three? Four… Five' ) );
	}

	/**
	 * The focus keyphrase is found whatever the case and the accents.
	 */
	public function test_contains_keyword(): void {
		$analysis = new Analysis( $this->publish(), array( 'fields' => array( 'focus_keyword' => 'Évaluation des risques' ) ) );

		$this->assertTrue( $analysis->contains_keyword( 'Notre <strong>EVALUATION   des risques</strong> professionnels' ) );
		$this->assertFalse( $analysis->contains_keyword( 'Évaluation de risques' ) );
	}

	/**
	 * IDs of the failed checks.
	 *
	 * @param array<string, mixed> $result Result of Checks::run().
	 * @return string[]
	 */
	private static function failed( array $result ): array {
		return array_column( array_filter( $result['checks'], static fn( $check ) => ! $check['passed'] ), 'id' );
	}

	/**
	 * One check of a result.
	 *
	 * @param array<string, mixed> $result Result of Checks::run().
	 * @param string               $id     Check ID.
	 * @return array<string, mixed>
	 */
	private static function check( array $result, string $id ): array {
		foreach ( $result['checks'] as $check ) {
			if ( $id === $check['id'] ) {
				return $check;
			}
		}
		self::fail( "Check $id not found." );
	}
}
