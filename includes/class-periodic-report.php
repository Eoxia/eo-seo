<?php
/**
 * Periodic SEO report.
 *
 * @package EoSeo
 */

namespace EoSeo;

use EoSeo\Google\Analytics;
use EoSeo\Google\Connection;
use EoSeo\Google\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Every week, month or quarter: figures of Search Console and Analytics, actions made on the site,
 * state of the contents. Written by the nightly maintenance from the copies kept on the site (no
 * request to Google here), kept in one option, read on the "Reports" screen and sent by email.
 *
 * Only the figures are stored: the texts are written when the report is read, in the language of
 * the reader.
 */
final class Periodic_Report {

	/**
	 * Option holding the reports, newest first.
	 */
	public const OPTION = 'eo_seo_reports';

	/**
	 * Frequencies.
	 */
	public const FREQUENCIES = array( 'off', 'weekly', 'monthly', 'quarterly' );

	/**
	 * Reports kept.
	 */
	private const MAX = 24;

	/**
	 * Rows of each table.
	 */
	private const ROWS = 10;

	/**
	 * Actions listed.
	 */
	private const ACTIONS = 100;

	/**
	 * Option holding the last period handled, so that a deleted report does not come back.
	 */
	public const LAST_OPTION = 'eo_seo_report_last';

	/**
	 * Settings of the report.
	 *
	 * @return array{frequency: string, search: bool, analytics: bool, actions: bool, recipients: string}
	 */
	public static function settings(): array {
		return (array) Settings::get( 'report' );
	}

	/**
	 * Last complete period of a frequency, and the one before.
	 *
	 * @param string             $frequency weekly, monthly or quarterly.
	 * @param \DateTimeImmutable $today     Today, in the timezone of the site.
	 * @return array{start: string, end: string, previous_start: string, previous_end: string} Days.
	 */
	public static function period( string $frequency, \DateTimeImmutable $today ): array {
		$today = $today->setTime( 0, 0 );
		if ( 'weekly' === $frequency ) {
			$next = $today->modify( '-' . ( (int) $today->format( 'N' ) - 1 ) . ' days' );
			$step = '-7 days';
		} elseif ( 'quarterly' === $frequency ) {
			$month = 3 * intdiv( (int) $today->format( 'n' ) - 1, 3 ) + 1;
			$next  = $today->setDate( (int) $today->format( 'Y' ), $month, 1 );
			$step  = '-3 months';
		} else {
			$next = $today->modify( 'first day of this month' );
			$step = '-1 month';
		}

		$start = $next->modify( $step );

		return self::days( $start->modify( $step ), $start, $next );
	}

	/**
	 * Last days with data, for a report asked now.
	 *
	 * @param string $frequency Frequency (off: 28 days).
	 * @return array{start: string, end: string, previous_start: string, previous_end: string} Days.
	 */
	private static function rolling_period( string $frequency ): array {
		$length = array(
			'weekly'    => 7,
			'quarterly' => 91,
		)[ $frequency ] ?? 28;
		// The day after the last one: today is not over.
		$next  = current_datetime()->setTime( 0, 0 );
		$start = $next->modify( "-$length days" );

		return self::days( $start->modify( "-$length days" ), $start, $next );
	}

	/**
	 * Days of a period and of the one before.
	 *
	 * @param \DateTimeImmutable $previous First day of the period before.
	 * @param \DateTimeImmutable $start    First day of the period.
	 * @param \DateTimeImmutable $next     First day after the period.
	 * @return array{start: string, end: string, previous_start: string, previous_end: string}
	 */
	private static function days( \DateTimeImmutable $previous, \DateTimeImmutable $start, \DateTimeImmutable $next ): array {
		return array(
			'start'          => $start->format( 'Y-m-d' ),
			'end'            => $next->modify( '-1 day' )->format( 'Y-m-d' ),
			'previous_start' => $previous->format( 'Y-m-d' ),
			'previous_end'   => $start->modify( '-1 day' )->format( 'Y-m-d' ),
		);
	}

	/**
	 * Nightly: writes and sends the report of the last complete period, once. It waits for the
	 * figures of its last days, which Google gives with a few days of delay.
	 */
	public static function run(): void {
		$frequency = self::settings()['frequency'];
		if ( 'off' === $frequency ) {
			return;
		}

		$today  = current_datetime();
		$period = self::period( $frequency, $today );
		$key    = $frequency . ':' . $period['end'];
		$ready  = new \DateTimeImmutable( $period['end'], wp_timezone() );
		if ( get_option( self::LAST_OPTION ) === $key || $today < $ready->modify( '+' . ( Stats::DELAY + 1 ) . ' days' ) ) {
			return;
		}

		// Marked first: an email that fails must not write the same report every night.
		update_option( self::LAST_OPTION, $key, false );
		self::send( self::generate( $period, $frequency ) );
	}

