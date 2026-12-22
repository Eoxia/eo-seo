<?php
/**
 * Settings: opening hours, partial updates, switches shown the other way round.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Admin\Ui;
use EoSeo\Schema;
use EoSeo\Settings;

/**
 * Settings.
 */
final class SettingsTest extends TestCase {

	/**
	 * Ranges sent by an ability: times normalized and sorted, invalid ranges dropped.
	 */
	public function test_hours_from_a_list(): void {
		$hours = Settings::sanitize_hours(
			array(
				'monday'  => array(
					array(
						'opens'  => '14:00',
						'closes' => '18:00',
					),
					array(
						'opens'  => '9:00',
						'closes' => '12h00',
					),
					array(
						'opens'  => '25:00',
						'closes' => '26:00',
					),
					array(
						'opens'  => '10:00',
						'closes' => '10:00',
					),
					array( 'opens' => '10:00' ),
				),
				'friday'  => array(
					array(
						'opens'  => '18:00',
						'closes' => '02:00',
					),
				),
				'holiday' => array(
					array(
						'opens'  => '09:00',
						'closes' => '12:00',
					),
				),
			)
		);

		$this->assertSame( Settings::DAYS, array_keys( $hours ) );
		$this->assertSame(
			array(
				array(
					'opens'  => '09:00',
					'closes' => '12:00',
				),
				array(
					'opens'  => '14:00',
					'closes' => '18:00',
				),
			),
			$hours['monday']
		);
		$this->assertSame(
			array(
				array(
					'opens'  => '18:00',
					'closes' => '02:00',
				),
			),
			$hours['friday'],
			'Past midnight.'
		);
		$this->assertSame( array(), $hours['sunday'] );
	}

	/**
	 * Ranges of the settings form: a closed day keeps nothing, empty slots are dropped.
	 */
	public function test_hours_from_the_form(): void {
		$hours = Settings::sanitize_hours(
			array(
				'monday'  => array(
					'open'   => '1',
					'ranges' => array(
						array(
							'opens'  => '08:30',
							'closes' => '17:30',
						),
						array(
							'opens'  => '',
							'closes' => '',
						),
					),
				),
				'tuesday' => array(
					'open'   => '0',
					'ranges' => array(
						array(
							'opens'  => '08:30',
							'closes' => '17:30',
						),
					),
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'opens'  => '08:30',
					'closes' => '17:30',
				),
			),
			$hours['monday']
		);
		$this->assertSame( array(), $hours['tuesday'] );
	}

	/**
	 * At most MAX_RANGES ranges a day.
	 */
	public function test_hours_are_capped(): void {
		$ranges = array();
		for ( $hour = 8; $hour < 18; $hour += 2 ) {
			$ranges[] = array(
				'opens'  => sprintf( '%02d:00', $hour ),
				'closes' => sprintf( '%02d:30', $hour ),
			);
		}

		$this->assertCount( Settings::MAX_RANGES, Settings::sanitize_hours( array( 'monday' => $ranges ) )['monday'] );
	}

	/**
	 * A day sent by the AI replaces its ranges (never merged range by range); other days are kept.
	 */
	public function test_partial_update_replaces_the_ranges_of_a_day(): void {
		Settings::update(
			array(
				'identity' => array(
					'type'  => 'local_business',
					'hours' => array(
						'monday'  => array(
							array(
								'opens'  => '09:00',
								'closes' => '12:00',
							),
							array(
								'opens'  => '14:00',
								'closes' => '18:00',
							),
						),
						'tuesday' => array(
							array(
								'opens'  => '09:00',
								'closes' => '18:00',
							),
						),
					),
				),
			)
		);
		Settings::update(
			array(
				'identity' => array(
					'hours' => array(
						'monday'  => array(
							array(
								'opens'  => '10:00',
								'closes' => '16:00',
							),
						),
						'tuesday' => array(),
					),
				),
			)
		);
		Settings::update( array( 'identity' => array() ) );

		$identity = Settings::get( 'identity' );
		$this->assertSame( 'local_business', $identity['type'] );
		$this->assertSame(
			array(
				array(
					'opens'  => '10:00',
					'closes' => '16:00',
				),
			),
			$identity['hours']['monday']
		);
		$this->assertSame( array(), $identity['hours']['tuesday'], 'An empty list closes the day.' );
	}

	/**
	 * Settings stored before the opening hours existed get closed days.
	 */
	public function test_hours_default(): void {
		$stored = get_option( Settings::OPTION, array() );
		unset( $stored['identity']['hours'] );
		update_option( Settings::OPTION, $stored );
		Settings::flush();

		$this->assertSame( array_fill_keys( Settings::DAYS, array() ), Settings::get( 'identity' )['hours'] );
	}

