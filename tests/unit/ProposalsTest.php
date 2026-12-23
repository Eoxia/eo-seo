<?php
/**
 * Proposals of the AI, applied by a human.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Fields;
use EoSeo\Proposals;
use EoSeo\Redirections;

/**
 * Proposals.
 */
final class ProposalsTest extends TestCase {

	/**
	 * A proposal changes nothing until a human applies it.
	 */
	public function test_nothing_changes_before_validation(): void {
		$page = $this->publish();
		Fields::save( 'post', $page->ID, array( 'description' => 'Old description.' ) );

		$id = Proposals::propose_fields( 'post', $page->ID, array( 'description' => 'New description.' ), 'Better.' );

		$this->assertIsInt( $id );
		$this->assertSame( 1, Proposals::count_pending() );
		$this->assertSame( 'Old description.', Fields::get_post_values( $page->ID )['description'] );

		$item = Proposals::get( $id );
		$this->assertSame(
			array(
				'before' => 'Old description.',
				'after'  => 'New description.',
			),
			$item['changes']['description']
		);
		$this->assertSame( '', $item['conflict'] );

		$this->assertTrue( Proposals::apply( $id ) );
		$this->assertSame( 'New description.', Fields::get_post_values( $page->ID )['description'] );
		$this->assertSame( 0, Proposals::count_pending() );
		$this->assertWPError( Proposals::apply( $id ) ); // Already applied.
	}

	/**
	 * The date of a pending proposal is the time it was made (WordPress leaves its GMT date empty).
	 */
	public function test_date_of_a_pending_proposal(): void {
		update_option( 'timezone_string', 'Europe/Paris' );
		$page = $this->publish();

		$id = Proposals::propose_fields( 'post', $page->ID, array( 'title' => 'Proposed title' ) );

		$this->assertEqualsWithDelta( time(), Proposals::get( $id )['created'], 5 );
	}

	/**
	 * Unknown fields and proposals without change are refused.
	 */
	public function test_refused_proposals(): void {
		$page = $this->publish();

		$this->assertSame( 'eo_seo_unknown_field', Proposals::propose_fields( 'post', $page->ID, array( 'colour' => 'red' ) )->get_error_code() );
		$this->assertSame( 'eo_seo_no_change', Proposals::propose_fields( 'post', $page->ID, array( 'description' => '' ) )->get_error_code() );
		$this->assertSame( 'eo_seo_not_found', Proposals::propose_fields( 'post', 999999, array( 'description' => 'x' ) )->get_error_code() );
	}

	/**
	 * A value changed since the proposal is a conflict: applied only when forced.
	 */
	public function test_conflict(): void {
		$page = $this->publish();
		$id   = Proposals::propose_fields( 'post', $page->ID, array( 'title' => 'Proposed title' ) );

		Fields::save( 'post', $page->ID, array( 'title' => 'Typed by a person' ) );

		$this->assertNotSame( '', Proposals::get( $id )['conflict'] );
		$this->assertSame( 'eo_seo_conflict', Proposals::apply( $id )->get_error_code() );
		$this->assertTrue( Proposals::apply( $id, true ) );
		$this->assertSame( 'Proposed title', Fields::get_post_values( $page->ID )['title'] );
	}

