<?php declare( strict_types=1 );

namespace lloc\MslsTests\Options;

use Brain\Monkey\Functions;
use lloc\Msls\Admin\Icon as MslsAdminIcon;
use lloc\Msls\ContentTypes\PostType;
use lloc\Msls\Options\Options;
use lloc\MslsTests\MslsUnitTestCase;
use lloc\MslsTests\WP_Query;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestOptions extends MslsUnitTestCase {

	private function MslsOptionsFactory(): Options {
		Functions\when( 'home_url' )->justReturn( 'https://lloc.de' );
		Functions\when( 'get_option' )->justReturn( array() );
		Functions\when( 'update_option' )->justReturn( true );

		return new Options();
	}

	public static function xDefaultSettings(): iterable {
		yield 'not set' => array( null, '' );
		yield 'blog id' => array( '3', '3' );
		yield 'none' => array( Options::X_DEFAULT_NONE, 'none' );
	}

	#[Test]
	#[DataProvider( 'xDefaultSettings' )]
	public function get_x_default_gives_the_stored_setting( ?string $setting, string $expected ): void {
		$test = $this->MslsOptionsFactory();

		if ( null !== $setting ) {
			$test->x_default = $setting;
		}

		$this->assertSame( $expected, $test->get_x_default() );
	}

	/**
	 * @return iterable<string, array{bool, int, int, int}>
	 */
	public static function maxPagesProvider(): iterable {
		yield 'the paginated blog index' => array( true, 25, 10, 3 );
		yield 'an exact number of pages' => array( true, 20, 10, 2 );
		yield 'a blog without posts' => array( true, 0, 10, 0 );
		yield 'a request which is not the blog index' => array( false, 25, 10, 0 );
	}

	#[Test]
	#[DataProvider( 'maxPagesProvider' )]
	public function get_max_pages_of_the_blog_index_divides_the_posts_by_the_page_size( bool $is_home, int $count, int $per_page, int $expected ): void {
		$test = $this->MslsOptionsFactory();

		Functions\when( 'is_home' )->justReturn( $is_home );
		Functions\when( 'is_search' )->justReturn( false );
		Functions\when( 'get_option' )->justReturn( $per_page );
		Functions\when( 'wp_count_posts' )->justReturn( (object) array( 'publish' => $count ) );

		$this->assertSame( $expected, $test->get_max_pages( 'de_DE', Options::PAGINATION_ARCHIVE ) );
	}

	#[Test]
	public function get_max_pages_of_a_search_counts_the_results(): void {
		$test = $this->MslsOptionsFactory();

		Functions\when( 'is_home' )->justReturn( false );
		Functions\when( 'is_search' )->justReturn( true );
		Functions\when( 'get_search_query' )->justReturn( 'pasta' );
		Functions\when( 'get_option' )->justReturn( 10 );

		WP_Query::$next_found_posts = 25;

		$this->assertSame( 3, $test->get_max_pages( 'de_DE', Options::PAGINATION_ARCHIVE ) );
		$this->assertSame( 'pasta', WP_Query::$last_args['s'] );
	}

	#[Test]
	public function get_max_pages_of_a_search_without_term_gives_zero(): void {
		$test = $this->MslsOptionsFactory();

		Functions\when( 'is_home' )->justReturn( false );
		Functions\when( 'is_search' )->justReturn( true );
		Functions\when( 'get_search_query' )->justReturn( '' );
		Functions\when( 'get_option' )->justReturn( 10 );

		$this->assertSame( 0, $test->get_max_pages( 'de_DE', Options::PAGINATION_ARCHIVE ) );
	}

	#[Test]
	public function get_max_pages_of_a_split_static_front_page_counts_its_pages(): void {
		$test = $this->MslsOptionsFactory();

		$post               = \Mockery::mock( '\WP_Post' );
		$post->post_content = 'One<!--nextpage-->Two<!--nextpage-->Three';

		Functions\when( 'is_front_page' )->justReturn( true );
		Functions\when( 'get_option' )->justReturn( 17 );
		Functions\expect( 'get_post' )->once()->with( 17 )->andReturn( $post );

		$this->assertSame( 3, $test->get_max_pages( 'de_DE', Options::PAGINATION_SINGLE ) );
	}

	public static function singleWithoutFrontPage(): iterable {
		yield 'blog without a static front page' => array( true, 0 );
		yield 'split post outside the front page' => array( false, 17 );
	}

	#[Test]
	#[DataProvider( 'singleWithoutFrontPage' )]
	public function get_max_pages_single_without_split_front_page_gives_zero( bool $is_front_page, int $page_on_front ): void {
		$test = $this->MslsOptionsFactory();

		Functions\when( 'is_front_page' )->justReturn( $is_front_page );
		Functions\when( 'get_option' )->justReturn( $page_on_front );
		Functions\expect( 'get_post' )->never();

		$this->assertSame( 0, $test->get_max_pages( 'de_DE', Options::PAGINATION_SINGLE ) );
	}

	#[Test]
	public function is_main_page_gives_a_bool(): void {
		Functions\when( 'is_front_page' )->justReturn( true );

		$this->assertIsBool( Options::is_main_page() );
	}

	#[Test]
	public function is_tax_page_gives_a_bool(): void {
		Functions\when( 'is_category' )->justReturn( true );

		$this->assertIsBool( Options::is_tax_page() );
	}

	#[Test]
	public function is_query_page_gives_a_bool(): void {
		Functions\when( 'is_date' )->justReturn( true );

		$this->assertIsBool( Options::is_query_page() );
	}

	#[Test]
	public function create_in_admin_gives_options(): void {
		$post_type = \Mockery::mock( PostType::class );
		$post_type->shouldReceive( 'is_taxonomy' )->once()->andReturnFalse();

		Functions\expect( 'msls_content_types' )->once()->andReturn( $post_type );

		Functions\expect( 'is_admin' )->once()->andReturnTrue();
		Functions\expect( 'get_option' )->once()->andReturn( array() );

		$this->assertInstanceOf( Options::class, Options::create() );
	}

	public static function argPresets(): iterable {
		yield 'no preset' => array( null );
		yield 'string' => array( '' );
		yield 'float' => array( 1.1 );
		yield 'array' => array( array() );
	}

	/**
	 * @param mixed $preset
	 */
	#[Test]
	#[DataProvider( 'argPresets' )]
	public function get_arg_without_args_gives_the_preset( $preset ): void {
		$this->assertSame( $preset, $this->MslsOptionsFactory()->get_arg( 0, $preset ) );
	}

	#[Test]
	public function save_replaces_the_option(): void {
		$arr = array(
			'de_DE' => 1,
			'it_IT' => 2,
		);

		Functions\expect( 'delete_option' )->once()->with( 'msls' );
		Functions\expect( 'add_option' )->once()->with( 'msls', $arr, '', true );

		$obj = $this->MslsOptionsFactory();

		$this->expectNotToPerformAssertions();
		$obj->save( $arr );
	}

	/**
	 * @return iterable<string, array{bool, mixed}>
	 */
	public static function setProvider(): iterable {
		yield 'empty array' => array( true, array() );
		yield 'filled array' => array(
			true,
			array(
				'temp' => 'abc',
				'en'   => 1,
				'us'   => 2,
			),
		);
		yield 'string' => array( false, 'Test' );
		yield 'integer' => array( false, 1 );
		yield 'float' => array( false, 1.1 );
		yield 'null' => array( false, null );
		yield 'object' => array( false, new \stdClass() );
	}

	#[Test]
	#[DataProvider( 'setProvider' )]
	public function set_accepts_only_arrays( $expected, $input ): void {
		$obj = $this->MslsOptionsFactory();

		$this->assertSame( $expected, $obj->set( $input ) );
	}

	/**
	 * @return iterable<string, array{string, array<int, string>, string|bool|int}>
	 */
	public static function getterProvider(): iterable {
		yield 'permalink falls back to the home url' => array( 'get_permalink', array( 'de_DE' ), 'https://lloc.de' );
		yield 'postlink is empty' => array( 'get_postlink', array( 'de_DE' ), '' );
		yield 'translation permalink has no fallback' => array( 'get_translation_permalink', array( 'de_DE' ), '' );
		yield 'current link is the home url' => array( 'get_current_link', array(), 'https://lloc.de' );
		yield 'not excluded' => array( 'is_excluded', array(), false );
		yield 'no content filter' => array( 'is_content_filter', array(), false );
		yield 'hint below the content' => array( 'get_content_position', array(), 'after' );
		yield 'hint priority' => array( 'get_content_priority', array(), 10 );
		yield 'ordered by language' => array( 'get_order', array(), 'language' );
		yield 'url of the plugin' => array( 'get_url', array( '/dev/test' ), 'https://msls.co/wp-content/plugins' );
	}

	/**
	 * @param array<int, string> $args
	 * @param string|bool|int    $expected
	 */
	#[Test]
	#[DataProvider( 'getterProvider' )]
	public function getters_give_their_defaults( string $method, array $args, $expected ): void {
		Functions\when( 'plugins_url' )->justReturn( 'https://msls.co/wp-content/plugins' );

		$this->assertSame( $expected, $this->MslsOptionsFactory()->$method( ...$args ) );
	}

	/**
	 * @return iterable<string, array{mixed, string}>
	 */
	public static function contentPositions(): iterable {
		yield 'before' => array( 'before', 'before' );
		yield 'after' => array( 'after', 'after' );
		yield 'unknown value' => array( 'top', 'after' );
	}

	/**
	 * @param mixed $setting
	 */
	#[Test]
	#[DataProvider( 'contentPositions' )]
	public function get_content_position_accepts_only_known_values( $setting, string $expected ): void {
		$test                   = $this->MslsOptionsFactory();
		$test->content_position = $setting;

		$this->assertSame( $expected, $test->get_content_position() );
	}

	/**
	 * @return iterable<string, array{mixed, int}>
	 */
	public static function contentPriorities(): iterable {
		yield 'string of the form' => array( '20', 20 );
		yield 'integer' => array( 1, 1 );
		yield 'not a number' => array( 'abc', 10 );
		yield 'negative' => array( '-5', 10 );
	}

	/**
	 * @param mixed $setting
	 */
	#[Test]
	#[DataProvider( 'contentPriorities' )]
	public function get_content_priority_gives_a_positive_integer( $setting, int $expected ): void {
		$test                   = $this->MslsOptionsFactory();
		$test->content_priority = $setting;

		$this->assertSame( $expected, $test->get_content_priority() );
	}

	#[Test]
	public function get_flag_url_gives_a_string(): void {
		Functions\when( 'is_admin' )->justReturn( true );
		Functions\when( 'plugins_url' )->justReturn( 'https://msls.co/wp-content/plugins' );
		Functions\when( 'plugin_dir_path' )->justReturn( dirname( __DIR__, 2 ) . '/' );

		$obj = $this->MslsOptionsFactory();

		$this->assertIsString( $obj->get_flag_url( 'de_DE' ) );
	}

	#[Test]
	public function get_available_languages_adds_american_english(): void {
		Functions\expect( 'get_available_languages' )->once()->andReturn( array( 'de_DE', 'it_IT' ) );
		Functions\expect( 'format_code_lang' )->atLeast()->once()->andReturnUsing(
			function ( $code ) {
				$map = array(
					'de_DE' => 'German',
					'it_IT' => 'Italian',
				);
				return $map[ $code ] ?? 'American English';
			}
		);

		$obj = $this->MslsOptionsFactory();

		$expected = array(
			'en_US' => 'American English',
			'de_DE' => 'German',
			'it_IT' => 'Italian',
		);
		$this->assertSame( $expected, $obj->get_available_languages() );
	}

	public static function iconTypeSettings(): iterable {
		yield 'default' => array( array(), MslsAdminIcon::TYPE_FLAG );
		yield 'admin display set' => array( array( 'admin_display' => MslsAdminIcon::TYPE_LABEL ), MslsAdminIcon::TYPE_LABEL );
	}

	/**
	 * @param array<string, string> $settings
	 */
	#[Test]
	#[DataProvider( 'iconTypeSettings' )]
	public function get_icon_type_follows_the_admin_display_setting( array $settings, string $expected ): void {
		$obj = $this->MslsOptionsFactory();
		$obj->set( $settings );

		$this->assertSame( $expected, $obj->get_icon_type() );
	}

	/**
	 * The columns after $expected are $with_front, $is_subdomain_install, $using_permalinks,
	 * $permalink_structure and $is_main_site.
	 *
	 * The two 'blogg' rows differ only in $is_main_site: the lookalike slug is never
	 * stripped, so that flag cannot change the result. They are kept as a pair on purpose,
	 * to pin down that the main site does not get the prefix re-added either.
	 *
	 * @return iterable<string, array{string|null, string, bool, bool, bool, string, bool}>
	 */
	public static function slugCheckProvider(): iterable {
		yield 'empty url returns early' => array( '', '', false, false, false, '', false );
		yield 'null url returns early' => array( null, '', false, false, false, '', false );
		yield 'subdomain install without permalinks' => array( 'https://msls.co/blog/test', 'https://msls.co/blog/test', true, true, false, '', false );
		yield 'permalinks without subdomain install' => array( 'https://msls.co/blog/test', 'https://msls.co/blog/test', true, false, true, '', false );
		yield 'no permalink structure' => array( 'https://msls.co/blog/test', 'https://msls.co/blog/test', true, true, true, '', false );
		yield 'dated structure without front, sub site' => array( 'https://msls.co/blog/2024/05/test', 'https://msls.co/blog/2024/05/test', true, true, true, '/%year%/%monthnum%/%postname%/', false );
		yield 'dated structure with front, sub site' => array( 'https://msls.co/blog/2024/05/test', 'https://msls.co/2024/05/test', true, true, true, '/blog/%year%/%monthnum%/%postname%/', false );
		yield 'postname structure without front, sub site' => array( 'https://msls.co/blog/test', 'https://msls.co/blog/test', true, true, true, '/%postname%/', false );
		yield 'postname structure with front, sub site' => array( 'https://msls.co/blog/test', 'https://msls.co/test', true, true, true, '/blog/%postname%/', false );
		yield 'dated structure without front, main site' => array( 'https://msls.co/blog/2024/05/test', 'https://msls.co/blog/2024/05/test', true, true, true, '/%year%/%monthnum%/%postname%/', true );
		yield 'dated structure with front, main site' => array( 'https://msls.co/blog/2024/05/test', 'https://msls.co/blog/2024/05/test', true, true, true, '/blog/%year%/%monthnum%/%postname%/', true );
		yield 'postname structure without front, main site' => array( 'https://msls.co/blog/test', 'https://msls.co/blog/test', true, true, true, '/%postname%/', true );
		yield 'postname structure with front, main site' => array( 'https://msls.co/blog/test', 'https://msls.co/blog/test', true, true, true, '/blog/%postname%/', true );
		yield 'lookalike slug is left alone, sub site' => array( 'https://msls.co/blogg/', 'https://msls.co/blogg/', true, true, true, '/blog/%postname%/', false );
		yield 'lookalike slug is left alone, main site' => array( 'https://msls.co/blogg/', 'https://msls.co/blogg/', true, true, true, '/blog/%postname%/', true );
		yield 'bare front is stripped down to the home url' => array( 'https://msls.co/blog/', 'https://msls.co/', true, true, true, '/blog/%postname%/', false );
	}

	#[Test]
	#[DataProvider( 'slugCheckProvider' )]
	public function check_for_blog_slug_strips_the_blog_prefix_only_where_needed( ?string $url, string $expected, bool $with_front, bool $is_subdomain_install, bool $using_permalinks, string $permalink_structure, bool $is_main_site ): void {
		global $wp_rewrite, $current_site;

		$options             = \Mockery::mock( Options::class );
		$options->with_front = $with_front;
		$wp_rewrite          = \Mockery::mock( '\WP_Rewrite' );
		$wp_rewrite->shouldReceive( 'using_permalinks' )->andReturn( $using_permalinks );
		$current_site          = \Mockery::mock( '\WP_Network' );
		$current_site->blog_id = 1;

		Functions\when( 'is_subdomain_install' )->justReturn( $is_subdomain_install );
		Functions\expect( 'home_url' )->andReturnUsing(
			function ( $url = '' ) {
				return 'https://msls.co' . $url;
			}
		);
		Functions\when( 'get_blog_option' )->justReturn( $permalink_structure );
		Functions\when( 'is_main_site' )->justReturn( $is_main_site );

		$this->assertSame( $expected, Options::check_for_blog_slug( $url, $options ) );
	}

	#[Test]
	public function get_slug_without_rewrite_setting_gives_empty_string(): void {
		$obj = $this->MslsOptionsFactory();

		$this->assertSame( '', $obj->get_slug( 'post' ) );
	}

	#[Test]
	public function option_name_is_msls(): void {
		$this->assertSame( 'msls', $this->MslsOptionsFactory()->get_option_name() );
	}
}
