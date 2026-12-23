<?php
/**
 * Log of the SEO actions made on the site.
 *
 * @package EoSeo
 */

namespace EoSeo;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps what was done for the SEO of the site, for the periodic report: SEO fields changed (by a
 * person, or proposed by the AI and applied), redirections created, 404 errors handled.
 *
 * One option, not loaded with the pages, written once at the end of the request. No IP address:
 * only the ID of the user.
 */
final class Activity_Log {

	/**
	 * Option.
	 */
	public const OPTION = 'eo_seo_activity';

	/**
	 * Most entries kept.
	 */
	private const MAX = 1000;

	/**
	 * Days kept: enough for a quarter and the ones to compare.
	 */
	private const DAYS = 400;

	/**
	 * Entries of the current request.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $buffer = array();

	/**
	 * Whether a proposal of the AI is being applied, or the AI writes a draft.
	 *
	 * @var bool
	 */
	private static bool $ai = false;

	/**
	 * Objects being deleted ("post:12"): their metas disappear with them, nobody changed them.
	 *
	 * @var array<string, true>
	 */
	private static array $deleted = array();

	/**
	 * Hooks.
	 */
	public static function init(): void {
		foreach ( array( 'added', 'updated', 'deleted' ) as $change ) {
			add_action( $change . '_post_meta', array( self::class, 'on_post_meta' ), 10, 3 );
			add_action( $change . '_term_meta', array( self::class, 'on_term_meta' ), 10, 3 );
		}
		add_action( 'before_delete_post', array( self::class, 'on_delete_post' ) );
		add_action( 'pre_delete_term', array( self::class, 'on_delete_term' ) );
		add_action( 'eo_seo_redirection_saved', array( self::class, 'on_redirection' ), 10, 2 );
		add_action( 'eo_seo_not_found_updated', array( self::class, 'on_not_found' ), 10, 2 );
		add_action( 'shutdown', array( self::class, 'flush' ) );
	}

	/**
	 * Runs a change made by the AI (proposal applied by a person, draft written).
	 *
	 * @param callable $change Change.
	 * @return mixed Result of the change.
	 */
	public static function from_ai( callable $change ): mixed {
		$previous = self::$ai;
		self::$ai = true;
		try {
			return $change();
		} finally {
			self::$ai = $previous;
		}
	}

	/**
	 * A meta of a content changed.
	 *
	 * @param int|int[] $meta_id   Meta ID (unused).
	 * @param int       $object_id Content.
	 * @param string    $meta_key  Meta.
	 */
	public static function on_post_meta( $meta_id, $object_id, $meta_key ): void {
		self::on_meta( 'post', (int) $object_id, (string) $meta_key );
	}

	/**
	 * A meta of a term changed.
	 *
	 * @param int|int[] $meta_id   Meta ID (unused).
	 * @param int       $object_id Term.
	 * @param string    $meta_key  Meta.
	 */
	public static function on_term_meta( $meta_id, $object_id, $meta_key ): void {
		self::on_meta( 'term', (int) $object_id, (string) $meta_key );
	}

	/**
	 * A content is about to be deleted.
	 *
	 * @param int $post_id Content.
	 */
	public static function on_delete_post( $post_id ): void {
		self::$deleted[ 'post:' . (int) $post_id ] = true;
	}

	/**
	 * A term is about to be deleted.
	 *
	 * @param int $term_id Term.
	 */
	public static function on_delete_term( $term_id ): void {
		self::$deleted[ 'term:' . (int) $term_id ] = true;
	}

	/**
	 * Notes the change of an SEO field: one entry per content and per request.
	 *
	 * @param string $object_type post or term.
	 * @param int    $object_id   ID.
	 * @param string $meta_key    Meta.
	 */
	private static function on_meta( string $object_type, int $object_id, string $meta_key ): void {
		if ( ! str_starts_with( $meta_key, '_eo_seo_' ) ) {
			return; // Every other meta of the site goes through here.
		}
		$field = array_search( $meta_key, array_column( Fields::all(), 'meta' ), true );
		$key   = $object_type . ':' . $object_id;
		if ( false === $field || isset( self::$deleted[ $key ] ) || ( 'post' === $object_type && wp_is_post_revision( $object_id ) ) ) {
			return;
		}

		$name = array_keys( Fields::all() )[ $field ];

		self::$buffer[ $key ]                    ??= self::entry( 'fields' ) + array(
			'object' => $key,
			'fields' => array(),
		);
		self::$buffer[ $key ]['fields'][ $name ]   = true;
	}

	/**
	 * A redirection was saved. An import makes one entry for all its lines.
	 *
	 * @param array{source: string, target: string, type: int} $redirection Redirection.
	 * @param string                                           $origin      Origin.
	 */
	public static function on_redirection( array $redirection, string $origin ): void {
		if ( 'import' === $origin ) {
			self::$buffer['import']          ??= self::entry( 'import' ) + array( 'count' => 0 );
			self::$buffer['import']['count'] += 1;
			return;
		}

		self::$buffer[ 'redirection:' . $redirection['source'] ] = array(
			'source' => $redirection['source'],
			'target' => $redirection['target'],
			'code'   => (int) $redirection['type'],
			'origin' => $origin,
		) + self::entry( 'redirection' );
	}