	/**
	 * Days with the same ranges share their OpeningHoursSpecification.
	 */
	public function test_opening_hours_specification(): void {
		$week  = array(
			array(
				'opens'  => '09:00',
				'closes' => '12:00',
			),
			array(
				'opens'  => '14:00',
				'closes' => '18:00',
			),
		);
		$specs = Schema::opening_hours(
			array(
				'monday'   => $week,
				'tuesday'  => $week,
				'friday'   => $week,
				'saturday' => array(
					array(
						'opens'  => '09:00',
						'closes' => '12:00',
					),
				),
				'sunday'   => array(),
			)
		);

		$this->assertSame(
			array(
				array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => array( 'Monday', 'Tuesday', 'Friday' ),
					'opens'     => '09:00',
					'closes'    => '12:00',
				),
				array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => array( 'Monday', 'Tuesday', 'Friday' ),
					'opens'     => '14:00',
					'closes'    => '18:00',
				),
				array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => array( 'Saturday' ),
					'opens'     => '09:00',
					'closes'    => '12:00',
				),
			),
			$specs
		);
	}

	/**
	 * The hours are in the structured data of a local business only.
	 */
	public function test_hours_in_the_graph(): void {
		$hours = array(
			'monday' => array(
				array(
					'opens'  => '09:00',
					'closes' => '18:00',
				),
			),
		);
		Settings::update( array( 'identity' => array( 'hours' => $hours ) ) );
		$this->go_to( home_url( '/' ) );
		$this->assertArrayNotHasKey( 'openingHoursSpecification', Schema::graph()[0] );

		Settings::update( array( 'identity' => array( 'type' => 'local_business' ) ) );
		$identity = Schema::graph()[0];
		$this->assertSame( 'LocalBusiness', $identity['@type'] );
		$this->assertSame( array( 'Monday' ), $identity['openingHoursSpecification'][0]['dayOfWeek'] );
	}

	/**
	 * A "Show…" switch over a "noindex" setting: on when the setting is off, and it posts the
	 * stored value (on = 0, off = 1).
	 */
	public function test_reversed_switch(): void {
		ob_start();
		Ui::toggle( 'eo_seo_settings[noindex_search]', true, 'Show the internal search results', '', true );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'type="hidden" name="eo_seo_settings[noindex_search]" value="1"', $html );
		$this->assertMatchesRegularExpression( '/type="checkbox"[^>]+value="0"\s*\/>/', $html, 'Off: noindex is on.' );

		ob_start();
		Ui::toggle( 'eo_seo_settings[noindex_search]', false, 'Show the internal search results', '', true );
		$this->assertMatchesRegularExpression( "/type=\"checkbox\"[^>]+value=\"0\"\\s*checked='checked'/", (string) ob_get_clean() );

		// What the form posts is stored as is.
		$this->assertFalse( Settings::sanitize_value( 'noindex_search', '0', true ) );
		$this->assertTrue( Settings::sanitize_value( 'noindex_search', '1', false ) );
	}

	/**
	 * Every switch of the settings is positive: on shows or keeps, off removes or hides.
	 * Each case: setting, value posted when the switch is off, stored value expected.
	 */
	public function test_positive_switches_store_the_right_value(): void {
		$settings = Settings::all(); // Variables of the view.
		$option   = Settings::OPTION;
		ob_start();
		require EO_SEO_DIR . 'admin/views/settings-tools.php';
		$html = (string) ob_get_clean();
		$this->assertMatchesRegularExpression( '/name="eo_seo_settings\[delete_data\]" value="1"/', $html, 'Off posts "delete the data".' );
		$this->assertMatchesRegularExpression( "/type=\"checkbox\"[^>]+delete_data\][^>]+value=\"0\"\\s*checked='checked'/", $html, 'Kept by default.' );

		$current = Settings::all();
		$saved   = Settings::sanitize_input(
			array(
				'_tab'    => 'indexing',
				'cleanup' => array(
					'extra_feeds'   => '0', // Shown (on).
					'head_links'    => '1', // Removed (off).
					'replytocom'    => '1', // Nofollow (off).
					'comment_pages' => '0', // Shown (on).
				),
			) + array_intersect_key( $current, array_flip( Settings::TABS['indexing'] ) )
		);
		$this->assertSame(
			array(
				'extra_feeds'   => false,
				'head_links'    => true,
				'replytocom'    => true,
				'comment_pages' => false,
			),
			$saved['cleanup']
		);
	}

	/**
	 * The noindex field of the contents and terms is a "Show to search engines" switch.
	 */
	public function test_noindex_field_is_a_positive_switch(): void {
		ob_start();
		Ui::field( 'noindex', \EoSeo\Fields::all()['noindex'], true );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Show to search engines', $html );
		$this->assertStringContainsString( 'type="hidden" name="eo_seo[noindex]" value="1"', $html );
		$this->assertDoesNotMatchRegularExpression( '/checked=/', $html, 'In noindex: the switch is off.' );
	}

	/**
	 * Settings saved by code: the missing ones keep their value (nothing is turned off by accident).
	 */
	public function test_partial_settings_keep_the_others(): void {
		$before = Settings::all();

		$this->assertSame( $before, Settings::sanitize_input( array() ) );

		$saved = Settings::sanitize_input( array( 'index' => array( 'post_types' => array( 'page' => false ) ) ) );
		$this->assertFalse( $saved['index']['post_types']['page'] );
		$this->assertTrue( $saved['index']['post_types']['post'] );
		$this->assertSame( $before['not_found_retention'], $saved['not_found_retention'] );
	}

	/**
	 * Saving again and again does not damage the variables of the templates.
	 */
	public function test_variables_survive_the_saving(): void {
		$templates = Settings::defaults()['templates'];

		$once  = Settings::sanitize_value( 'templates', $templates, $templates );
		$twice = Settings::sanitize_value( 'templates', $once, $templates );

		$this->assertSame( $templates, $twice );
		$this->assertSame( '%date% %sep% %sitename%', $twice['date']['title'] );
	}
}
