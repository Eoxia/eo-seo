<?php
/**
 * Content checks and SEO indicator.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Analysis;
use EoSeo\Checks;
use EoSeo\Fields;
use EoSeo\Status;

/**
 * Checks and Analysis.
 */
final class ChecksTest extends TestCase {

	/**
	 * Check definition that always gives the same result.
	 *
	 * @param string    $severity problem, improve or readability.
	 * @param bool|null $passed   Result (null: not applicable).
	 * @param bool      $scored   Whether it counts.
	 * @return array<string, mixed>
	 */
	private static function stub( string $severity, ?bool $passed, bool $scored = true ): array {
		return array(
			'label'    => 'Stub',
			'group'    => 'content',
			'severity' => $severity,
			'scored'   => $scored,
			'callback' => static fn() => array( $passed, 'Stub' ),
		);
	}

	/**
	 * Levels: red when a "problem" check fails, orange for the others, green otherwise.
	 */
	public function test_levels(): void {
		$subject = new \stdClass();

		$good = Checks::evaluate(
			array(
				'a' => self::stub( 'problem', true ),
				'b' => self::stub( 'improve', true ),
			),
			$subject
		);
		$this->assertSame( Checks::LEVEL_GOOD, $good['level'] );
		$this->assertSame( array( 2, 2 ), array( $good['passed'], $good['total'] ) );

		$improve = Checks::evaluate(
			array(
				'a' => self::stub( 'problem', true ),
				'b' => self::stub( 'improve', false ),
			),
			$subject
		);
		$this->assertSame( Checks::LEVEL_IMPROVE, $improve['level'] );
		$this->assertSame( 1, $improve['passed'] );

		$problem = Checks::evaluate(
			array(
				'a' => self::stub( 'problem', false ),
				'b' => self::stub( 'improve', false ),
			),
			$subject
		);
		$this->assertSame( Checks::LEVEL_PROBLEM, $problem['level'] );
	}

	/**
	 * Readability turns the indicator orange, never red.
	 */
	public function test_readability_never_red(): void {
		$result = Checks::evaluate(
			array(
				'a' => self::stub( 'readability', false ),
				'b' => self::stub( 'readability', false ),
			),
			new \stdClass()
		);

		$this->assertSame( Checks::LEVEL_IMPROVE, $result['level'] );
	}

	/**
	 * Advice is shown but never counted; checks that do not apply are left out.
	 */
	public function test_advice_and_not_applicable(): void {
		$result = Checks::evaluate(
			array(
				'a' => self::stub( 'improve', true ),
				'b' => self::stub( 'problem', false, false ),
				'c' => self::stub( 'problem', null ),
			),
			new \stdClass()
		);

		$this->assertSame( Checks::LEVEL_GOOD, $result['level'] );
		$this->assertSame( array( 1, 1 ), array( $result['passed'], $result['total'] ) );
		$this->assertCount( 2, $result['checks'] );
		$this->assertSame( 'advice', $result['checks'][0]['family'] ); // Failed checks first.
	}

	/**
	 * Capped: without a focus keyphrase the indicator does not go above orange.
	 */
	public function test_cap(): void {
		$result = Checks::evaluate( array( 'a' => self::stub( 'improve', true ) ), new \stdClass(), true );

		$this->assertSame( Checks::LEVEL_IMPROVE, $result['level'] );
	}

	/**
	 * Every check is classified in a family.
	 */
	public function test_every_check_has_a_family(): void {
		$families = array_keys( Checks::families() );

		foreach ( Checks::definitions() as $id => $check ) {
			$this->assertContains( $check['family'], $families, $id );
			$this->assertContains( $check['severity'], array( 'problem', 'improve', 'readability' ), $id );
		}
	}

	/**
	 * An almost empty page is red.
	 */
	public function test_almost_empty_page_is_red(): void {
		$result = Checks::run( new Analysis( $this->publish( array( 'post_content' => '<p>Short.</p>' ) ) ) );

		$this->assertSame( Checks::LEVEL_PROBLEM, $result['level'] );
		$this->assertContains( 'content_not_empty', self::failed( $result ) );
	}

	/**
	 * A page hidden from search engines is not evaluated.
	 */
	public function test_noindex(): void {
		$page = $this->publish( array( 'post_content' => '<p>Short.</p>' ) );
		Fields::save( 'post', $page->ID, array( 'noindex' => true ) );

		$result = Checks::run( new Analysis( $page ) );

		$this->assertSame( Checks::LEVEL_NOINDEX, $result['level'] );
		$this->assertSame( 0, $result['total'] );
	}

