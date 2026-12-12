<?php declare( strict_types=1 );

namespace lloc\MslsTests\ContentTypes;

use Brain\Monkey\Functions;
use lloc\Msls\ContentTypes\Taxonomy;
use lloc\Msls\Options\Options;
use lloc\Msls\Request\Fields;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

use function Brain\Monkey\Functions;

final class TestTaxonomy extends MslsUnitTestCase {

	private function MslsTaxonomyFactory( bool $exluded = false ): Taxonomy {
		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'is_excluded' )->andReturn( $exluded );

		Functions\expect( 'msls_options' )->zeroOrMoreTimes()->andReturn( $options );
		Functions\expect( 'apply_filters' )->zeroOrMoreTimes();
		Functions\expect( 'get_taxonomies' )->zeroOrMoreTimes()->andReturn( array() );

		return new Taxonomy();
	}

	#[Test]
	public function acl_request_with_capability_gives_the_taxonomy(): void {
		$cap               = new \stdClass();
		$cap->manage_terms = 'manage_categories';
		$taxonomy          = new \stdClass();
		$taxonomy->cap     = $cap;

		Functions\when( 'get_taxonomy' )->justReturn( $taxonomy );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\expect( 'get_query_var' )->twice()->with( 'taxonomy' )->andReturn( 'category' );

		$this->assertSame( 'category', $this->MslsTaxonomyFactory()->acl_request() );
	}

	#[Test]
	public function acl_request_on_excluded_blog_gives_empty_string(): void {
		Functions\expect( 'get_query_var' )->once()->with( 'taxonomy' )->andReturn( 'category' );
		$this->assertSame( '', $this->MslsTaxonomyFactory( true )->acl_request() );
	}

	#[Test]
	public function get_post_type_gives_empty_string(): void {
		Functions\expect( 'get_query_var' )->once()->with( 'taxonomy' )->andReturn( 'category' );
		$this->assertSame( '', $this->MslsTaxonomyFactory()->get_post_type() );
	}

	#[Test]
	public function is_post_type_gives_false(): void {
		Functions\expect( 'get_query_var' )->once()->with( 'taxonomy' )->andReturn( 'category' );
		$this->assertFalse( $this->MslsTaxonomyFactory()->is_post_type() );
	}

	#[Test]
	public function is_taxonomy_gives_true(): void {
		Functions\expect( 'get_query_var' )->once()->with( 'taxonomy' )->andReturn( 'category' );
		$this->assertTrue( $this->MslsTaxonomyFactory()->is_taxonomy() );
	}

	#[Test]
	public function get_request_without_query_field_gives_the_queried_taxonomy(): void {
		Functions\expect( 'get_query_var' )->twice()->with( 'taxonomy' )->andReturn( 'category' );
		Functions\expect( 'filter_has_var' )->twice()->with( INPUT_GET, Fields::FIELD_TAXONOMY )->andReturn( false );

		$this->assertSame( 'category', $this->MslsTaxonomyFactory()->get_request() );
	}

	#[Test]
	public function get_request_gives_the_taxonomy_of_the_query_field(): void {
		$taxonomy = 'a_random_taxonomy';

		Functions\expect( 'filter_has_var' )->twice()->with( INPUT_GET, Fields::FIELD_TAXONOMY )->andReturn( true );
		Functions\expect( 'filter_input' )->twice()->with( INPUT_GET, Fields::FIELD_TAXONOMY, FILTER_SANITIZE_FULL_SPECIAL_CHARS )->andReturn( $taxonomy );

		$this->assertSame( $taxonomy, $this->MslsTaxonomyFactory()->get_request() );
	}
}