	/**
	 * Addresses of the 404 log changed status.
	 *
	 * @param int    $changed Number of addresses.
	 * @param string $status  New status.
	 */
	public static function on_not_found( int $changed, string $status ): void {
		// Put back in the list, or deleted: nothing handled.
		if ( $changed < 1 || ! in_array( $status, array( Not_Found_Log::STATUS_DONE, Not_Found_Log::STATUS_IGNORED ), true ) ) {
			return;
		}

		$key                              = 'not_found:' . $status;
		self::$buffer[ $key ]          ??= self::entry( 'not_found' ) + array(
			'status' => $status,
			'count'  => 0,
		);
		self::$buffer[ $key ]['count'] += $changed;
	}

	/**
	 * Common part of an entry.
	 *
	 * @param string $type Type.
	 * @return array{type: string, time: int, user: int, ai: bool}
	 */
	private static function entry( string $type ): array {
		return array(
			'type' => $type,
			'time' => time(),
			'user' => get_current_user_id(),
			'ai'   => self::$ai,
		);
	}

	/**
	 * Writes the entries of the request.
	 */
	public static function flush(): void {
		if ( ! self::$buffer ) {
			return;
		}

		$log = self::all();
		foreach ( self::$buffer as $entry ) {
			if ( 'fields' === $entry['type'] ) {
				$entry['fields'] = array_keys( $entry['fields'] );
				$entry['label']  = self::label( $entry['object'] );

				// Several saves of the same content in a row (autosave, second thoughts): one action.
				$last = array_key_last( array_filter( $log, static fn( array $old ): bool => ( $old['object'] ?? '' ) === $entry['object'] ) );
				if ( null !== $last && $log[ $last ]['time'] > $entry['time'] - HOUR_IN_SECONDS && $log[ $last ]['user'] === $entry['user'] && $log[ $last ]['ai'] === $entry['ai'] ) {
					$entry['fields'] = array_values( array_unique( array_merge( $log[ $last ]['fields'], $entry['fields'] ) ) );
					unset( $log[ $last ] );
				}
			}
			$log[] = $entry;
		}
		self::$buffer = array();

		$limit = time() - self::DAYS * DAY_IN_SECONDS;
		$log   = array_filter( $log, static fn( array $entry ): bool => $entry['time'] >= $limit );
		update_option( self::OPTION, array_slice( array_values( $log ), -self::MAX ), false );
	}

	/**
	 * Entries, oldest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$log = get_option( self::OPTION, array() );

		return is_array( $log ) ? $log : array();
	}

	/**
	 * Entries between two moments, newest first.
	 *
	 * @param int $start First second.
	 * @param int $end   Last second.
	 * @return array<int, array<string, mixed>>
	 */
	public static function between( int $start, int $end ): array {
		self::flush();

		return array_reverse( array_values( array_filter( self::all(), static fn( array $entry ): bool => $entry['time'] >= $start && $entry['time'] <= $end ) ) );
	}

	/**
	 * An entry as text, in the language of the current user.
	 *
	 * @param array<string, mixed> $entry Entry.
	 * @return array{action: string, detail: string, author: string}
	 */
	public static function describe( array $entry ): array {
		$user   = $entry['user'] ? get_userdata( (int) $entry['user'] ) : false;
		$author = $user ? $user->display_name : __( 'Automatic', 'eo-seo' );
		if ( $entry['ai'] ) {
			/* translators: %s: person who applied the proposal of the AI. */
			$author = sprintf( __( '%s, from the AI', 'eo-seo' ), $author );
		}

		switch ( $entry['type'] ) {
			case 'fields':
				$fields = Fields::all();
				$action = __( 'SEO fields changed', 'eo-seo' );
				$detail = $entry['label'] . ' (' . implode( ', ', array_map( static fn( string $name ): string => $fields[ $name ]['label'] ?? $name, $entry['fields'] ) ) . ')';
				break;
			case 'redirection':
				$action = __( 'Redirection created', 'eo-seo' );
				$detail = rawurldecode( $entry['source'] ) . ' → ' . ( 410 === $entry['code'] ? __( 'gone', 'eo-seo' ) : rawurldecode( $entry['target'] ) );
				break;
			case 'import':
				$action = __( 'Redirections imported', 'eo-seo' );
				/* translators: %d: number of redirections. */
				$detail = sprintf( _n( '%d redirection', '%d redirections', $entry['count'], 'eo-seo' ), $entry['count'] );
				break;
			default:
				$action = Not_Found_Log::STATUS_IGNORED === $entry['status'] ? __( '404 errors ignored', 'eo-seo' ) : __( '404 errors handled', 'eo-seo' );
				/* translators: %d: number of addresses. */
				$detail = sprintf( _n( '%d address', '%d addresses', $entry['count'], 'eo-seo' ), $entry['count'] );
		}

		return compact( 'action', 'detail', 'author' );
	}

	/**
	 * Name of a content or a term, kept as it was.
	 *
	 * @param string $target Object: "post:12" or "term:3".
	 */
	private static function label( string $target ): string {
		[ $type, $id ] = explode( ':', $target );
		if ( 'term' === $type ) {
			$term = get_term( (int) $id );
			$name = $term instanceof \WP_Term ? $term->name : '';
		} else {
			$name = wp_strip_all_tags( get_the_title( (int) $id ) );
		}

		return '' !== $name ? html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) : '#' . $id;
	}
}
