<?php
/**
 * Log of the actions and periodic report.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Activity_Log;
use EoSeo\Admin\Report_Page;
use EoSeo\Fields;
use EoSeo\Google\Connection;
use EoSeo\Google\Stats;
use EoSeo\Not_Found_Log;
use EoSeo\Periodic_Report;
use EoSeo\Proposals;
use EoSeo\Redirections;
use EoSeo\Settings;

/**
 * What is noted, periods, figures, email and screens.
 */
final class PeriodicReportTest extends TestCase {

	/**
	 * Runs before each test.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::$admin_id );
		Activity_Log::flush();
		delete_option( Activity_Log::OPTION );
		reset_phpmailer_instance();
	}

	/**
	 * Turns the report on.
	 *
	 * @param array<string, mixed> $report Settings.
	 */
	private static function configure( array $report = array() ): void {
		update_option(
			Settings::OPTION,
			array(
				'report' => $report + array(
					'frequency'  => 'monthly',
					'search'     => '1',
					'analytics'  => '1',
					'actions'    => '1',
					'recipients' => '',
				),
			)
		);
	}

	/**
	 * Entries of the log, after the end of the request.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function log(): array {
		Activity_Log::flush();

		return Activity_Log::all();
	}

	/**
	 * Fields changed by a person, then by a proposal of the AI.
	 */
	public function test_fields(): void {
		$page = $this->publish( array( 'post_title' => 'Services & prix' ) );
		update_post_meta( $page->ID, '_other_plugin', 'x' );
		update_post_meta( $page->ID, Fields::STATUS_META, 'good' );
		$this->assertSame( array(), self::log() );

		Fields::save(
			'post',
			$page->ID,
			array(
				'title'       => 'A',
				'description' => 'B',
			)
		);
		self::log();
		Fields::save( 'post', $page->ID, array( 'canonical' => home_url( '/a/' ) ) );
		$log = self::log();
		$this->assertCount( 1, $log, 'Saves in a row: one action.' );
		$this->assertSame( array( 'title', 'description', 'canonical' ), $log[0]['fields'] );
		$this->assertStringContainsString( 'Services & prix (SEO title', Activity_Log::describe( $log[0] )['detail'] );

		Proposals::apply( Proposals::propose_fields( 'post', $page->ID, array( 'title' => 'C' ) ) );
		$log = self::log();
		$this->assertCount( 2, $log );
		$this->assertTrue( $log[1]['ai'] );
		$this->assertStringContainsString( 'from the AI', Activity_Log::describe( $log[1] )['author'] );

		// A deleted content takes its fields with it: not an action.
		wp_delete_post( $page->ID, true );
		$this->assertCount( 2, self::log() );
	}

	/**
	 * Redirections and 404 errors; an import is one entry.
	 */
	public function test_redirections_and_not_found(): void {
		Not_Found_Log::log( '/old' );
		Not_Found_Log::log( '/older' );
		Not_Found_Log::update_urls( array( '/old', '/older' ), 'ignored' );
		Not_Found_Log::update_urls( array( '/old' ), 'new' );
		Redirections::save( Redirections::validate( '/a/', '/b/' ), 'manual' );
		Redirections::import_csv( "/c/,/d/\n/e/,/f/" );

		$texts = array_map( array( Activity_Log::class, 'describe' ), self::log() );
		$this->assertSame( array( '404 errors ignored', 'Redirection created', 'Redirections imported' ), array_column( $texts, 'action' ) );
		$this->assertSame( array( '2 addresses', '/a → /b/', '2 redirections' ), array_column( $texts, 'detail' ) );
	}

	/**
	 * Last complete period of each frequency.
	 */
	public function test_periods(): void {
		$period = static fn( string $frequency, string $today ) => array_values( Periodic_Report::period( $frequency, new \DateTimeImmutable( $today . ' 15:00', new \DateTimeZone( 'Europe/Paris' ) ) ) );

		$this->assertSame( array( '2026-12-14', '2026-12-20', '2026-12-07', '2026-12-13' ), $period( 'weekly', '2026-12-23' ) );
		$this->assertSame( array( '2026-12-14', '2026-12-20', '2026-12-07', '2026-12-13' ), $period( 'weekly', '2026-12-21' ) );
		$this->assertSame( array( '2026-02-01', '2026-02-28', '2026-01-01', '2026-01-31' ), $period( 'monthly', '2026-03-31' ) );
		$this->assertSame( array( '2025-12-01', '2025-12-31', '2025-11-01', '2025-11-30' ), $period( 'monthly', '2026-01-01' ) );
		$this->assertSame( array( '2025-10-01', '2025-12-31', '2025-07-01', '2025-09-30' ), $period( 'quarterly', '2026-02-10' ) );
	}

