<?php declare( strict_types=1 );

namespace lloc\MslsTests\Blog;

use Brain\Monkey\Functions;
use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\Options\Options;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestCollection extends MslsUnitTestCase {

	const TOTAL_USERS = 3210;

	/**
	 * Captures the last user-id argument passed to the mocked
	 * `get_blogs_of_user()`. Reset in setUp(); read by individual tests that
	 * verify the int cast in `Collection::get_blogs_of_reference_user()`.
	 *
	 * @var mixed
	 */
	protected $captured_user_id = null;

	protected function setUp(): void {
		parent::setUp();

		$this->captured_user_id = null;

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_order' )->andReturn( 'description' );
		$options->shouldReceive( 'is_excluded' )->andReturn( false );
		$options->shouldReceive( 'has_value' )->andReturn( false );

		Functions\expect( 'msls_options' )->atLeast()->once()->andReturn( $options );

		$a = \Mockery::mock( Blog::class );
		$b = \Mockery::mock( Blog::class );
		$c = \Mockery::mock( Blog::class );

		$a->userblog_id = 1;
		$b->userblog_id = 2;
		$c->userblog_id = 3;

		Functions\expect( 'get_current_blog_id' )->atLeast()->once()->andReturn( 1 );
		Functions\expect( 'get_users' )->atLeast()->once()->andReturn( array() );
		Functions\expect( 'get_blogs_of_user' )->atLeast()->once()->andReturnUsing(
			function ( $user_id ) use ( $a, $b, $c ) {
				$this->captured_user_id = $user_id;
				return array( $a, $b, $c );
			}
		);

		Functions\expect( 'get_blog_option' )->atLeast()->once()->andReturnUsing(
			function ( $blog_id, $option ) {
				$wplang = array(
					1 => 'de_DE',
					2 => 'it_IT',
					3 => 'fr_FR',
				);

				$msls = array(
					1 => array( 'description' => 'Deutsch' ),
					2 => array( 'description' => 'Italiano' ),
					3 => array( 'description' => 'Français' ),
				);

				switch ( $option ) {
					case 'active_plugins':
						$value = in_array(
							$blog_id,
							array( 1, 2 )
						) ? array( 'multisite-language-switcher/MultisiteLanguageSwitcher.php' ) : array();
						break;
					case 'WPLANG':
						$value = $wplang[ $blog_id ] ?? false;
						break;
					case 'msls':
							$value = $msls[ $blog_id ] ?? false;
						break;
				}

				return $value;
			}
		);
	}

	/**
	 * The second column is the fallback description, false where the call passes none.
	 *
	 * @return iterable<string, array{int, string|false, string|false}>
	 */
	public static function configuredBlogDescriptionProvider(): iterable {
		yield 'unknown blog falls back to the given description' => array( 0, 'Test', 'Test' );
		yield 'german blog' => array( 1, false, 'Deutsch' );
		yield 'italian blog' => array( 2, false, 'Italiano' );
		yield 'french blog' => array( 3, false, 'Français' );
		yield 'unknown blog without a fallback' => array( 4, false, false );
	}

	/**
	 * @param string|false $description
	 * @param string|false $expected
	 */
	#[Test]
	#[DataProvider( 'configuredBlogDescriptionProvider' )]
	public function configured_blog_description_comes_from_the_blog_options( int $blog_id, $description, $expected ): void {
		Functions\expect( 'get_site_option' )->once()->andReturn( array() );

		$obj = new Collection();

		$this->assertSame( $expected, $obj->get_configured_blog_description( $blog_id, $description ) );
	}

	#[Test]
	public function blogs_of_reference_user_gives_an_array(): void {
		Functions\expect( 'get_site_option' )->once()->andReturn( array() );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'has_value' )->andReturn( true );

		$obj = new Collection();

		$this->assertIsArray( $obj->get_blogs_of_reference_user( $options ) );
	}

	#[Test]
	public function blogs_of_reference_user_casts_a_string_user_id_to_int(): void {
		Functions\expect( 'get_site_option' )->once()->andReturn( array() );

		$options                 = \Mockery::mock( Options::class );
		$options->reference_user = '5';
		$options->shouldReceive( 'has_value' )->with( 'reference_user' )->andReturn( true );

		$obj = new Collection();
		$obj->get_blogs_of_reference_user( $options );

		$this->assertSame( 5, $this->captured_user_id );
	}

	#[Test]
	public function blogs_of_reference_user_without_reference_user_asks_for_user_zero(): void {
		Functions\expect( 'get_site_option' )->once()->andReturn( array() );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'has_value' )->with( 'reference_user' )->andReturn( false );

		$obj = new Collection();
		$obj->get_blogs_of_reference_user( $options );

		$this->assertSame( 0, $this->captured_user_id );
	}

	public static function currentBlogProvider(): iterable {
		yield 'current blog' => array( 1, true );
		yield 'other blog' => array( 2, false );
	}

	#[Test]
	#[DataProvider( 'currentBlogProvider' )]
	public function is_current_blog_compares_the_blog_id( int $blog_id, bool $expected ): void {
		Functions\expect( 'get_site_option' )->once()->andReturn( array() );

		$blog              = \Mockery::mock( Blog::class );
		$blog->userblog_id = $blog_id;

		$this->assertSame( $expected, ( new Collection() )->is_current_blog( $blog ) );
	}

	#[Test]
	public function get_object_gives_the_blog_or_null(): void {
		Functions\expect( 'get_site_option' )->once()->andReturn( array() );

		$obj = new Collection();

		$this->assertInstanceOf( Blog::class, $obj->get_object( 1 ) );
		$this->assertNull( $obj->get_object( 4 ) );
	}

	#[Test]
	public function is_plugin_active_when_network_activated_is_true_for_every_blog(): void {
		Functions\expect( 'get_site_option' )->once()->andReturn(
			array( 'multisite-language-switcher/MultisiteLanguageSwitcher.php' => 'Multisite Language Switcher' )
		);

		$obj = new Collection();

		$this->assertTrue( $obj->is_plugin_active( 4 ) );
	}

	/**
	 * @return iterable<string, array{int, bool}>
	 */
	public static function isPluginActiveProvider(): iterable {
		yield 'configured blog' => array( 1, true );
		yield 'second blog' => array( 2, true );
		yield 'unconfigured blog' => array( 3, false );
	}

	#[Test]
	#[DataProvider( 'isPluginActiveProvider' )]
	public function is_plugin_active_reads_the_active_plugins_of_the_blog( int $blog_id, bool $expected ): void {
		Functions\expect( 'get_site_option' )->once()->andReturn( array() );

		$obj = new Collection();

		$this->assertSame( $expected, $obj->is_plugin_active( $blog_id ) );
	}

	/**
	 * Blog 1 is the current one, blog 3 has the plugin deactivated.
	 *
	 * @return iterable<string, array{string, array<int, mixed>, int|bool|int[]}>
	 */
	public static function getterProvider(): iterable {
		yield 'current blog id' => array( 'get_current_blog_id', array(), 1 );
		yield 'has the current blog' => array( 'has_current_blog', array(), true );
		yield 'objects' => array( 'get_objects', array(), array( 1, 2 ) );
		yield 'plugin active blogs' => array( 'get_plugin_active_blogs', array(), array( 1, 2 ) );
		yield 'plugin active sources' => array( 'get_plugin_active_blogs', array( true ), array( 2 ) );
		yield 'all but the current blog' => array( 'get', array(), array( 2 ) );
		yield 'filtered' => array( 'get_filtered', array(), array( 2 ) );
		yield 'filtered explicitly' => array( 'get_filtered', array( true ), array( 2 ) );
		yield 'single user' => array( 'get_users', array( array( 'ID' ), 1 ), array() );
		yield 'massive users' => array( 'get_users', array( array( 'ID' ), self::TOTAL_USERS ), array() );
	}

	/**
	 * @param array<int, mixed> $args
	 * @param int|bool|int[]    $expected
	 */
	#[Test]
	#[DataProvider( 'getterProvider' )]
	public function getters_give_the_expected_blogs( string $method, array $args, $expected ): void {
		Functions\expect( 'get_site_option' )->once()->andReturn( array() );

		$result = ( new Collection() )->$method( ...$args );
		if ( is_array( $result ) ) {
			// Blog objects are compared by their id.
			$result = array_values( array_map( fn( $blog ) => $blog->userblog_id, $result ) );
		}

		$this->assertSame( $expected, $result );
	}

	#[Test]
	public function get_current_blog_gives_a_blog(): void {
		Functions\expect( 'get_site_option' )->once()->andReturn( array() );

		$obj = new Collection();

		$this->assertInstanceOf( Blog::class, $obj->get_current_blog() );
	}

	/**
	 * A null blog id means the call passes no argument at all.
	 *
	 * @return iterable<string, array{?int, string}>
	 */
	public static function blogLanguageProvider(): iterable {
		yield 'german blog' => array( 1, 'de_DE' );
		yield 'italian blog' => array( 2, 'it_IT' );
		yield 'french blog' => array( 3, 'fr_FR' );
		yield 'current blog by default' => array( null, 'de_DE' );
	}

	#[Test]
	#[DataProvider( 'blogLanguageProvider' )]
	public function get_blog_language_gives_the_locale_of_the_blog( ?int $blog_id, string $expected ): void {
		Functions\expect( 'get_site_option' )->once()->andReturn( array() );

		$obj = new Collection();

		$this->assertSame( $expected, $obj->get_blog_language( $blog_id ) );
	}

	/**
	 * @return iterable<string, array{string, ?int}>
	 */
	public static function blogIdProvider(): iterable {
		yield 'german' => array( 'de_DE', 1 );
		yield 'italian' => array( 'it_IT', 2 );
		yield 'not a msls blog' => array( 'fr_FR', null );
	}

	#[Test]
	#[DataProvider( 'blogIdProvider' )]
	public function get_blog_id_finds_the_blog_by_locale( string $language, ?int $expected ): void {
		Functions\expect( 'get_site_option' )->once()->andReturn( array() );

		$obj = new Collection();

		$this->assertSame( $expected, $obj->get_blog_id( $language ) );
	}
}
