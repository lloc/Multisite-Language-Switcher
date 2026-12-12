<?php declare( strict_types=1 );

namespace lloc\MslsTests\Options\Post;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use lloc\Msls\Options\Post\Post;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

use function Brain\Monkey\Filters;
use function Brain\Monkey\Functions;

final class TestPost extends MslsUnitTestCase {

	private function OptionsPostFactory(): Post {
		Functions\expect( 'get_option' )->once()->andReturn( array( 'de_DE' => 42 ) );

		return new Post( 42 );
	}

	public static function splitContentProvider(): iterable {
		yield 'two quicktags' => array( 'One<!--nextpage-->Two<!--nextpage-->Three', 3 );
		yield 'leading quicktag' => array( '<!--nextpage-->One<!--nextpage-->Two', 2 );
		yield 'leading quicktag on its own line' => array( "\n<!--nextpage-->\nOne<!--nextpage-->Two", 2 );
	}

	#[Test]
	#[DataProvider( 'splitContentProvider' )]
	public function get_max_pages_counts_the_pages_split_by_nextpage( string $content, int $expected ): void {
		$post               = \Mockery::mock( '\WP_Post' );
		$post->post_content = $content;

		Functions\expect( 'get_post' )->once()->with( 42 )->andReturn( $post );

		$this->assertSame( $expected, $this->OptionsPostFactory()->get_max_pages( 'de_DE', Post::PAGINATION_SINGLE ) );
	}

	#[Test]
	public function get_max_pages_without_translation_falls_back_to_the_queried_post(): void {
		$post               = \Mockery::mock( '\WP_Post' );
		$post->post_content = 'Not split at all';

		Functions\expect( 'ms_is_switched' )->once()->andReturnFalse();
		Functions\expect( 'get_post' )->once()->with( 42 )->andReturn( $post );

		$test = $this->OptionsPostFactory();

		$this->assertEquals( 1, $test->get_max_pages( 'es_ES', Post::PAGINATION_SINGLE ) );
	}

	#[Test]
	public function get_max_pages_without_translation_in_a_switched_blog_gives_zero(): void {
		Functions\expect( 'ms_is_switched' )->once()->andReturnTrue();
		Functions\expect( 'get_post' )->never();

		$test = $this->OptionsPostFactory();

		$this->assertEquals( 0, $test->get_max_pages( 'es_ES', Post::PAGINATION_SINGLE ) );
	}

	#[Test]
	public function get_max_pages_without_post_gives_zero(): void {
		Functions\expect( 'get_post' )->once()->andReturnNull();

		$test = $this->OptionsPostFactory();

		$this->assertEquals( 0, $test->get_max_pages( 'de_DE', Post::PAGINATION_SINGLE ) );
	}

	#[Test]
	public function get_max_pages_of_the_posts_page_divides_the_published_posts(): void {
		Functions\when( 'is_home' )->justReturn( true );
		Functions\when( 'wp_count_posts' )->justReturn( (object) array( 'publish' => 25 ) );

		$test = $this->OptionsPostFactory();

		Functions\expect( 'get_option' )->once()->with( 'posts_per_page', 10 )->andReturn( 10 );

		$this->assertEquals( 3, $test->get_max_pages( 'de_DE', Post::PAGINATION_ARCHIVE ) );
	}

	#[Test]
	public function get_max_pages_of_an_archive_outside_the_posts_page_gives_zero(): void {
		Functions\when( 'is_home' )->justReturn( false );

		$test = $this->OptionsPostFactory();

		$this->assertEquals( 0, $test->get_max_pages( 'de_DE', Post::PAGINATION_ARCHIVE ) );
	}

	/**
	 * Columns: language, get_post() calls, status of the returned post (null returns no post).
	 *
	 * @return iterable<string, array{string, int, ?string}>
	 */
	public static function emptyPostlinkProvider(): iterable {
		yield 'no translation' => array( 'es_ES', 0, null );
		yield 'post not found' => array( 'de_DE', 1, null );
		yield 'post is a draft' => array( 'de_DE', 1, 'draft' );
	}

	#[Test]
	#[DataProvider( 'emptyPostlinkProvider' )]
	public function get_postlink_without_published_translation_gives_empty_string( string $language, int $get_post_calls, ?string $post_status ): void {
		$post = null;
		if ( null !== $post_status ) {
			$post              = \Mockery::mock( '\WP_Post' );
			$post->post_status = $post_status;
		}

		Functions\expect( 'get_post' )->times( $get_post_calls )->andReturn( $post );

		$this->assertEquals( '', $this->OptionsPostFactory()->get_postlink( $language ) );
	}

	#[Test]
	public function get_postlink_of_published_translation_gives_its_permalink(): void {
		$post              = \Mockery::mock( '\WP_Post' );
		$post->post_status = 'publish';
		$post->post_type   = 'post';

		Functions\expect( 'get_post' )->once()->andReturn( $post );
		Functions\expect( 'get_post_type_object' )->once()->andReturn( (object) array( 'rewrite' => array( 'with_front' => true ) ) );
		Functions\expect( 'get_permalink' )->once()->andReturn( 'https://example.de/a-post' );

		$test = $this->OptionsPostFactory();

		Filters\expectApplied( 'check_url' )->once()->with( 'https://example.de/a-post', $test );

		$this->assertEquals( 'https://example.de/a-post', $test->get_postlink( 'de_DE' ) );
	}

	#[Test]
	public function current_link_is_the_permalink(): void {
		Functions\expect( 'get_permalink' )->once()->andReturn( 'https://msls.co/a-post' );

		$test = $this->OptionsPostFactory();

		$this->assertEquals( 'https://msls.co/a-post', $test->get_current_link() );
	}

	#[Test]
	public function option_name_contains_the_post_id(): void {
		$test = $this->OptionsPostFactory();

		$this->assertSame( 'msls_42', $test->get_option_name() );
	}
}
