<?php declare( strict_types=1 );

namespace lloc\MslsTests\Options\Tax;

use Brain\Monkey\Functions;
use lloc\Msls\Options\Tax\Category;
use lloc\Msls\Options\Tax\Tax;
use lloc\Msls\Options\Tax\Term;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use lloc\MslsTests\WP_Query;
use PHPUnit\Framework\Attributes\DataProvider;

use function Brain\Monkey\Functions;

final class TestTax extends MslsUnitTestCase {

	private function OptionsTaxFactory(): Tax {
		Functions\expect( 'get_option' )->atLeast()->once()->andReturn( array( 'de_DE' => 42 ) );

		return new Tax();
	}

	#[Test]
	public function create_on_a_category_page_gives_category_options(): void {
		Functions\expect( 'get_queried_object_id' )->once()->andReturn( 42 );
		Functions\expect( 'is_admin' )->once()->andReturnFalse();
		Functions\expect( 'is_category' )->once()->with( 42 )->andReturnTrue();
		Functions\expect( 'get_option' )->atLeast()->once()->andReturn( array( 'de_DE' => 42 ) );

		$this->assertInstanceOf( Category::class, Tax::create() );
	}

	#[Test]
	public function create_on_a_tag_page_gives_term_options(): void {
		Functions\expect( 'get_queried_object_id' )->once()->andReturn( 42 );
		Functions\expect( 'is_admin' )->once()->andReturnFalse();
		Functions\expect( 'is_category' )->once()->andReturnFalse();
		Functions\expect( 'is_tag' )->once()->andReturnTrue();
		Functions\expect( 'get_option' )->atLeast()->once()->andReturn( array( 'de_DE' => 42 ) );

		$this->assertInstanceOf( Term::class, Tax::create() );
	}

	private function TaxWithTranslatedTermFactory(): Tax {
		Functions\expect( 'get_option' )->once()->with( 'msls_term_42' )->andReturn( array( 'de_DE' => 7 ) );

		return new Tax( 42 );
	}

	private function expect_tax_query( string $taxonomy ): void {
		Functions\expect( 'is_woocommerce' )->once()->andReturn( false );

		$GLOBALS['wp_query']                     = new \stdClass();
		$GLOBALS['wp_query']->tax_query          = new \stdClass();
		$GLOBALS['wp_query']->tax_query->queries = array( array( 'taxonomy' => $taxonomy ) );
	}

	/**
	 * @param ?array<int, array<string, string>> $queries
	 */
	private function set_tax_queries( ?array $queries ): void {
		unset( $GLOBALS['wp_query'] );

		if ( null !== $queries ) {
			$GLOBALS['wp_query'] = (object) array( 'tax_query' => (object) array( 'queries' => $queries ) );
		}
	}

	private function TermFactory( int $term_id, int $count ): \WP_Term {
		$term           = \Mockery::mock( '\WP_Term' );
		$term->term_id  = $term_id;
		$term->taxonomy = 'category';
		$term->count    = $count;

		return $term;
	}

	#[Test]
	public function get_max_pages_divides_the_term_count(): void {
		$test = $this->TaxWithTranslatedTermFactory();

		$this->expect_tax_query( 'category' );

		$term = $this->TermFactory( 7, 25 );

		Functions\expect( 'get_term' )->once()->with( 7, 'category' )->andReturn( $term );
		Functions\expect( 'get_term_children' )->once()->with( 7, 'category' )->andReturn( array() );
		Functions\expect( 'get_option' )->once()->with( 'posts_per_page', 10 )->andReturn( 10 );

		$this->assertEquals( 3, $test->get_max_pages( 'de_DE', Tax::PAGINATION_ARCHIVE ) );

		unset( $GLOBALS['wp_query'] );
	}

	#[Test]
	public function get_max_pages_counts_the_posts_of_the_child_terms(): void {
		$test = $this->TaxWithTranslatedTermFactory();

		$this->expect_tax_query( 'category' );

		$term = $this->TermFactory( 7, 0 );

		$taxonomy              = \Mockery::mock( '\WP_Taxonomy' );
		$taxonomy->object_type = array( 'post' );

		Functions\expect( 'get_term' )->once()->with( 7, 'category' )->andReturn( $term );
		Functions\expect( 'get_term_children' )->once()->with( 7, 'category' )->andReturn( array( 8, 9 ) );
		Functions\expect( 'is_wp_error' )->once()->andReturnFalse();
		Functions\expect( 'get_taxonomy' )->once()->with( 'category' )->andReturn( $taxonomy );
		Functions\expect( 'get_option' )->once()->with( 'posts_per_page', 10 )->andReturn( 10 );

		WP_Query::$next_found_posts = 40;

		$this->assertEquals( 4, $test->get_max_pages( 'de_DE', Tax::PAGINATION_ARCHIVE ) );

		$this->assertEquals( array( 'post' ), WP_Query::$last_args['post_type'] );
		$this->assertTrue( WP_Query::$last_args['tax_query'][0]['include_children'] );

		unset( $GLOBALS['wp_query'] );
	}

	#[Test]
	public function get_max_pages_without_translation_falls_back_to_the_queried_term(): void {
		$test = $this->TaxWithTranslatedTermFactory();

		$this->expect_tax_query( 'category' );

		$term = $this->TermFactory( 42, 8 );

		Functions\expect( 'ms_is_switched' )->once()->andReturnFalse();
		Functions\expect( 'get_term' )->once()->with( 42, 'category' )->andReturn( $term );
		Functions\expect( 'get_term_children' )->once()->with( 42, 'category' )->andReturn( array() );
		Functions\expect( 'get_option' )->once()->with( 'posts_per_page', 10 )->andReturn( 10 );

		$this->assertEquals( 1, $test->get_max_pages( 'es_ES', Tax::PAGINATION_ARCHIVE ) );

		unset( $GLOBALS['wp_query'] );
	}

