<?php declare( strict_types=1 );

namespace lloc\MslsTests\Options\Query;

use Brain\Monkey\Functions;
use lloc\Msls\Db\SqlCacher;
use lloc\Msls\Options\Query\PostType;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

use function Brain\Monkey\Functions;

final class TestPostType extends MslsUnitTestCase {

	private function OptionsQueryPostTypeFactory(): PostType {
		Functions\expect( 'get_option' )->once()->andReturn( array() );
		Functions\expect( 'get_query_var' )->once()->andReturn( 'queried-posttype' );

		$sql_cacher = \Mockery::mock( SqlCacher::class );
		$sql_cacher->shouldReceive( 'prepare' )->never();
		$sql_cacher->shouldReceive( 'get_var' )->never();

		return new PostType( $sql_cacher );
	}

	public static function postTypeObjects(): iterable {
		yield 'object with labels' => array( 'de_DE', false );
		yield 'WP_Post_Type' => array( 'it_IT', true );
	}

	#[Test]
	#[DataProvider( 'postTypeObjects' )]
	public function has_value_is_true_when_the_post_type_exists( string $language, bool $wp_post_type ): void {
		$post_type = $wp_post_type ? \Mockery::mock( '\WP_Post_Type' ) : (object) array(
			'labels' => array(
				'name'          => 'Post Type Name',
				'singular_name' => 'Post Type Singular Name',
			),
		);
		Functions\expect( 'get_post_type_object' )->once()->andReturn( $post_type );

		$test = $this->OptionsQueryPostTypeFactory();

		$this->assertTrue( $test->has_value( $language ) );
	}

	#[Test]
	public function current_link_is_the_post_type_archive_link(): void {
		Functions\expect( 'get_post_type_archive_link' )->once()->andReturn( 'https://msls.co/queried-posttype' );

		$test = $this->OptionsQueryPostTypeFactory();

		$this->assertSame( 'https://msls.co/queried-posttype', $test->get_current_link() );
	}

	#[Test]
	public function get_max_pages_divides_the_published_posts_by_the_page_size(): void {
		$post_type = \Mockery::mock( '\WP_Post_Type' );
		Functions\expect( 'get_post_type_object' )->once()->andReturn( $post_type );

		$test = $this->OptionsQueryPostTypeFactory();

		Functions\expect( 'wp_count_posts' )->once()->with( 'queried-posttype' )->andReturn( (object) array( 'publish' => 25 ) );
		Functions\expect( 'get_option' )->once()->with( 'posts_per_page', 10 )->andReturn( 10 );

		$this->assertSame( 3, $test->get_max_pages( 'de_DE', PostType::PAGINATION_ARCHIVE ) );
	}

	public static function noPagesContexts(): iterable {
		yield 'unknown post type' => array( PostType::PAGINATION_ARCHIVE, 1 );
		yield 'post split by nextpage' => array( PostType::PAGINATION_SINGLE, 0 );
	}

	#[Test]
	#[DataProvider( 'noPagesContexts' )]
	public function get_max_pages_without_archive_pages_gives_zero( string $context, int $post_type_object_calls ): void {
		Functions\expect( 'get_post_type_object' )->times( $post_type_object_calls )->andReturnNull();

		$test = $this->OptionsQueryPostTypeFactory();

		$this->assertSame( 0, $test->get_max_pages( 'de_DE', $context ) );
	}
}
