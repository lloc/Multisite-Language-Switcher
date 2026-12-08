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

	public function test_get_method(): void {
		$test = $this->OutputFactory();

		$this->assertEquals( array(), $test->get( 0 ) );
	}

	/**
	 * The conditional context Output::get_alternate_links() walks before it looks at a
	 * single blog. Identical for every case below, so the cases only carry the blogs.
	 */
	private function expect_query_context( Collection $collection ): void {
		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );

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
	 * @return array<string, array{array<int, array<string, ?string>>, string, int, ?string, string}>
	 */
	public static function alternate_links_provider(): array {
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

		return array(
			'automatic, main site is x-default'     => array(
				array(
					2 => $de,
					3 => $it,
				),
				'',
				3,
				'msls_output_get_alternate_links_arr',
				$links . PHP_EOL . '<link rel="alternate" href="https://example.it/" hreflang="x-default" />',
			),
			'automatic, no main site, first entry'  => array(
				array(
					2 => $de,
					3 => $it,
				),
				'',
				1,
				'msls_output_get_alternate_links_default',
				$links . PHP_EOL . '<link rel="alternate" href="https://example.de/" hreflang="x-default" />',
			),
			'chosen blog'                           => array(
				array(
					2 => $de,
					3 => $it,
				),
				'2',
				3,
				'msls_output_get_alternate_links_default',
				$links . PHP_EOL . '<link rel="alternate" href="https://example.de/" hreflang="x-default" />',
			),
			'chosen blog without translation'       => array(
				array(
					2 => $de,
					3 => $it,
				),
				'7',
				3,
				'msls_output_get_alternate_links_arr',
				$links . PHP_EOL . '<link rel="alternate" href="https://example.it/" hreflang="x-default" />',
			),
			'switched off'                          => array(
				array(
					2 => $de,
					3 => $it,
				),
				'none',
				3,
				'msls_output_get_alternate_links_arr',
				$links,
			),
			'a single blog prints nothing'          => array(
				array( 2 => $de ),
				'',
				1,
				'msls_output_get_alternate_links_arr',
				'',
			),
			'same language twice, first one wins'   => array(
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
			),
			'duplicate leaves a single language'    => array(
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
			),
			'blog without an url'                   => array(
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
			),
			'blog with an empty url'                => array(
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
			),
		);
	}

	/**
	 * @param array<int, array<string, ?string>> $blogs
	 */
	#[DataProvider( 'alternate_links_provider' )]
	public function test_get_alternate_links( array $blogs, string $x_default, int $main_site, ?string $filter, string $expected ): void {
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

		$this->assertEquals( $expected, $test->get_alternate_links() );
	}

	/**
	 * Columns: the x_default setting, the tag the callback returns, the result.
	 *
	 * @return array<string, array{string, ?string, string}>
	 */
	public static function x_default_filter_provider(): array {
		$links = '<link rel="alternate" href="https://example.de/" hreflang="de" />' . PHP_EOL .
			'<link rel="alternate" href="https://example.it/" hreflang="it" />';

		return array(
			'filter beats "none"'           => array(
				'none',
				null,
				$links . PHP_EOL . '<link rel="alternate" href="https://example.it/" hreflang="x-default" />',
			),
			'filter gets the automatic tag' => array(
				'2',
				null,
				$links . PHP_EOL . '<link rel="alternate" href="https://example.it/" hreflang="x-default" />',
			),
			'filter replaces the tag'       => array(
				'2',
				'<link rel="alternate" href="https://example.com/" hreflang="x-default" />',
				$links . PHP_EOL . '<link rel="alternate" href="https://example.com/" hreflang="x-default" />',
			),
		);
	}

	#[DataProvider( 'x_default_filter_provider' )]
	public function test_get_alternate_links_filter_short_circuits_setting( string $x_default, ?string $replacement, string $expected ): void {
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
		$this->assertEquals( $expected, $test->get_alternate_links() );
	}

	public function test_get_alternate_links_default_filter_can_remove_x_default(): void {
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

		$this->assertEquals(
			'<link rel="alternate" href="https://example.de/" hreflang="de" />' . PHP_EOL .
			'<link rel="alternate" href="https://example.it/" hreflang="it" />',
			$test->get_alternate_links()
		);
	}

	/**
	 * Columns: what the arr callback adds, the result after the links.
	 *
	 * @return array<string, array{string[], string}>
	 */
	public static function own_x_default_provider(): array {
		$own = '<link rel="alternate" href="https://example.it/" hreflang="x-default" />';

		return array(
			'callback adds x-default, attributes swapped' => array(
				array( '<link rel="alternate" hreflang="x-default" href="https://example.de/" />' ),
				'<link rel="alternate" hreflang="x-default" href="https://example.de/" />',
			),
			'callback adds x-default in single quotes'    => array(
				array( "<link rel='alternate' hreflang='x-default' href='https://example.de/' />" ),
				"<link rel='alternate' hreflang='x-default' href='https://example.de/' />",
			),
			'callback adds the same tag'                  => array(
				array( $own ),
				$own,
			),
			'callback adds another link only'             => array(
				array( '<link rel="alternate" href="https://example.fr/" hreflang="fr" />' ),
				$own . PHP_EOL . '<link rel="alternate" href="https://example.fr/" hreflang="fr" />',
			),
		);
	}

	/**
	 * @param string[] $added
	 */
	#[DataProvider( 'own_x_default_provider' )]
	public function test_get_alternate_links_keeps_x_default_of_arr_callback( array $added, string $expected ): void {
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

		$this->assertEquals(
			'<link rel="alternate" href="https://example.de/" hreflang="de" />' . PHP_EOL .
			'<link rel="alternate" href="https://example.it/" hreflang="it" />' . PHP_EOL .
			$expected,
			$test->get_alternate_links()
		);
	}

	public function test___toString_no_translation(): void {
		$expected = '<a href="https://example.com" title="Example">Example</a>';

		Filters\expectApplied( 'msls_output_no_translation_found' )->once()->andReturn( $expected );

		$test = $this->OutputFactory();

		$this->assertEquals( $expected, strval( $test ) );
	}

	public function test___toString_output(): void {
		$blog = \Mockery::mock( Blog::class );
		$blog->shouldReceive( 'get_language' )->andReturn( 'de_DE' );
		$blog->shouldReceive( 'get_description' )->andReturn( 'Deutsch' );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_flag_url' )->once()->andReturn( 'https://msls.co/wp-content/plugins/msls/flags/de.png' );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_filtered' )->andReturn( array( $blog ) );
		$collection->shouldReceive( 'is_current_blog' )->andReturn( false );

		Functions\expect( 'is_admin' )->once()->andReturn( false );
		Functions\expect( 'is_front_page' )->once()->andReturn( false );
		Functions\expect( 'is_search' )->once()->andReturn( false );
		Functions\expect( 'is_404' )->once()->andReturn( false );
		Functions\expect( 'is_category' )->once()->andReturn( false );
		Functions\expect( 'is_tag' )->once()->andReturn( false );
		Functions\expect( 'is_tax' )->once()->andReturn( false );
		Functions\expect( 'is_date' )->once()->andReturn( false );
		Functions\expect( 'is_author' )->once()->andReturn( false );
		Functions\expect( 'is_post_type_archive' )->once()->andReturn( false );
		Functions\expect( 'get_queried_object_id' )->once()->andReturn( 42 );
		Functions\expect( 'get_option' )->once()->andReturn( array() );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();
		Functions\expect( 'home_url' )->once()->andReturnFirstArg();

		$expected = '<a href="/" title="Deutsch"><img src="https://msls.co/wp-content/plugins/msls/flags/de.png" alt="de_DE"/> Deutsch</a>';

		$test = new Output( $options, $collection );

		$this->assertEquals( $expected, strval( $test ) );
	}

	public function test___toString_current_blog(): void {
		$blog = \Mockery::mock( Blog::class );
		$blog->shouldReceive( 'get_language' )->andReturn( 'de_DE' );
		$blog->shouldReceive( 'get_description' )->andReturn( 'Deutsch' );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_flag_url' )->once()->andReturn( 'https://msls.co/wp-content/plugins/msls/flags/de.png' );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_filtered' )->andReturn( array( $blog ) );
		$collection->shouldReceive( 'is_current_blog' )->andReturn( true );

		Functions\expect( 'is_admin' )->once()->andReturn( false );
		Functions\expect( 'is_front_page' )->once()->andReturn( false );
		Functions\expect( 'is_search' )->once()->andReturn( false );
		Functions\expect( 'is_404' )->once()->andReturn( false );
		Functions\expect( 'is_category' )->once()->andReturn( false );
		Functions\expect( 'is_tag' )->once()->andReturn( false );
		Functions\expect( 'is_tax' )->once()->andReturn( false );
		Functions\expect( 'is_date' )->once()->andReturn( false );
		Functions\expect( 'is_author' )->once()->andReturn( false );
		Functions\expect( 'is_post_type_archive' )->once()->andReturn( false );
		Functions\expect( 'get_queried_object_id' )->once()->andReturn( 42 );
		Functions\expect( 'get_option' )->once()->andReturn( array() );
		Functions\expect( 'get_permalink' )->once()->andReturn( 'https://msls.co/de/testpage/' );

		$expected = '<a href="https://msls.co/de/testpage/" title="Deutsch" class="current_language" aria-current="page"><img src="https://msls.co/wp-content/plugins/msls/flags/de.png" alt="de_DE"/> Deutsch</a>';

		$this->assertEquals( $expected, strval( new Output( $options, $collection ) ) );
	}

	public function test___toString_filter(): void {
		$blog = \Mockery::mock( Blog::class );
		$blog->shouldReceive( 'get_language' )->andReturn( 'de_DE' );
		$blog->shouldReceive( 'get_description' )->andReturn( 'Deutsch' );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_flag_url' )->once()->andReturn( 'https://msls.co/wp-content/plugins/msls/flags/de.png' );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_filtered' )->andReturn( array( $blog ) );
		$collection->shouldReceive( 'is_current_blog' )->andReturn( true );

		Functions\expect( 'is_admin' )->once()->andReturn( false );
		Functions\expect( 'is_front_page' )->once()->andReturn( false );
		Functions\expect( 'is_search' )->once()->andReturn( false );
		Functions\expect( 'is_404' )->once()->andReturn( false );
		Functions\expect( 'is_category' )->once()->andReturn( false );
		Functions\expect( 'is_tag' )->once()->andReturn( false );
		Functions\expect( 'is_tax' )->once()->andReturn( false );
		Functions\expect( 'is_date' )->once()->andReturn( false );
		Functions\expect( 'is_author' )->once()->andReturn( false );
		Functions\expect( 'is_post_type_archive' )->once()->andReturn( false );
		Functions\expect( 'get_queried_object_id' )->once()->andReturn( 42 );
		Functions\expect( 'get_option' )->once()->andReturn( array() );
		Functions\expect( 'get_permalink' )->once()->andReturn( 'https://msls.co/de/testpage/' );
		Functions\expect( 'has_filter' )->once()->with( 'msls_output_get' )->andReturn( true );

		$expected = '<a href="https://msls.co/de/testpage/" title="Deutsch"> <img src="https://msls.co/wp-content/plugins/msls/flags/de.png" alt="de_DE"/>Deutsch</a>';
		Filters\expectApplied( 'msls_output_get' )->once()->andReturn( $expected );

		$this->assertEquals( $expected, strval( new Output( $options, $collection ) ) );
	}

	public function test_get_not_fulfilled(): void {
		$blog = \Mockery::mock( Blog::class );
		$blog->shouldReceive( 'get_language' )->once()->andReturn( 'de_DE' );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_flag_url' )->once()->andReturn( 'https://msls.co/wp-content/plugins/msls/flags/de.png' );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_filtered' )->andReturn( array( $blog ) );
		$collection->shouldReceive( 'is_current_blog' )->andReturn( false );

		Functions\expect( 'is_admin' )->once()->andReturn( false );
		Functions\expect( 'is_front_page' )->once()->andReturn( false );
		Functions\expect( 'is_search' )->once()->andReturn( false );
		Functions\expect( 'is_404' )->once()->andReturn( false );
		Functions\expect( 'is_category' )->once()->andReturn( false );
		Functions\expect( 'is_tag' )->once()->andReturn( false );
		Functions\expect( 'is_tax' )->once()->andReturn( false );
		Functions\expect( 'is_date' )->once()->andReturn( false );
		Functions\expect( 'is_author' )->once()->andReturn( false );
		Functions\expect( 'is_post_type_archive' )->once()->andReturn( false );
		Functions\expect( 'get_queried_object_id' )->once()->andReturn( 42 );
		Functions\expect( 'get_option' )->once()->andReturn( array() );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();

		$this->assertEquals( array(), ( new Output( $options, $collection ) )->get( 0, false, true ) );
	}

	public function test_get_tags(): void {
		$test = $this->OutputFactory();

		$this->assertIsArray( $test->get_tags() );
	}

	public function test_set_tags(): void {
		Functions\expect( 'wp_parse_args' )->once()->andReturn( array() );

		$test = $this->OutputFactory();

		$this->assertInstanceOf( Output::class, $test->set_tags() );
	}

	/**
	 * @return array<string, array{?class-string, bool, bool}>
	 */
	public static function requirements_provider(): array {
		return array(
			'no data, translations optional'    => array( null, false, false ),
			'no data, translations required'    => array( null, true, true ),
			'options, translations optional'    => array( Options::class, false, false ),
			'options, translations required'    => array( Options::class, true, false ),
			'post options, optional'            => array( Post::class, false, false ),
			'post options without translations' => array( Post::class, true, true ),
		);
	}

	/**
	 * @param ?class-string $data_class
	 */
	#[DataProvider( 'requirements_provider' )]
	public function test_is_requirements_not_fulfilled( ?string $data_class, bool $only_with_translation, bool $expected ): void {
		$mydata = null;

		if ( null !== $data_class ) {
			Functions\expect( 'get_option' )->once()->andReturn( array() );

			$mydata = new $data_class();
		}

		$test = $this->OutputFactory();

		$this->assertSame( $expected, $test->is_requirements_not_fulfilled( $mydata, $only_with_translation, 'de_DE' ) );
	}

	public function test_get_skips_empty_url(): void {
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

		$this->assertEquals( array(), ( new Output( $options, $collection ) )->get( 0 ) );
	}

	public function test_init(): void {
		Functions\expect( '_deprecated_function' )->once();

		$options    = \Mockery::mock( Options::class );
		$collection = \Mockery::mock( Collection::class );

		Functions\expect( 'msls_options' )->once()->andReturn( $options );
		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );

		$this->assertInstanceOf( Output::class, Output::init() );
	}
}
