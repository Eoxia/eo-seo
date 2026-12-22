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
		$page = $this->publish();
		$old  = Proposals::propose_fields( 'post', $page->ID, array( 'title' => 'Old proposal' ) );
		$new  = Proposals::propose_fields( 'post', $page->ID, array( 'description' => 'New proposal' ) );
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
	 * EO Tools lists the pending proposals of EO SEO in its "To validate" tab.
	 */
	public function test_eo_tools_proposal_types(): void {
		$types = apply_filters( 'eo_tools_mcp_proposal_types', array() );

		$this->assertNotEmpty( $types );
	}
}
