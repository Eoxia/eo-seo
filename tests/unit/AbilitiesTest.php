<?php
/**
 * Abilities served to the AI by EO Tools.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Fields;
use EoSeo\Settings;

/**
 * Abilities and settings changed by the AI.
 */
final class AbilitiesTest extends TestCase {

	/**
	 * Names and risk levels of the abilities.
	 *
	 * @return array<string, string>
	 */
	private static function expected(): array {
		return array(
			'eo-seo/audit-site'           => 'read',
			'eo-seo/audit-post'           => 'read',
			'eo-seo/list-issues'          => 'read',
			'eo-seo/list-404'             => 'read',
			'eo-seo/list-opportunities'   => 'read',
			'eo-seo/get-google-stats'     => 'read',
			'eo-seo/get-settings'         => 'read',
			'eo-seo/update-draft-seo'     => 'write',
			'eo-seo/propose-seo'          => 'sensitive',
			'eo-seo/propose-redirections' => 'sensitive',
			'eo-seo/propose-404'          => 'sensitive',
			'eo-seo/update-settings'      => 'sensitive',
		);
	}

	/**
	 * The abilities are registered, private to MCP, with their risk level for EO Tools.
	 */
	public function test_registered(): void {
		foreach ( self::expected() as $name => $risk ) {
			$ability = wp_get_ability( $name );
			$this->assertNotNull( $ability, $name );

			$meta = $ability->get_meta();
			$this->assertFalse( $meta['mcp']['public'], $name );
			$this->assertSame( $risk, $meta['eo_tools']['risk'], $name );
			$this->assertSame( 'eo-seo', $ability->get_category(), $name );
		}
	}

	/**
	 * The AI writes the SEO fields of a draft, never of a published content.
	 */
	public function test_update_draft_seo_refuses_live_contents(): void {
		$ability = wp_get_ability( 'eo-seo/update-draft-seo' );

		$draft  = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$result = $ability->execute(
			array(
				'id'     => $draft,
				'fields' => array( 'description' => 'Written by the AI.' ),
			)
		);
		$this->assertIsArray( $result );
		$this->assertSame( 'Written by the AI.', Fields::get_post_values( $draft )['description'] );

		$live   = $this->publish();
		$result = $ability->execute(
			array(
				'id'     => $live->ID,
				'fields' => array( 'description' => 'Written by the AI.' ),
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( '', Fields::get_post_values( $live->ID )['description'] );
	}

	/**
	 * Without the right capability, the abilities cannot run.
	 */
	public function test_permissions(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertWPError( wp_get_ability( 'eo-seo/update-settings' )->execute( array( 'settings' => array( 'separator' => '|' ) ) ) );
		$this->assertSame( '–', Settings::get( 'separator' ) );
	}

	/**
	 * Settings changed by the AI are logged with their old value; the deletion of the data stays human.
	 */
	public function test_settings_update_is_logged(): void {
		$made = Settings::update(
			array(
				'separator'   => '|',
				'delete_data' => true,
				'unknown'     => 'x',
			)
		);

		$this->assertSame( array( 'separator' ), array_keys( $made ) );
		$this->assertSame( '|', Settings::get( 'separator' ) );
		$this->assertFalse( Settings::get( 'delete_data' ) );
		$this->assertSame(
			array(
				'before' => '–',
				'after'  => '|',
			),
			Settings::get_log()[0]['changes']['separator']
		);
	}

	/**
	 * Partial nested settings keep the other sub-keys.
	 */
	public function test_partial_nested_settings(): void {
		Settings::update( array( 'identity' => array( 'name' => 'Eoxia' ) ) );
		Settings::update( array( 'identity' => array( 'city' => 'Albi' ) ) );

		$identity = Settings::get( 'identity' );
		$this->assertSame( 'Eoxia', $identity['name'] );
		$this->assertSame( 'Albi', $identity['city'] );
		$this->assertSame( 'organization', $identity['type'] );
	}
}
