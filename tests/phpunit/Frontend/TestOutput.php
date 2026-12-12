<?php declare( strict_types=1 );

namespace lloc\MslsTests\Frontend;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use lloc\Msls\Frontend\Output;
use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\Options\Options;
use lloc\Msls\Options\Post\Post;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestOutput extends MslsUnitTestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'get_query_var' )->justReturn( 0 );
	}

	private function OutputFactory(): Output {
		$options = \Mockery::mock( Options::class );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'has_current_blog' )->andReturn( true );
		$collection->shouldReceive( 'get_current_blog' )->andReturn( 1 );
		$collection->shouldReceive( 'get_filtered' )->andReturn( array() );

		return new Output( $options, $collection );
	}

	#[Test]
	public function get_without_blogs_gives_no_links(): void {
		$test = $this->OutputFactory();

		$this->assertSame( array(), $test->get( 0 ) );
	}

	/**
	 * The conditional context Output::get_alternate_links() walks before it looks at a
	 * single blog. Identical for every case below, so the cases only carry the blogs.
	 */
	private function expect_query_context( Collection $collection ): void {
		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );

		$this->expect_single_post_context();
	}

	private function expect_single_post_context(): void {
		$conditionals = array(
			'is_admin',
			'is_front_page',
			'is_search',
			'is_404',
			'is_category',
			'is_tag',
			'is_tax',
			'is_date',
			'is_author',
			'is_post_type_archive',
		);

		foreach ( $conditionals as $conditional ) {
			Functions\expect( $conditional )->once()->andReturn( false );
		}

		Functions\expect( 'get_queried_object_id' )->once()->andReturn( 42 );
		Functions\expect( 'get_option' )->once()->andReturn( array() );
	}

	/**
	 * Columns: blogs keyed by blog ID, the x_default setting, the main site ID,
	 * the filter the case expects to be applied (null where none is), the result.
	 *
	 * @return iterable<string, array{array<int, array<string, ?string>>, string, int, ?string, string}>
	 */
	public static function alternateLinksProvider(): iterable {
		$de = array(
			'alpha2'      => 'de',
			'language'    => 'de_DE',
			'url'         => 'https://example.de/',
			'description' => 'Deutsch',
		);

		$it = array(
			'alpha2'      => 'it',
			'language'    => 'it_IT',
			'url'         => 'https://example.it/',
			'description' => 'Italiano',
		);

		$links = '<link rel="alternate" href="https://example.de/" hreflang="de" />' . PHP_EOL .
			'<link rel="alternate" href="https://example.it/" hreflang="it" />';

		yield 'automatic, main site is x-default' => array(
			array(
				2 => $de,
				3 => $it,
			),
			'',
			3,
			'msls_output_get_alternate_links_arr',
			$links . PHP_EOL . '<link rel="alternate" href="https://example.it/" hreflang="x-default" />',
		);
		yield 'automatic, no main site, first entry' => array(
			array(
				2 => $de,
				3 => $it,
			),
			'',
			1,
			'msls_output_get_alternate_links_default',
			$links . PHP_EOL . '<link rel="alternate" href="https://example.de/" hreflang="x-default" />',
		);
		yield 'chosen blog' => array(
			array(
				2 => $de,
				3 => $it,
			),
			'2',
			3,
			'msls_output_get_alternate_links_default',
			$links . PHP_EOL . '<link rel="alternate" href="https://example.de/" hreflang="x-default" />',
		);
		yield 'chosen blog without translation' => array(
			array(
				2 => $de,
				3 => $it,
			),
			'7',
			3,
			'msls_output_get_alternate_links_arr',
			$links . PHP_EOL . '<link rel="alternate" href="https://example.it/" hreflang="x-default" />',
		);
		yield 'switched off' => array(
			array(
				2 => $de,
				3 => $it,
			),
			'none',
			3,
			'msls_output_get_alternate_links_arr',
			$links,
		);
		yield 'a single blog prints nothing' => array(
			array( 2 => $de ),
			'',
			1,
			'msls_output_get_alternate_links_arr',
			'',
		);
		yield 'same language twice, first one wins' => array(
			array(
				2 => $de,
				4 => array(
					'alpha2'      => 'de',
					'language'    => 'de_DE',
					'url'         => 'https://example.at/',
					'description' => 'Deutsch (AT)',
				),
				3 => $it,
			),
			'',
			3,
			'msls_output_get_alternate_links_arr',
			'<link rel="alternate" href="https://example.de/" hreflang="de-DE" />' . PHP_EOL .
			'<link rel="alternate" href="https://example.it/" hreflang="it" />' . PHP_EOL .
			'<link rel="alternate" href="https://example.it/" hreflang="x-default" />',
		);
		yield 'duplicate leaves a single language' => array(
			array(
				2 => $de,
				4 => array(
					'alpha2'      => 'de',
					'language'    => 'de_DE',
					'url'         => 'https://example.at/',
					'description' => 'Deutsch (AT)',
				),
			),
			'',
			2,
			'msls_output_get_alternate_links_arr',
			'',
		);
		yield 'blog without an url' => array(
			array(
				2 => array(
					'alpha2'   => 'de',
					'language' => 'de_DE',
					'url'      => null,
				),
			),
			'',
			1,
			null,
			'',
		);
		yield 'blog with an empty url' => array(
			array(
				2 => array(
					'alpha2'   => 'de',
					'language' => 'de_DE',
					'url'      => '',
				),
			),
			'',
			1,
			null,
			'',
		);
	}

	/**
	 * @param array<int, array<string, ?string>> $blogs
	 */
	#[Test]
	#[DataProvider( 'alternateLinksProvider' )]
	public function alternate_links_follow_the_x_default_setting( array $blogs, string $x_default, int $main_site, ?string $filter, string $expected ): void {
		$objects = array();

		foreach ( $blogs as $blog_id => $blog ) {
			$mock = \Mockery::mock( Blog::class );
			$mock->shouldReceive( 'get_alpha2' )->andReturn( $blog['alpha2'] );
			$mock->shouldReceive( 'get_language' )->andReturn( $blog['language'] );
			$mock->shouldReceive( 'get_url' )->andReturn( $blog['url'] );

			if ( isset( $blog['description'] ) ) {
				$mock->shouldReceive( 'get_description' )->andReturn( $blog['description'] );
			}

			$objects[ $blog_id ] = $mock;
		}

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_objects' )->andReturn( $objects );

		$this->expect_query_context( $collection );

		Functions\when( 'is_main_site' )->alias(
			function ( $blog_id ) use ( $main_site ) {
				return $main_site === $blog_id;
			}
		);

		if ( null !== $filter ) {
			Filters\expectApplied( $filter )->once();
		}

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_x_default' )->andReturn( $x_default );

		$collection_for_output = \Mockery::mock( Collection::class );

		$test = new Output( $options, $collection_for_output );

		$this->assertSame( $expected, $test->get_alternate_links() );
	}

	/**
	 * Columns: the x_default setting, the tag the callback returns, the result.
	 *
	 * @return iterable<string, array{string, ?string, string}>
	 */
	public static function xDefaultFilterProvider(): iterable {
		$links = '<link rel="alternate" href="https://example.de/" hreflang="de" />' . PHP_EOL .
			'<link rel="alternate" href="https://example.it/" hreflang="it" />';

		yield 'filter beats "none"' => array(
			'none',
			null,
			$links . PHP_EOL . '<link rel="alternate" href="https://example.it/" hreflang="x-default" />',
		);
		yield 'filter gets the automatic tag' => array(
			'2',
			null,
			$links . PHP_EOL . '<link rel="alternate" href="https://example.it/" hreflang="x-default" />',
		);
		yield 'filter replaces the tag' => array(
			'2',
			'<link rel="alternate" href="https://example.com/" hreflang="x-default" />',
			$links . PHP_EOL . '<link rel="alternate" href="https://example.com/" hreflang="x-default" />',
		);
	}

	#[Test]
	#[DataProvider( 'xDefaultFilterProvider' )]
	public function alternate_links_default_filter_overrides_the_setting( string $x_default, ?string $replacement, string $expected ): void {
		$de = \Mockery::mock( Blog::class );
		$de->shouldReceive( 'get_language' )->andReturn( 'de_DE' );
		$de->shouldReceive( 'get_url' )->andReturn( 'https://example.de/' );
		$de->shouldReceive( 'get_alpha2' )->andReturn( 'de' );

		$it = \Mockery::mock( Blog::class );
		$it->shouldReceive( 'get_language' )->andReturn( 'it_IT' );
		$it->shouldReceive( 'get_url' )->andReturn( 'https://example.it/' );
		$it->shouldReceive( 'get_alpha2' )->andReturn( 'it' );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_objects' )->andReturn(
			array(
				2 => $de,
				3 => $it,
			)
		);

		$this->expect_query_context( $collection );

		Functions\when( 'is_main_site' )->alias(
			function ( $blog_id ) {
				return 3 === $blog_id;
			}
		);

		// Brain Monkey registers the callback for has_filter() but does not run it.
		add_filter( 'msls_output_get_alternate_links_default', '__return_empty_string' );
		if ( null !== $replacement ) {
			Filters\expectApplied( 'msls_output_get_alternate_links_default' )->once()->andReturn( $replacement );
		}

		$options = \Mockery::mock( Options::class );
		$options->shouldNotReceive( 'get_x_default' );

		$test = new Output( $options, \Mockery::mock( Collection::class ) );

		$this->assertTrue( $test->has_x_default_filter() );
		$this->assertSame( $expected, $test->get_alternate_links() );
	}

	#[Test]
	public function alternate_links_default_filter_can_remove_x_default(): void {
		$de = \Mockery::mock( Blog::class );
		$de->shouldReceive( 'get_language' )->andReturn( 'de_DE' );
		$de->shouldReceive( 'get_url' )->andReturn( 'https://example.de/' );
		$de->shouldReceive( 'get_alpha2' )->andReturn( 'de' );

		$it = \Mockery::mock( Blog::class );
		$it->shouldReceive( 'get_language' )->andReturn( 'it_IT' );
		$it->shouldReceive( 'get_url' )->andReturn( 'https://example.it/' );
		$it->shouldReceive( 'get_alpha2' )->andReturn( 'it' );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_objects' )->andReturn(
			array(
				2 => $de,
				3 => $it,
			)
		);

		$this->expect_query_context( $collection );

		Functions\when( 'is_main_site' )->justReturn( false );
		Filters\expectApplied( 'msls_output_get_alternate_links_default' )->once()->andReturn( '' );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_x_default' )->andReturn( '' );

		$test = new Output( $options, \Mockery::mock( Collection::class ) );

		$this->assertSame(
			'<link rel="alternate" href="https://example.de/" hreflang="de" />' . PHP_EOL .
			'<link rel="alternate" href="https://example.it/" hreflang="it" />',
			$test->get_alternate_links()
		);
	}

	/**
	 * Columns: what the arr callback adds, the result after the links.
	 *
	 * @return iterable<string, array{string[], string}>
	 */
	public static function ownXDefaultProvider(): iterable {
		$own = '<link rel="alternate" href="https://example.it/" hreflang="x-default" />';

		yield 'callback adds x-default, attributes swapped' => array(
			array( '<link rel="alternate" hreflang="x-default" href="https://example.de/" />' ),
			'<link rel="alternate" hreflang="x-default" href="https://example.de/" />',
		);
		yield 'callback adds x-default in single quotes' => array(
			array( "<link rel='alternate' hreflang='x-default' href='https://example.de/' />" ),
			"<link rel='alternate' hreflang='x-default' href='https://example.de/' />",
		);
		yield 'callback adds the same tag' => array(
			array( $own ),
			$own,
		);
		yield 'callback adds another link only' => array(
			array( '<link rel="alternate" href="https://example.fr/" hreflang="fr" />' ),
			$own . PHP_EOL . '<link rel="alternate" href="https://example.fr/" hreflang="fr" />',
		);
	}

	/**
	 * @param string[] $added
	 */
	#[Test]
	#[DataProvider( 'ownXDefaultProvider' )]
	public function alternate_links_keep_the_x_default_of_an_arr_callback( array $added, string $expected ): void {
		$de = \Mockery::mock( Blog::class );
		$de->shouldReceive( 'get_language' )->andReturn( 'de_DE' );
		$de->shouldReceive( 'get_url' )->andReturn( 'https://example.de/' );
		$de->shouldReceive( 'get_alpha2' )->andReturn( 'de' );

		$it = \Mockery::mock( Blog::class );
		$it->shouldReceive( 'get_language' )->andReturn( 'it_IT' );
		$it->shouldReceive( 'get_url' )->andReturn( 'https://example.it/' );
		$it->shouldReceive( 'get_alpha2' )->andReturn( 'it' );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_objects' )->andReturn(
			array(
				2 => $de,
				3 => $it,
			)
		);

		$this->expect_query_context( $collection );

		Functions\when( 'is_main_site' )->alias(
			function ( $blog_id ) {
				return 3 === $blog_id;
			}
		);

		Filters\expectApplied( 'msls_output_get_alternate_links_arr' )->once()->andReturnUsing(
			function ( array $arr ) use ( $added ) {
				return array_merge( $arr, $added );
			}
		);

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_x_default' )->andReturn( '' );

		$test = new Output( $options, \Mockery::mock( Collection::class ) );

		$this->assertSame(
			'<link rel="alternate" href="https://example.de/" hreflang="de" />' . PHP_EOL .
			'<link rel="alternate" href="https://example.it/" hreflang="it" />' . PHP_EOL .
			$expected,
			$test->get_alternate_links()
		);
	}

	#[Test]
	public function to_string_without_translation_gives_the_filtered_fallback(): void {
		$expected = '<a href="https://example.com" title="Example">Example</a>';

		Filters\expectApplied( 'msls_output_no_translation_found' )->once()->andReturn( $expected );

		$test = $this->OutputFactory();

		$this->assertSame( $expected, strval( $test ) );
	}

	public static function switcherProvider(): iterable {
		yield 'other blog links to its home page' => array(
			false,
			false,
			'<a href="/" title="Deutsch"><img src="https://msls.co/wp-content/plugins/msls/flags/de.png" alt="de_DE"/> Deutsch</a>',
		);
		yield 'current blog is marked' => array(
			true,
			false,
			'<a href="https://msls.co/de/testpage/" title="Deutsch" class="current_language" aria-current="page"><img src="https://msls.co/wp-content/plugins/msls/flags/de.png" alt="de_DE"/> Deutsch</a>',
		);
		yield 'msls_output_get replaces the link' => array(
			true,
			true,
			'<a href="https://msls.co/de/testpage/" title="Deutsch"> <img src="https://msls.co/wp-content/plugins/msls/flags/de.png" alt="de_DE"/>Deutsch</a>',
		);
	}

	#[Test]
	#[DataProvider( 'switcherProvider' )]
	public function to_string_renders_the_switcher_link( bool $is_current, bool $filtered, string $expected ): void {
		$blog = \Mockery::mock( Blog::class );
		$blog->shouldReceive( 'get_language' )->andReturn( 'de_DE' );
		$blog->shouldReceive( 'get_description' )->andReturn( 'Deutsch' );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_flag_url' )->once()->andReturn( 'https://msls.co/wp-content/plugins/msls/flags/de.png' );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_filtered' )->andReturn( array( $blog ) );
		$collection->shouldReceive( 'is_current_blog' )->andReturn( $is_current );

		$this->expect_single_post_context();

		if ( $is_current ) {
			Functions\expect( 'get_permalink' )->once()->andReturn( 'https://msls.co/de/testpage/' );
		} else {
			Functions\expect( 'switch_to_blog' )->once();
			Functions\expect( 'restore_current_blog' )->once();
			Functions\expect( 'home_url' )->once()->andReturnFirstArg();
		}

		if ( $filtered ) {
			Functions\expect( 'has_filter' )->once()->with( 'msls_output_get' )->andReturn( true );
			Filters\expectApplied( 'msls_output_get' )->once()->andReturn( $expected );
		}

		$this->assertSame( $expected, strval( new Output( $options, $collection ) ) );
	}

	#[Test]
	public function get_skips_blogs_without_translation_when_required(): void {
		$blog = \Mockery::mock( Blog::class );
		$blog->shouldReceive( 'get_language' )->once()->andReturn( 'de_DE' );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_flag_url' )->once()->andReturn( 'https://msls.co/wp-content/plugins/msls/flags/de.png' );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_filtered' )->andReturn( array( $blog ) );
		$collection->shouldReceive( 'is_current_blog' )->andReturn( false );

		$this->expect_single_post_context();
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();

		$this->assertSame( array(), ( new Output( $options, $collection ) )->get( 0, false, true ) );
	}

	#[Test]
	public function get_tags_gives_an_array(): void {
		$test = $this->OutputFactory();

		$this->assertIsArray( $test->get_tags() );
	}

	#[Test]
	public function set_tags_is_fluent(): void {
		Functions\expect( 'wp_parse_args' )->once()->andReturn( array() );

		$test = $this->OutputFactory();

		$this->assertInstanceOf( Output::class, $test->set_tags() );
	}

	/**
	 * @return iterable<string, array{?class-string, bool, bool}>
	 */
	public static function requirementsProvider(): iterable {
		yield 'no data, translations optional' => array( null, false, false );
		yield 'no data, translations required' => array( null, true, true );
		yield 'options, translations optional' => array( Options::class, false, false );
		yield 'options, translations required' => array( Options::class, true, false );
		yield 'post options, optional' => array( Post::class, false, false );
		yield 'post options without translations' => array( Post::class, true, true );
	}

	/**
	 * @param ?class-string $data_class
	 */
	#[Test]
	#[DataProvider( 'requirementsProvider' )]
	public function requirements_not_fulfilled_depends_on_data_and_translation_flag( ?string $data_class, bool $only_with_translation, bool $expected ): void {
		$mydata = null;

		if ( null !== $data_class ) {
			Functions\expect( 'get_option' )->once()->andReturn( array() );

			$mydata = new $data_class();
		}

		$test = $this->OutputFactory();

		$this->assertSame( $expected, $test->is_requirements_not_fulfilled( $mydata, $only_with_translation, 'de_DE' ) );
	}

	#[Test]
	public function get_skips_blogs_with_an_empty_url(): void {
		$blog = \Mockery::mock( Blog::class );
		$blog->shouldReceive( 'get_language' )->andReturn( 'de_DE' );
		$blog->shouldReceive( 'get_description' )->andReturn( 'Deutsch' );
		$blog->userblog_id = 2;

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_flag_url' )->once()->andReturn( 'https://msls.co/wp-content/plugins/msls/flags/de.png' );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_filtered' )->andReturn( array( $blog ) );
		$collection->shouldReceive( 'is_current_blog' )->andReturn( false );

		Functions\expect( 'is_admin' )->atLeast()->once()->andReturn( false );
		Functions\expect( 'is_front_page' )->atLeast()->once()->andReturn( false );
		Functions\expect( 'is_search' )->andReturn( false );
		Functions\expect( 'is_404' )->andReturn( false );
		Functions\expect( 'is_category' )->atLeast()->once()->andReturn( true );
		Functions\expect( 'is_tag' )->andReturn( false );
		Functions\expect( 'is_tax' )->andReturn( false );
		Functions\expect( 'is_woocommerce' )->andReturn( false );
		Functions\expect( 'get_queried_object_id' )->atLeast()->once()->andReturn( 42 );
		Functions\expect( 'get_option' )->atLeast()->once()->andReturn( array() );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();

		$this->assertSame( array(), ( new Output( $options, $collection ) )->get( 0 ) );
	}

	#[Test]
	public function init_is_deprecated_and_gives_an_output(): void {
		Functions\expect( '_deprecated_function' )->once();

		$options    = \Mockery::mock( Options::class );
		$collection = \Mockery::mock( Collection::class );

		Functions\expect( 'msls_options' )->once()->andReturn( $options );
		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );

		$this->assertInstanceOf( Output::class, Output::init() );
	}
}