	#[Test]
	public function get_max_pages_without_translation_in_a_switched_blog_gives_zero(): void {
		$test = $this->TaxWithTranslatedTermFactory();

		$this->expect_tax_query( 'category' );

		Functions\expect( 'ms_is_switched' )->once()->andReturnTrue();
		Functions\expect( 'get_term' )->never();

		$this->assertEquals( 0, $test->get_max_pages( 'es_ES', Tax::PAGINATION_ARCHIVE ) );

		unset( $GLOBALS['wp_query'] );
	}

	#[Test]
	public function get_max_pages_without_tax_query_gives_zero(): void {
		$test = $this->TaxWithTranslatedTermFactory();

		Functions\expect( 'is_woocommerce' )->once()->andReturn( false );

		$this->assertEquals( 0, $test->get_max_pages( 'de_DE', Tax::PAGINATION_ARCHIVE ) );
	}

	#[Test]
	public function get_max_pages_of_a_single_post_gives_zero(): void {
		$test = $this->TaxWithTranslatedTermFactory();

		$this->assertEquals( 0, $test->get_max_pages( 'de_DE', Tax::PAGINATION_SINGLE ) );
	}

	/**
	 * @return iterable<string, array{bool, ?array<int, array<string, string>>, string}>
	 */
	public static function taxQueryProvider(): iterable {
		yield 'no tax query' => array( false, null, '' );
		yield 'first query' => array( false, array( 0 => array( 'taxonomy' => 'taxonomy_query_string_0' ) ), 'taxonomy_query_string_0' );
		yield 'woocommerce uses the second query' => array( true, array( 1 => array( 'taxonomy' => 'taxonomy_query_string_1' ) ), 'taxonomy_query_string_1' );
	}

	/**
	 * @param ?array<int, array<string, string>> $queries
	 */
	#[Test]
	#[DataProvider( 'taxQueryProvider' )]
	public function tax_query_gives_the_queried_taxonomy( bool $is_woocommerce, ?array $queries, string $expected ): void {
		$this->set_tax_queries( $queries );

		Functions\expect( 'is_woocommerce' )->once()->andReturn( $is_woocommerce );

		$this->assertSame( $expected, $this->OptionsTaxFactory()->get_tax_query() );

		unset( $GLOBALS['wp_query'] );
	}

	/**
	 * @return iterable<string, array{string, int}>
	 */
	public static function postlinkProvider(): iterable {
		yield 'translation without tax query' => array( 'de_DE', 1 );
		yield 'no translation' => array( 'it_IT', 0 );
	}

	#[Test]
	#[DataProvider( 'postlinkProvider' )]
	public function get_postlink_without_term_link_gives_empty_string( string $language, int $woocommerce_calls ): void {
		Functions\expect( 'is_woocommerce' )->times( $woocommerce_calls )->andReturn( false );

		$this->assertSame( '', $this->OptionsTaxFactory()->get_postlink( $language ) );
	}

	#[Test]
	public function current_link_is_empty(): void {
		$test = $this->OptionsTaxFactory();

		$this->assertSame( '', $test->get_current_link() );
	}

	/**
	 * @return iterable<string, array{bool, int, mixed, string}>
	 */
	public static function termLinkProvider(): iterable {
		yield 'term link' => array( true, 1, 'http://example.com/term_link', 'http://example.com/term_link' );
		yield 'term link fails' => array( true, 1, 'WP_Error', '' );
		yield 'no tax query' => array( false, 0, null, '' );
	}

	/**
	 * @param mixed $term_link
	 */
	#[Test]
	#[DataProvider( 'termLinkProvider' )]
	public function get_term_link_gives_the_link_or_empty_string( bool $has_tax_query, int $term_link_calls, $term_link, string $expected ): void {
		$this->set_tax_queries( $has_tax_query ? array( 0 => array( 'taxonomy' => 'taxonomy_query_string_0' ) ) : null );

		Functions\expect( 'is_woocommerce' )->once()->andReturn( false );
		Functions\expect( 'get_term_link' )->times( $term_link_calls )->andReturn( 'WP_Error' === $term_link ? \Mockery::mock( 'WP_Error' ) : $term_link );

		$this->assertSame( $expected, $this->OptionsTaxFactory()->get_term_link( 42 ) );

		unset( $GLOBALS['wp_query'] );
	}

	#[Test]
	public function get_permalink_without_translation_gives_empty_string(): void {
		$test = $this->OptionsTaxFactory();

		$this->assertSame( '', $test->get_permalink( 'fr_FR' ) );
	}

	#[Test]
	public function get_permalink_gives_the_term_link_of_the_translation(): void {
		global $wp_query;

		$wp_query = (object) array(
			'tax_query' => (object) array(
				'queries' => array(
					0 => array( 'taxonomy' => 'category' ),
				),
			),
		);

		$expected = 'http://example.com/category/asia/';

		Functions\expect( 'is_woocommerce' )->once()->andReturn( false );
		Functions\expect( 'get_term_link' )->once()->andReturn( $expected );

		$test = $this->OptionsTaxFactory();

		$this->assertSame( $expected, $test->get_permalink( 'de_DE' ) );
	}

	#[Test]
	public function base_option_is_empty() {
		$this->assertEquals( '', Tax::get_base_option() );
	}
}