	/**
	 * Nothing by default; then one report per period, sent once.
	 */
	public function test_scheduled_report(): void {
		Periodic_Report::run();
		$this->assertSame( array(), Periodic_Report::all() );

		// The weekly period ended 1 to 7 days ago: on the first days, the figures are awaited.
		self::configure( array( 'recipients' => 'a@example.org; wrong, b@example.org' ) );
		$this->assertSame( array( 'a@example.org', 'b@example.org' ), Periodic_Report::recipients() );
		$ready = (int) current_datetime()->format( 'j' ) > Stats::DELAY + 1;
		Periodic_Report::run();
		Periodic_Report::run();
		$this->assertCount( $ready ? 1 : 0, Periodic_Report::all() );
		$this->assertCount( $ready ? 1 : 0, tests_retrieve_phpmailer_instance()->mock_sent );

		// Deleted: not written again.
		foreach ( Periodic_Report::all() as $report ) {
			Periodic_Report::delete( $report['id'] );
		}
		Periodic_Report::run();
		$this->assertSame( array(), Periodic_Report::all() );
	}

	/**
	 * Figures of the period, comparison only when the period before is complete.
	 */
	public function test_search_figures(): void {
		self::configure( array( 'frequency' => 'weekly' ) );
		Connection::save( array( 'property' => 'https://example.org/' ) );
		$day  = static fn( int $ago ): string => current_datetime()->modify( "-$ago days" )->format( 'Y-m-d' );
		$rows = array();
		foreach ( array(
			5  => array( 30, 100, 2 ),
			6  => array( 10, 300, 6 ),
			10 => array( 20, 200, 5 ),
			14 => array( 0, 10, 9 ),
		) as $ago => $figures ) {
			$rows[] = array_merge( array( $day( $ago ), 'https://example.org/é', md5( 'a' ), 0 ), $figures );
		}
		update_option(
			Stats::SYNC_OPTION,
			array(
				'time'  => time(),
				'until' => $day( 3 ),
			)
		);
		Stats::insert( Stats::pages_table(), 'day, url, url_hash, post_id, clicks, impressions, position', '%s, %s, %s, %d, %d, %d, %f', $rows );

		$report = Periodic_Report::generate_now();
		$this->assertSame( array( 40, 400, 5.0 ), array( $report['search']['current']['clicks'], $report['search']['current']['impressions'], $report['search']['current']['position'] ) );
		$this->assertSame( 20, $report['search']['previous']['clicks'] );
		$sections = Periodic_Report::sections( $report );
		$this->assertSame( '▲ 100 %', $sections[0]['figures'][0]['change'] );
		$this->assertSame( '40', $sections[1]['rows'][0][1] );

		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day = %s', Stats::pages_table(), $day( 14 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertNull( Periodic_Report::generate_now()['search']['previous'] );
	}

	/**
	 * Email, screens, and a value typed by a stranger that is escaped.
	 */
	public function test_email_and_screens(): void {
		self::configure( array( 'analytics' => '' ) );
		Redirections::save( Redirections::validate( '/a/', '/b/' ), 'manual' );
		Activity_Log::flush();
		$log              = Activity_Log::all();
		$log[0]['source'] = '/<script>alert(1)</script>';
		$log[0]['time']   = time() - DAY_IN_SECONDS;
		update_option( Activity_Log::OPTION, $log );

		$report = Periodic_Report::generate_now();
		$this->assertArrayNotHasKey( 'analytics', $report );
		$this->assertCount( 0, tests_retrieve_phpmailer_instance()->mock_sent, 'Asked by a person: not sent.' );

		$this->assertTrue( Periodic_Report::send( $report ) );
		$mail = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertStringContainsString( 'text/html', $mail->header );
		$this->assertStringContainsString( 'Redirection created', $mail->body );
		$this->assertStringNotContainsString( '<script>', $mail->body );
		$this->assertGreaterThan( 0, Periodic_Report::get( $report['id'] )['sent'] );

		ob_start();
		Report_Page::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Redirection created', $html );
		$this->assertStringNotContainsString( '<script>', $html );
	}

	/**
	 * The AI cannot choose who gets the reports.
	 */
	public function test_not_for_the_ai(): void {
		$this->assertSame(
			array(),
			Settings::update(
				array(
					'report' => array(
						'frequency'  => 'weekly',
						'recipients' => 'stranger@example.com',
					),
				)
			)
		);
		$this->assertSame( 'off', Periodic_Report::settings()['frequency'] );
	}
}
