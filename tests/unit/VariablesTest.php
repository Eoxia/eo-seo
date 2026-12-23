<?php
/**
 * Variables of the title and description templates.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Meta;
use EoSeo\Variables;

/**
 * Variables.
 */
final class VariablesTest extends TestCase {

	/**
	 * Runs before each test.
	 */
	public function set_up(): void {
		parent::set_up();
		update_option( 'blogname', 'Eoxia' );
		update_option( 'blogdescription', 'WordPress agency' );
	}

	/**
	 * Variables are replaced; unknown and empty ones leave no trace.
	 */
	public function test_replace(): void {
		$this->assertSame( 'Contact – Eoxia', Variables::replace( '%title% %page% %sep% %sitename%', array( 'title' => 'Contact' ) ) );
		$this->assertSame( 'Eoxia – WordPress agency', Variables::replace( '%sitename% %sep% %tagline%', array() ) );
		$this->assertSame( 'Eoxia', Variables::replace( '%unknown% %sep% %sitename%', array() ) );
	}

	/**
	 * Separators left alone by empty variables are removed.
	 */
	public function test_lonely_separators(): void {
		$this->assertSame( 'Eoxia', Variables::replace( '%title% %sep% %sitename% %sep%', array( 'title' => '' ) ) );
		$this->assertSame(
			'A – B',
			Variables::replace(
				'%title% %sep% %sep% %term%',
				array(
					'title' => 'A',
					'term'  => 'B',
				)
			)
		);
	}

	/**
	 * Long texts are cut at a word boundary, around the length of a meta description.
	 */
	public function test_shorten(): void {
		$this->assertSame( 'Short text.', Variables::shorten( '  Short   text.  ' ) );

		$cut = Variables::shorten( self::words( 60, 'word' ) );
		$this->assertLessThanOrEqual( 156, mb_strlen( $cut ) );
		$this->assertStringEndsWith( 'word…', $cut );
	}

	/**
	 * The default templates give the SEO title and description of a content.
	 */
	public function test_default_templates_of_a_content(): void {
		$page = $this->publish(
			array(
				'post_title'   => 'Services',
				'post_excerpt' => '', // The test factory writes one by default.
				'post_content' => '<!-- wp:paragraph --><p>We build <strong>sites</strong> &amp; plugins.</p><!-- /wp:paragraph -->',
			)
		);

		$this->assertSame( 'Services – Eoxia', Meta::post_title( $page ) );
		$this->assertSame( 'We build sites & plugins.', Meta::post_description( $page ) );
	}

	/**
	 * Every variable survives the sanitization; the tags do not.
	 */
	public function test_sanitize_keeps_the_variables(): void {
		$all = implode( ' ', array_keys( Variables::available() ) );

		$this->assertSame( $all, Variables::sanitize( $all ) );
		$this->assertSame( $all, Variables::sanitize( $all, true ) );
		$this->assertSame( '%date% x', Variables::sanitize( "<b>%date%</b>\nx<script>alert(1)</script>" ) );
		$this->assertSame( '%date%', \EoSeo\Fields::sanitize( array( 'input' => 'text' ), '%date%' ) );
	}
}