	/**
	 * Report of the last days, asked by a person. Not sent.
	 *
	 * @return array<string, mixed>
	 */
	public static function generate_now(): array {
		$frequency = self::settings()['frequency'];

		return self::generate( self::rolling_period( $frequency ), $frequency, true );
	}

	/**
	 * Collects the figures of a period and keeps the report.
	 *
	 * @param array{start: string, end: string, previous_start: string, previous_end: string} $period    Days.
	 * @param string                                                                          $frequency Frequency.
	 * @param bool                                                                            $manual    Asked by a person.
	 * @return array<string, mixed> Report.
	 */
	private static function generate( array $period, string $frequency, bool $manual = false ): array {
		$settings = self::settings();
		$zone     = wp_timezone();
		$report   = $period + array(
			'id'        => strtolower( wp_generate_password( 12, false ) ),
			'time'      => time(),
			'frequency' => $frequency,
			'manual'    => $manual,
			'sent'      => 0,
			'levels'    => Status::count_by_level(),
			'not_found' => Not_Found_Log::count_new(),
		);

		if ( $settings['search'] ) {
			$report['search'] = self::search( $period );
		}
		if ( $settings['analytics'] ) {
			$report['analytics'] = Analytics::for_site();
		}
		if ( $settings['actions'] ) {
			$entries           = Activity_Log::between(
				( new \DateTimeImmutable( $period['start'], $zone ) )->getTimestamp(),
				( new \DateTimeImmutable( $period['end'] . ' 23:59:59', $zone ) )->getTimestamp()
			);
			$report['actions'] = array(
				'total' => count( $entries ),
				'list'  => array_slice( $entries, 0, self::ACTIONS ),
			);
		}

		update_option( self::OPTION, array_slice( array_merge( array( $report ), self::all() ), 0, self::MAX ), false );

		return $report;
	}

	/**
	 * Search Console figures of the period, from the copy kept on the site.
	 *
	 * @param array{start: string, end: string, previous_start: string, previous_end: string} $period Days.
	 * @return array<string, mixed>|null Null when there is no figure.
	 */
	private static function search( array $period ): ?array {
		$state = Stats::state();
		if ( ! $state['time'] || '' === Connection::data()['property'] ) {
			return null;
		}

		// Compared only when the copy covers both periods entirely.
		$first    = Stats::first_day();
		$current  = Stats::site_totals( $period['start'], $period['end'] );
		$previous = '' !== $first && $first <= $period['previous_start'] ? Stats::site_totals( $period['previous_start'], $period['previous_end'] ) : null;

		return array(
			'current'       => $current,
			'previous'      => $previous,
			'until'         => min( $period['end'], $state['until'] ),
			'pages'         => Stats::top_pages( $period['start'], $period['end'], self::ROWS ),
			'queries'       => Stats::top_queries( self::ROWS ),
			'queries_start' => $state['queries_start'],
			'queries_end'   => $state['queries_end'],
		);
	}

	/**
	 * Reports, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$reports = get_option( self::OPTION, array() );

		return is_array( $reports ) ? $reports : array();
	}

	/**
	 * One report.
	 *
	 * @param string $id ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $id ): ?array {
		foreach ( self::all() as $report ) {
			if ( $id === $report['id'] ) {
				return $report;
			}
		}

		return null;
	}

	/**
	 * Deletes a report.
	 *
	 * @param string $id ID.
	 */
	public static function delete( string $id ): void {
		update_option( self::OPTION, array_values( array_filter( self::all(), static fn( array $report ): bool => $id !== $report['id'] ) ), false );
	}

	/**
	 * People who get the report: the addresses of the settings, else the one of the site.
	 *
	 * @return string[]
	 */
	public static function recipients(): array {
		$emails = array_filter( array_map( 'trim', explode( ',', self::settings()['recipients'] ) ), 'is_email' );

		return $emails ? array_values( $emails ) : array( (string) get_option( 'admin_email' ) );
	}

	/**
	 * Emails a report, in the language of the site.
	 *
	 * @param array<string, mixed> $report Report.
	 * @return bool Whether WordPress sent it.
	 */
	public static function send( array $report ): bool {
		$switched = switch_to_locale( get_locale() );
		$site     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$title    = self::title( $report );
		$sections = self::sections( $report );
		$url      = Admin\Admin::page_url( 'eo-seo-report', array( 'report' => $report['id'] ) );

		ob_start();
		include EO_SEO_DIR . 'admin/views/report-email.php';
		$body = (string) ob_get_clean();

		$sent = wp_mail(
			self::recipients(),
			/* translators: 1: site name, 2: period, e.g. "SEO report from March 1 to March 31". */
			sprintf( __( '[%1$s] %2$s', 'eo-seo' ), $site, $title ),
			$body,
			array( 'Content-Type: text/html; charset=UTF-8' )
		);
		if ( $switched ) {
			restore_previous_locale();
		}

		if ( $sent ) {
			$reports = self::all();
			foreach ( $reports as &$stored ) {
				if ( $stored['id'] === $report['id'] ) {
					$stored['sent'] = time();
				}
			}
			unset( $stored );
			update_option( self::OPTION, $reports, false );
		}

		return $sent;
	}

