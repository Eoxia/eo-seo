<?php
/**
 * What visitors and search engines get.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Breadcrumbs;
use EoSeo\Fields;
use EoSeo\Meta;
use EoSeo\Schema;

/**
 * Public tags, structured data and REST API.
 */
final class FrontOutputTest extends TestCase {

	/**
	 * JSON-LD of a content.
	 *
	 * @param \WP_Post $post Content.
	 */
	private function json_ld( \WP_Post $post ): string {
		$this->go_to( get_permalink( $post ) );
		$node = new \ReflectionMethod( Schema::class, 'article' );
		$node->setAccessible( true );

		return (string) wp_json_encode( $node->invoke( null, $post, get_permalink( $post ), null ), JSON_UNESCAPED_UNICODE );
	}

	/**
	 * The text of a content protected by a password stays out of the description.
	 */
	public function test_protected_content_has_no_automatic_description(): void {
		$args = array(
			'post_type'     => 'post',
			'post_excerpt'  => '',
			'post_content'  => 'Private figures.',
			'post_password' => 'secret',
		);

		$this->assertSame( '', Meta::post_description( $this->publish( $args ) ) );
		$this->assertSame( 'Private figures.', Meta::post_description( $this->publish( array( 'post_password' => '' ) + $args ) ) );
	}

	/**
	 * A text holding a closing tag does not leave the JSON-LD script.
	 */
	public function test_json_ld_cannot_be_closed(): void {
		$post = $this->publish(
			array(
				'post_type'    => 'post',
				'post_excerpt' => '',
				'post_content' => '<p>One &lt;/script&gt;&lt;script&gt;alert(1)&lt;/script&gt; two</p>',
			)
		);
		$this->go_to( get_permalink( $post ) );
		add_filter(
			'eo_seo_schema_graph',
			static fn() => array( array( 'description' => Meta::post_description( $post ) ) )
		);

		$html = get_echo( array( Schema::class, 'output' ) );

		$this->assertSame( 1, substr_count( $html, '</script>' ) );
		$this->assertStringContainsString( 'alert(1)', $html );
	}

	/**
	 * Apostrophes and "&" are real characters in the titles and the structured data.
	 */
	public function test_no_html_entity_in_the_data(): void {
		update_option( 'blogname', "L'atelier & Co" );
		$post = $this->publish(
			array(
				'post_type'  => 'post',
				'post_title' => "L'article",
			)
		);

		$this->assertSame( 'L’article – L\'atelier & Co', Meta::post_title( $post ) );
		$this->assertStringContainsString( '"headline":"L’article"', $this->json_ld( $post ) );
		$this->assertSame( 'L’article', array_slice( Breadcrumbs::items(), -1 )[0]['name'] );
	}

	/**
	 * Visitors do not read the SEO metas in the REST API, editors do.
	 */
	public function test_metas_are_not_public_in_rest(): void {
		$post = $this->publish( array( 'post_type' => 'post' ) );
		Fields::save( 'post', $post->ID, array( 'focus_keyword' => 'my secret keyphrase' ) );
		$request = new \WP_REST_Request( 'GET', '/wp/v2/posts/' . $post->ID );

		$request->set_param( 'context', 'edit' );
		$meta = rest_do_request( $request )->get_data()['meta'];
		$this->assertSame( 'my secret keyphrase', $meta['_eo_seo_focus_keyword'] );
		$this->assertArrayHasKey( Fields::STATUS_META, $meta );

		wp_set_current_user( 0 );
		$request->set_param( 'context', 'view' );
		$this->assertStringNotContainsString( '_eo_seo', (string) wp_json_encode( rest_do_request( $request )->get_data() ) );
	}

	/**
	 * The editor still saves the metas through REST.
	 */
	public function test_metas_are_saved_through_rest(): void {
		$post    = $this->publish( array( 'post_type' => 'post' ) );
		$request = new \WP_REST_Request( 'POST', '/wp/v2/posts/' . $post->ID );
		$request->set_param( 'meta', array( '_eo_seo_title' => 'New title' ) );

		$answer = rest_do_request( $request );

		$this->assertSame( 200, $answer->get_status() );
		$this->assertSame( 'New title', $answer->get_data()['meta']['_eo_seo_title'] );
		$this->assertSame( 'New title', Fields::get_post_values( $post->ID )['title'] );
	}

	/**
	 * A backslash typed in a field is kept.
	 */
	public function test_backslash_is_kept(): void {
		$post = $this->publish();
		Fields::save( 'post', $post->ID, array( 'title' => 'a \\ b' ) );

		$this->assertSame( 'a \\ b', Fields::get_post_values( $post->ID )['title'] );
	}

	/**
	 * A content without author has no empty author in the structured data.
	 */
	public function test_no_empty_author(): void {
		$args = array( 'post_type' => 'post' );

		$this->assertStringContainsString( '"author"', $this->json_ld( $this->publish( $args + array( 'post_author' => self::factory()->user->create() ) ) ) );
		$orphan = $this->publish( $args );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_author' => 0 ), array( 'ID' => $orphan->ID ) );
		clean_post_cache( $orphan->ID );
		$this->assertStringNotContainsString( '"author"', $this->json_ld( get_post( $orphan->ID ) ) );
	}
}