	/**
	 * Without a focus keyphrase, the keyphrase checks are skipped.
	 */
	public function test_keyword_checks_need_a_keyphrase(): void {
		$page = $this->publish( array( 'post_content' => '<p>' . self::words( 80 ) . '</p>' ) );

		$ids = array_column( Checks::run( new Analysis( $page ) )['checks'], 'id' );
		$this->assertNotContains( 'keyword_in_title', $ids );

		$ids = array_column( Checks::run( new Analysis( $page, array( 'fields' => array( 'focus_keyword' => 'lorem' ) ) ) )['checks'], 'id' );
		$this->assertContains( 'keyword_in_title', $ids );
	}

	/**
	 * Two published pages with the same title (and no custom SEO title) are red.
	 */
	public function test_duplicate_title_is_red(): void {
		$content = '<p>' . self::words( 80 ) . '</p>';
		$this->publish(
			array(
				'post_title'   => 'Our offer',
				'post_content' => $content,
			)
		);
		$page = $this->publish(
			array(
				'post_title'   => 'Our offer',
				'post_content' => $content,
			)
		);

		$result = Checks::run( new Analysis( $page ) );
		$this->assertContains( 'title_unique', self::failed( $result ) );
		$this->assertSame( Checks::LEVEL_PROBLEM, $result['level'] );

		// A custom SEO title solves it.
		$result = Checks::run( new Analysis( $page, array( 'fields' => array( 'title' => 'Our offer for companies' ) ) ) );
		$this->assertNotContains( 'title_unique', self::failed( $result ) );
	}

	/**
	 * Images without an alternative text are counted.
	 */
	public function test_images_without_alt(): void {
		$page = $this->publish( array( 'post_content' => '<p>' . self::words( 80 ) . '</p><img src="a.jpg" alt="A cat"><img src="b.jpg"><img src="c.jpg" alt="">' ) );

		$check = self::check( Checks::run( new Analysis( $page ) ), 'images_alt' );

		$this->assertFalse( $check['passed'] );
		$this->assertStringContainsString( '2', $check['message'] );
	}

	/**
	 * Editor values that are not saved yet are analyzed in place of the stored ones.
	 */
	public function test_unsaved_editor_values(): void {
		$page     = $this->publish( array( 'post_content' => '<p>Short.</p>' ) );
		$analysis = new Analysis( $page, array( 'content' => '<p>' . self::words( 80 ) . '</p>' ) );

		$this->assertSame( 80, $analysis->word_count );
		$this->assertNotContains( 'content_not_empty', self::failed( Checks::run( $analysis ) ) );
		$this->assertSame( '<p>Short.</p>', get_post( $page->ID )->post_content );
	}

	/**
	 * The indicator is stored when a content is saved.
	 */
	public function test_indicator_stored_on_save(): void {
		$page = $this->publish( array( 'post_content' => '<p>Short.</p>' ) );

		$status = Status::get( $page->ID );

		$this->assertSame( Checks::LEVEL_PROBLEM, $status['level'] );
		$this->assertMatchesRegularExpression( '#^\d+/\d+$#', $status['points'] );
		$this->assertContains( 'content_not_empty', array_column( $status['issues'], 'id' ) );
	}

	/**
	 * Words are counted in every language that uses spaces.
	 */
	public function test_count_words(): void {
		$this->assertSame( 0, Analysis::count_words( '' ) );
		$this->assertSame( 5, Analysis::count_words( "L'été, à Paris : 25 °C !" ) );
		$this->assertSame( 3, Analysis::count_words( 'Grüße aus Köln' ) );
	}

	/**
	 * Sentences end with . ! ? or …
	 */
	public function test_sentences(): void {
		$this->assertSame( array( 'One.', 'Two!', 'Three?', 'Four…', 'Five' ), Analysis::sentences( 'One. Two! Three? Four… Five' ) );
	}

	/**
	 * The focus keyphrase is found whatever the case and the accents.
	 */
	public function test_contains_keyword(): void {
		$analysis = new Analysis( $this->publish(), array( 'fields' => array( 'focus_keyword' => 'Évaluation des risques' ) ) );

		$this->assertTrue( $analysis->contains_keyword( 'Notre <strong>EVALUATION   des risques</strong> professionnels' ) );
		$this->assertFalse( $analysis->contains_keyword( 'Évaluation de risques' ) );
	}

	/**
	 * IDs of the failed checks.
	 *
	 * @param array<string, mixed> $result Result of Checks::run().
	 * @return string[]
	 */
	private static function failed( array $result ): array {
		return array_column( array_filter( $result['checks'], static fn( $check ) => ! $check['passed'] ), 'id' );
	}

	/**
	 * One check of a result.
	 *
	 * @param array<string, mixed> $result Result of Checks::run().
	 * @param string               $id     Check ID.
	 * @return array<string, mixed>
	 */
	private static function check( array $result, string $id ): array {
		foreach ( $result['checks'] as $check ) {
			if ( $id === $check['id'] ) {
				return $check;
			}
		}
		self::fail( "Check $id not found." );
	}
}