	/**
	 * Title of a report.
	 *
	 * @param array<string, mixed> $report Report.
	 */
	public static function title( array $report ): string {
		/* translators: 1: first day, 2: last day. */
		return sprintf( __( 'SEO report from %1$s to %2$s', 'eo-seo' ), self::day( $report['start'] ), self::day( $report['end'] ) );
	}

	/**
	 * A day, in the format of the site.
	 *
	 * @param string $day Day (Y-m-d).
	 */
	private static function day( string $day ): string {
		return '' === $day ? '–' : (string) wp_date( get_option( 'date_format' ), (int) strtotime( $day . ' 12:00 UTC' ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * The report ready to show, on the screen and in the email.
	 *
	 * @param array<string, mixed> $report Report.
	 * @return array<int, array{title: string, text: string, figures: array<int, array{label: string, value: string, change: string}>, head: string[], rows: array<int, string[]>}>
	 */
	public static function sections( array $report ): array {
		$sections = array();
		if ( array_key_exists( 'search', $report ) ) {
			$sections = self::search_sections( $report['search'] );
		}
		if ( array_key_exists( 'analytics', $report ) ) {
			$sections[] = self::analytics_section( $report['analytics'] );
		}
		if ( array_key_exists( 'actions', $report ) ) {
			$sections[] = self::actions_section( $report['actions'] );
		}

		$figures = array();
		foreach ( Checks::levels() as $level => $label ) {
			$figures[] = self::figure( $label, number_format_i18n( $report['levels'][ $level ] ?? 0 ) );
		}
		$figures[]  = self::figure( __( '404 errors to handle', 'eo-seo' ), number_format_i18n( $report['not_found'] ) );
		$sections[] = self::section(
			__( 'State of the site', 'eo-seo' ),
			/* translators: %s: date. */
			sprintf( __( 'Published contents by SEO level, on %s.', 'eo-seo' ), wp_date( get_option( 'date_format' ), $report['time'] ) ),
			$figures
		);

		return $sections;
	}

	/**
	 * Search Console: totals, pages and searches.
	 *
	 * @param array<string, mixed>|null $search Figures.
	 * @return array<int, array<string, mixed>>
	 */
	private static function search_sections( ?array $search ): array {
		$title = __( 'In Google (Search Console)', 'eo-seo' );
		if ( ! $search ) {
			return array( self::section( $title, __( 'No figure: the site is not connected to Search Console, or the first copy is not done yet.', 'eo-seo' ) ) );
		}

		$now    = $search['current'];
		$before = $search['previous'];
		$change = static fn( string $key, bool $lower = false ): string => $before ? Stats::change( $now[ $key ], $before[ $key ], $lower )[0] : '';
		$text   = $before
			? __( 'Compared with the period just before.', 'eo-seo' )
			: __( 'No comparison yet: the site does not have the figures of the whole period before.', 'eo-seo' );
		/* translators: %s: date. */
		$text .= ' ' . sprintf( __( 'Figures known up to %s.', 'eo-seo' ), self::day( $search['until'] ) );

		$sections = array(
			self::section(
				$title,
				$text,
				array(
					self::figure( __( 'Clicks', 'eo-seo' ), number_format_i18n( $now['clicks'] ), $change( 'clicks' ) ),
					self::figure( __( 'Impressions', 'eo-seo' ), number_format_i18n( $now['impressions'] ), $change( 'impressions' ) ),
					self::figure( __( 'Click-through rate', 'eo-seo' ), $now['impressions'] ? number_format_i18n( $now['ctr'] * 100, 1 ) . ' %' : '–' ),
					self::figure( __( 'Average position', 'eo-seo' ), $now['position'] ? number_format_i18n( $now['position'], 1 ) : '–', $change( 'position', true ) ),
				)
			),
		);

		$head = array( __( 'Clicks', 'eo-seo' ), __( 'Impressions', 'eo-seo' ), __( 'Position', 'eo-seo' ) );
		$row  = static fn( string $label, array $figures ): array => array(
			$label,
			number_format_i18n( $figures['clicks'] ),
			number_format_i18n( $figures['impressions'] ),
			number_format_i18n( $figures['position'], 1 ),
		);
		if ( $search['pages'] ) {
			$sections[] = self::section(
				__( 'Pages with the most clicks', 'eo-seo' ),
				'',
				array(),
				array_merge( array( __( 'Page', 'eo-seo' ) ), $head ),
				array_map( static fn( array $page ): array => $row( rawurldecode( $page['url'] ), $page ), $search['pages'] )
			);
		}
		if ( $search['queries'] ) {
			$sections[] = self::section(
				__( 'Searches with the most clicks', 'eo-seo' ),
				/* translators: 1: first day, 2: last day. */
				sprintf( __( 'From %1$s to %2$s.', 'eo-seo' ), self::day( $search['queries_start'] ), self::day( $search['queries_end'] ) ),
				array(),
				array_merge( array( __( 'Search', 'eo-seo' ) ), $head ),
				array_map( static fn( array $query ): array => $row( $query['query'], $query ), $search['queries'] )
			);
		}

		return $sections;
	}

	/**
	 * Analytics: the last copy, with its own days.
	 *
	 * @param array<string, mixed>|null $visits Figures.
	 * @return array<string, mixed>
	 */
	private static function analytics_section( ?array $visits ): array {
		$title = __( 'Once on the site (Google Analytics)', 'eo-seo' );
		if ( ! $visits ) {
			return self::section( $title, __( 'No figure: turn on the Analytics figures of Site Kit in the settings of EO SEO, Webmaster tools tab.', 'eo-seo' ) );
		}

		$known = $visits['sessions'] > 0;

		return self::section(
			$title,
			/* translators: 1: first day, 2: last day. */
			sprintf( __( 'Visits from the search engines, last copy: from %1$s to %2$s, compared with the 28 days before.', 'eo-seo' ), self::day( $visits['start'] ), self::day( $visits['end'] ) ),
			array(
				self::figure( __( 'Visits', 'eo-seo' ), number_format_i18n( $visits['sessions'] ), Stats::change( $visits['sessions'], $visits['previous'] )[0] ),
				self::figure( __( 'Engaged visits', 'eo-seo' ), $known ? number_format_i18n( $visits['engagement'] * 100 ) . ' %' : '–' ),
				self::figure( __( 'Average duration', 'eo-seo' ), $known ? Analytics::format_duration( $visits['duration'] ) : '–' ),
				self::figure( __( 'Key events', 'eo-seo' ), number_format_i18n( $visits['key_events'] ) ),
			)
		);
	}

	/**
	 * Actions made on the site.
	 *
	 * @param array{total: int, list: array<int, array<string, mixed>>} $actions Actions.
	 * @return array<string, mixed>
	 */
	private static function actions_section( array $actions ): array {
		$title = __( 'Actions on the site', 'eo-seo' );
		if ( ! $actions['total'] ) {
			return self::section( $title, __( 'No SEO action noted over the period.', 'eo-seo' ) );
		}

		$rows = array();
		foreach ( $actions['list'] as $entry ) {
			$text   = Activity_Log::describe( $entry );
			$rows[] = array( (string) wp_date( get_option( 'date_format' ), $entry['time'] ), $text['action'], $text['detail'], $text['author'] );
		}

		/* translators: %d: number of actions. */
		$text = sprintf( _n( '%d action over the period.', '%d actions over the period.', $actions['total'], 'eo-seo' ), $actions['total'] );
		if ( $actions['total'] > count( $rows ) ) {
			/* translators: %d: number of actions. */
			$text .= ' ' . sprintf( __( 'The last %d are listed.', 'eo-seo' ), count( $rows ) );
		}

		return self::section( $title, $text, array(), array( __( 'Date', 'eo-seo' ), __( 'Action', 'eo-seo' ), __( 'Detail', 'eo-seo' ), __( 'By', 'eo-seo' ) ), $rows );
	}

	/**
	 * One section.
	 *
	 * @param string                           $title   Title.
	 * @param string                           $text    Text.
	 * @param array<int, array<string,string>> $figures Figures.
	 * @param string[]                         $head    Head of the table.
	 * @param array<int, string[]>             $rows    Rows of the table.
	 * @return array{title: string, text: string, figures: array<int, array<string,string>>, head: string[], rows: array<int, string[]>}
	 */
	private static function section( string $title, string $text = '', array $figures = array(), array $head = array(), array $rows = array() ): array {
		return compact( 'title', 'text', 'figures', 'head', 'rows' );
	}

	/**
	 * One figure.
	 *
	 * @param string $label  Label.
	 * @param string $value  Value.
	 * @param string $change Change against the period before.
	 * @return array{label: string, value: string, change: string}
	 */
	private static function figure( string $label, string $value, string $change = '' ): array {
		return compact( 'label', 'value', 'change' );
	}
}
