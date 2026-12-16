<?php
/**
 * Base class of the EO SEO tests.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

/**
 * Pretty permalinks and an administrator by default; helpers shared by the tests.
 */
abstract class TestCase extends \WP_UnitTestCase {

	/**
	 * Administrator of the tests.
	 */
	protected static int $admin_id;

	/**
	 * Creates the shared fixtures.
	 *
	 * @param \WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( \WP_UnitTest_Factory $factory ): void {
		self::$admin_id = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * Runs before each test.
	 */
	public function set_up(): void {
		parent::set_up();
		// The settings are cached for the request: the option itself is rolled back after each test.
		\EoSeo\Settings::flush();
		$this->set_permalink_structure( '/%postname%/' );
		wp_set_current_user( self::$admin_id );
	}

	/**
	 * Creates a published page or post.
	 *
	 * @param array<string, mixed> $args Arguments of wp_insert_post().
	 */
	protected function publish( array $args = array() ): \WP_Post {
		return get_post(
			self::factory()->post->create(
				$args + array(
					'post_type'   => 'page',
					'post_status' => 'publish',
				)
			)
		);
	}

	/**
	 * Text of a number of words.
	 *
	 * @param int    $words Number of words.
	 * @param string $word  Repeated word.
	 */
	protected static function words( int $words, string $word = 'lorem' ): string {
		return trim( str_repeat( $word . ' ', $words ) );
	}
}