	/**
	 * Only a person allowed to edit the content can apply or reject.
	 */
	public function test_permissions(): void {
		$page = $this->publish();
		$id   = Proposals::propose_fields( 'post', $page->ID, array( 'title' => 'Proposed title' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertSame( 'eo_seo_forbidden', Proposals::apply( $id )->get_error_code() );
		$this->assertSame( 'eo_seo_forbidden', Proposals::reject( $id )->get_error_code() );
		$this->assertSame( '', Fields::get_post_values( $page->ID )['title'] );
	}

	/**
	 * Terms get proposals too.
	 */
	public function test_term_proposal(): void {
		$term = self::factory()->category->create( array( 'name' => 'News' ) );

		$id = Proposals::propose_fields( 'term', $term, array( 'description' => 'All our news.' ) );

		$this->assertTrue( Proposals::apply( $id ) );
		$this->assertSame( 'All our news.', Fields::get_term_values( $term )['description'] );
	}

	/**
	 * A proposed redirection is created only when applied, with the "ai" origin.
	 */
	public function test_redirection_proposal(): void {
		$result = Proposals::propose_redirection( '/old/', '/new/', 301, 'Page moved.' );

		$this->assertIsArray( $result );
		$this->assertSame( 0, Redirections::count() );

		$this->assertTrue( Proposals::apply( $result['id'] ) );
		$this->assertSame( 'ai', Redirections::query()['rows'][0]->origin );

		// A refused redirection is not even proposed.
		$this->assertWPError( Proposals::propose_redirection( '/', '/new/' ) );
	}

	/**
	 * A redirection that became a chain since the proposal is refused when applied.
	 */
	public function test_redirection_checked_again_when_applied(): void {
		$result = Proposals::propose_redirection( '/a/', '/b/' );

		$redirection = Redirections::validate( '/b/', '/c/' );
		Redirections::save( $redirection );

		$this->assertSame( 'eo_seo_redirection_chain', Proposals::apply( $result['id'] )->get_error_code() );
	}

	/**
	 * A rejected proposal is deleted.
	 */
	public function test_reject(): void {
		$page = $this->publish();
		$id   = Proposals::propose_fields( 'post', $page->ID, array( 'title' => 'Proposed title' ) );

		$this->assertTrue( Proposals::reject( $id ) );
		$this->assertNull( get_post( $id ) );
	}

	/**
	 * Proposals expire after 30 days.
	 */
	public function test_expiration(): void {
		$old = Proposals::propose_fields( 'post', $this->publish()->ID, array( 'title' => 'Old proposal' ) );
		$new = Proposals::propose_fields( 'post', $this->publish()->ID, array( 'description' => 'New proposal' ) );
		wp_update_post(
			array(
				'ID'            => $old,
				'edit_date'     => true, // Otherwise WordPress keeps the date of a pending post floating.
				'post_date'     => gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ),
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ),
			)
		);

		Proposals::purge_expired();

		$this->assertNull( get_post( $old ) );
		$this->assertNotNull( get_post( $new ) );
	}

	/**
	 * A new proposal replaces the pending one of the same content and keeps its other fields.
	 */
	public function test_new_proposal_replaces_the_pending_one(): void {
		$page  = $this->publish();
		$other = Proposals::propose_fields( 'post', $this->publish()->ID, array( 'title' => 'Other page' ) );
		$old   = Proposals::propose_fields(
			'post',
			$page->ID,
			array(
				'title'       => 'First title',
				'description' => 'First description.',
			),
			'First reason.'
		);
		$new   = Proposals::propose_fields( 'post', $page->ID, array( 'description' => 'Second "description" \\ é.' ), 'Second reason.' );

		$this->assertNotSame( $old, $new );
		$this->assertNull( get_post( $old ) );
		$this->assertNotNull( get_post( $other ) );
		$this->assertSame( 2, Proposals::count_pending() );
		$this->assertSame( array( $old ), Proposals::replaced( $new ) );
		$this->assertSame( 'Second reason.', Proposals::get( $new )['reason'] );
		$this->assertWPError( Proposals::apply( $old ) ); // Still on the screen of somebody.

		$this->assertTrue( Proposals::apply( $new ) );
		$values = Fields::get_post_values( $page->ID );
		$this->assertSame( 'First title', $values['title'] );
		$this->assertSame( 'Second "description" \\ é.', $values['description'] );
	}

	/**
	 * A refused proposal leaves the pending one alone.
	 */
	public function test_refused_proposal_keeps_the_pending_one(): void {
		$page = $this->publish();
		$id   = Proposals::propose_fields( 'post', $page->ID, array( 'title' => 'Proposed title' ) );

		$this->assertWPError( Proposals::propose_fields( 'post', $page->ID, array( 'colour' => 'red' ) ) );
		$this->assertWPError( Proposals::propose_fields( 'post', $page->ID, array( 'description' => '' ) ) );

		$this->assertSame( 'Proposed title', Proposals::get( $id )['changes']['title']['after'] );
	}

	/**
	 * A field proposed again with its current value is no longer waiting, nor one the site already has.
	 */
	public function test_fields_no_longer_waiting(): void {
		$page = $this->publish();
		Proposals::propose_fields(
			'post',
			$page->ID,
			array(
				'title'         => 'Proposed title',
				'focus_keyword' => 'bakery',
			)
		);
		Fields::save( 'post', $page->ID, array( 'focus_keyword' => 'bakery' ) );

		$id = Proposals::propose_fields(
			'post',
			$page->ID,
			array(
				'title'       => '',
				'description' => 'New description.',
			)
		);

		$this->assertSame( array( 'description' ), array_keys( Proposals::get( $id )['changes'] ) );
		$this->assertSame( '', Proposals::get( $id )['conflict'] );
	}

	/**
	 * A value typed by a person is still a conflict after the field is carried over.
	 */
	public function test_conflict_kept_when_replaced(): void {
		$page = $this->publish();
		Proposals::propose_fields( 'post', $page->ID, array( 'title' => 'Proposed title' ) );
		Fields::save( 'post', $page->ID, array( 'title' => 'Typed by a person' ) );

		$id = Proposals::propose_fields( 'post', $page->ID, array( 'description' => 'New description.' ) );

		$this->assertSame( 'eo_seo_conflict', Proposals::apply( $id )->get_error_code() );
	}

