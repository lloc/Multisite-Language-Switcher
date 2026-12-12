<?php declare( strict_types=1 );

namespace lloc\MslsTests\Blog;

use Brain\Monkey\Functions;
use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\Options\Options;
use lloc\Msls\Options\OptionsInterface;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestBlog extends MslsUnitTestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'get_query_var' )->justReturn( 0 );
	}

	private function BlogFactory(): Blog {
		Functions\expect( 'get_blog_option' )->once()->andReturn( 'it_IT' );
		Functions\expect( 'plugin_dir_path' )->atLeast( 1 )->andReturn( dirname( __DIR__, 3 ) . '/' );

		$blog              = new \stdClass();
		$blog->userblog_id = 1;
		$blog->blogname    = 'Test';

		return new Blog( $blog, 'Italiano' );
	}

	#[Test]
	public function userblog_id_comes_from_the_blog_details(): void {
		$this->assertSame( 1, $this->BlogFactory()->userblog_id );
	}

	#[Test]
	public function description_is_the_given_one(): void {
		$this->assertSame( 'Italiano', $this->BlogFactory()->get_description() );
	}

	#[Test]
	public function get_url_of_the_current_blog_gives_the_current_link(): void {
		$url = 'https://msls.co/';

		$option = \Mockery::mock( Options::class );
		$option->shouldReceive( 'get_current_link' )->andReturn( $url );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_current_blog_id' )->andReturn( 1 );

		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );

		$this->assertSame( $url, $this->BlogFactory()->get_url( $option ) );
	}

	#[Test]
	public function get_url_on_the_front_page_gives_the_permalink(): void {
		$url = 'https://msls.co/';

		$option = \Mockery::mock( Options::class );
		$option->shouldReceive( 'get_permalink' )->once()->andReturn( $url );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_current_blog_id' )->andReturn( 2 );

		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );
		Functions\expect( 'is_front_page' )->atLeast()->once()->andReturn( true );
		Functions\expect( 'is_home' )->zeroOrMoreTimes()->andReturn( false );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();

		$this->assertSame( $url, $this->BlogFactory()->get_url( $option ) );
	}

	public static function translationPermalinkProvider(): iterable {
		yield 'published translation' => array( 'https://msls.co/', 'https://msls.co/' );
		yield 'unpublished translation' => array( '', null );
	}

	#[Test]
	#[DataProvider( 'translationPermalinkProvider' )]
	public function get_url_gives_the_translation_or_null_when_unpublished( string $permalink, ?string $expected ): void {
		$option = \Mockery::mock( Options::class );
		$option->shouldReceive( 'get_translation_permalink' )->once()->andReturn( $permalink );
		$option->shouldReceive( 'get_permalink' )->never();
		$option->shouldReceive( 'has_value' )->once()->andReturn( true );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_current_blog_id' )->andReturn( 2 );

		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );
		Functions\expect( 'is_front_page' )->atLeast()->once()->andReturn( false );
		Functions\expect( 'is_home' )->atLeast()->once()->andReturn( false );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();

		$this->assertSame( $expected, $this->BlogFactory()->get_url( $option ) );
	}

	#[Test]
	public function get_url_with_custom_options_uses_get_permalink(): void {
		$url = 'https://msls.co/';

		$option = \Mockery::mock( OptionsInterface::class );
		$option->shouldReceive( 'get_permalink' )->once()->andReturn( $url );
		$option->shouldReceive( 'has_value' )->once()->andReturn( true );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_current_blog_id' )->andReturn( 2 );

		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );
		Functions\expect( 'is_front_page' )->atLeast()->once()->andReturn( false );
		Functions\expect( 'is_home' )->atLeast()->once()->andReturn( false );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();

		$this->assertSame( $url, $this->BlogFactory()->get_url( $option ) );
	}

	#[Test]
	public function get_url_on_the_posts_page_without_translation_gives_the_posts_page(): void {
		$url = 'https://msls.co/sv/blogg/';

		$option = \Mockery::mock( Options::class );
		$option->shouldReceive( 'has_value' )->once()->andReturn( false );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_current_blog_id' )->andReturn( 2 );

		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );
		Functions\expect( 'is_front_page' )->atLeast()->once()->andReturn( false );
		Functions\expect( 'is_home' )->atLeast()->once()->andReturn( true );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();
		Functions\expect( 'get_option' )->atLeast()->once()->andReturn( 42 );
		Functions\expect( 'get_permalink' )->once()->with( 42 )->andReturn( $url );

		$this->assertSame( $url, $this->BlogFactory()->get_url( $option ) );
	}

	#[Test]
	public function get_url_on_the_posts_page_with_translation_gives_the_translation(): void {
		$url = 'https://msls.co/sv/blogg/';

		$option = \Mockery::mock( Options::class );
		$option->shouldReceive( 'get_translation_permalink' )->once()->andReturn( $url );
		$option->shouldReceive( 'has_value' )->once()->andReturn( true );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_current_blog_id' )->andReturn( 2 );

		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );
		Functions\expect( 'is_front_page' )->atLeast()->once()->andReturn( false );
		Functions\expect( 'is_home' )->atLeast()->once()->andReturn( true );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();

		$this->assertSame( $url, $this->BlogFactory()->get_url( $option ) );
	}

	#[Test]
	public function language_comes_from_the_blog_option(): void {
		$this->assertSame( 'it_IT', $this->BlogFactory()->get_language() );
	}

	#[Test]
	public function alpha2_is_the_language_prefix(): void {
		$this->assertSame( 'it', $this->BlogFactory()->get_alpha2() );
	}

	#[Test]
	public function title_contains_the_blog_name_and_the_flag(): void {
		Functions\expect( 'add_query_arg' )->once()->andReturn( 'https://msls.co/added-args' );

		$this->assertSame(
			'Test <span class="msls-icon-wrapper flag"><span class="flag-icon flag-icon-it">it_IT</span></span>',
			$this->BlogFactory()->get_title()
		);
	}

	/**
	 * @return iterable<string, array{int, int, int}>
	 */
	public static function compareProvider(): iterable {
		yield 'equal values' => array( 0, 0, 0 );
		yield 'a below b' => array( 0, 1, - 1 );
		yield 'a above b' => array( 1, 0, 1 );
		yield 'negative a above negative b' => array( - 1, - 2, 1 );
		yield 'negative a below negative b' => array( - 2, - 1, - 1 );
	}

	#[Test]
	#[DataProvider( 'compareProvider' )]
	public function internal_cmp_orders_two_values( int $a, int $b, int $expected ): void {
		$this->assertSame( $expected, Blog::internal_cmp( $a, $b ) );

		$obj = new Blog( null, null );
		$this->assertSame( $expected, $obj->internal_cmp( $a, $b ) );
	}

	#[Test]
	public function language_cmp_of_equal_blogs_is_zero(): void {
		$a = new Blog( null, null );
		$b = new Blog( null, null );

		$this->assertSame( 0, $a->language( $a, $b ) );
	}

	#[Test]
	public function description_cmp_of_equal_blogs_is_zero(): void {
		$a = new Blog( null, null );
		$b = new Blog( null, null );

		$this->assertSame( 0, $a->description( $a, $b ) );
	}

	public static function blavatarProvider(): iterable {
		yield 'lazy loading enabled' => array( true, ' loading="lazy"' );
		yield 'lazy loading disabled' => array( false, '' );
	}

	#[Test]
	#[DataProvider( 'blavatarProvider' )]
	public function blavatar_adds_lazy_loading_only_when_enabled( bool $lazy, string $loading ): void {
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();
		Functions\expect( 'has_site_icon' )->once()->andReturn( true );
		Functions\expect( 'get_site_icon_url' )->twice()->andReturn( 'https://msls.co/icons/abc.png' );
		Functions\expect( 'wp_lazy_loading_enabled' )->once()->andReturn( $lazy );

		$this->assertSame(
			'<img class="blavatar" src="https://msls.co/icons/abc.png" srcset="https://msls.co/icons/abc.png 2x" alt="" width="16" height="16"' . $loading . ' />',
			$this->BlogFactory()->get_blavatar()
		);
	}

	#[Test]
	public function current_user_can_checks_the_capability_on_the_given_site(): void {
		Functions\expect( 'current_user_can_for_site' )->once()->with( 3, 'edit_post', 42 )->andReturn( true );

		$this->assertTrue( Blog::current_user_can( 3, 'edit_post', 42 ) );
	}
}