	/**
	 * A content and a term with the same ID, and the applied proposals, are left alone.
	 */
	public function test_other_proposals_are_not_replaced(): void {
		$term    = self::factory()->category->create();
		$page    = $this->publish( array( 'import_id' => $term + 100000 ) );
		$applied = Proposals::propose_fields( 'post', $page->ID, array( 'title' => 'Applied title' ) );
		Proposals::apply( $applied );
		$same_id = self::factory()->category->create_and_get();
		$twin    = $this->publish( array( 'import_id' => $same_id->term_id ) );

		$a = Proposals::propose_fields( 'post', $page->ID, array( 'title' => 'New title' ) );
		$b = Proposals::propose_fields( 'post', $twin->ID, array( 'title' => 'Content' ) );
		$c = Proposals::propose_fields( 'term', $same_id->term_id, array( 'title' => 'Term' ) );

		foreach ( array( $applied, $a, $b, $c ) as $id ) {
			$this->assertNotNull( get_post( $id ) );
		}
	}

	/**
	 * One pending redirection per source.
	 */
	public function test_new_redirection_replaces_the_pending_one(): void {
		$old   = Proposals::propose_redirection( '/old/', '/first/' );
		$other = Proposals::propose_redirection( '/other/', '/first/' );
		$new   = Proposals::propose_redirection( '/old/', '/second/' );

		$this->assertSame( array( $old['id'] ), $new['replaced'] );
		$this->assertNull( get_post( $old['id'] ) );
		$this->assertNotNull( get_post( $other['id'] ) );
		$this->assertSame( 2, Proposals::count_pending() );

		// Refused: the pending one stays.
		$this->assertWPError( Proposals::propose_redirection( '/old/', '/old/' ) );
		$this->assertNotNull( get_post( $new['id'] ) );
	}

	/**
	 * Duplicates made by the versions without targets are merged by the daily task.
	 */
	public function test_merge_duplicates(): void {
		$page   = $this->publish();
		$legacy = array();
		foreach ( array( array( 'title' => 'Old title', 'description' => 'Old description.' ), array( 'title' => 'New title' ) ) as $fields ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short data.
			$id = Proposals::propose_fields( 'post', $page->ID, $fields );
			// As before: no target, and only the fields of this proposal.
			delete_post_meta( $id, '_eo_seo_target' );
			$legacy[] = $id;
		}
		$this->assertSame( 2, Proposals::count_pending() );

		Proposals::merge_duplicates();
		Proposals::merge_duplicates();

		$this->assertNull( get_post( $legacy[0] ) );
		$changes = Proposals::get( $legacy[1] )['changes'];
		$this->assertSame( 'New title', $changes['title']['after'] );
		$this->assertSame( 'Old description.', $changes['description']['after'] );

		// Its target is known again: the next proposal replaces it.
		Proposals::propose_fields( 'post', $page->ID, array( 'title' => 'Newest title' ) );
		$this->assertSame( 1, Proposals::count_pending() );
	}

	/**
	 * The answer to the AI gives the replaced proposals, and only those still waiting.
	 */
	public function test_abilities_tell_what_was_replaced(): void {
		$page = $this->publish();
		$old  = Proposals::propose_fields( 'post', $page->ID, array( 'title' => 'First' ) );
		$item = static fn( string $title ): array => array(
			'type'   => 'post',
			'id'     => $page->ID,
			'fields' => array( 'title' => $title ),
		);

		$result = \EoSeo\Abilities::propose_seo( array( 'items' => array( $item( 'Second' ), $item( 'Third' ) ) ) );

		$this->assertCount( 1, $result['proposals'] );
		$this->assertCount( 2, $result['replaced'] );
		$this->assertContains( $old, $result['replaced'] );
		$this->assertSame( 'Third', Proposals::get( $result['proposals'][0] )['changes']['title']['after'] );

		$from   = static fn( string $to ): array => array(
			'from' => '/old/',
			'to'   => $to,
		);
		$result = \EoSeo\Abilities::propose_redirections( array( 'items' => array( $from( '/a/' ), $from( '/b/' ) ) ) );

		$this->assertCount( 1, $result['proposals'] );
		$this->assertCount( 1, $result['replaced'] );
	}

	/**
	 * EO Tools lists the pending proposals of EO SEO in its "To validate" tab.
	 */
	public function test_eo_tools_proposal_types(): void {
		$types = apply_filters( 'eo_tools_mcp_proposal_types', array() );

		$this->assertNotEmpty( $types );
	}
}
