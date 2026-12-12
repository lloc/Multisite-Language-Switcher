<?php declare( strict_types=1 );

namespace lloc\MslsTests\Options\Query;

use Brain\Monkey\Functions;
use lloc\Msls\Db\SqlCacher;
use lloc\Msls\Options\Query\Author;
use lloc\Msls\Options\Query\Day;
use lloc\Msls\Options\Query\Month;
use lloc\Msls\Options\Query\PostType;
use lloc\Msls\Options\Query\Query;
use lloc\Msls\Options\Query\Year;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

final class TestQuery extends MslsUnitTestCase {

	protected function setUp(): void {
		parent::setUp();

		global $wpdb;

		$wpdb = \Mockery::mock( '\wpdb' );
	}

	#[Test]
	public function get_params_is_empty(): void {
		$this->assertSame( array(), Query::get_params() );
	}

	/**
	 * The order Query::create() asks WordPress in. Everything before the conditional that
	 * matches has to return false, so a case only has to name where the chain hits.
	 *
	 * @var array<int, string>
	 */
	private const CREATE_CHAIN = array( 'is_day', 'is_month', 'is_year', 'is_author', 'is_post_type_archive' );

	/**
	 * The third and fourth column are the getter Query::create() reads the archive from
	 * and how often it is called.
	 *
	 * @return iterable<string, array{?string, ?string, int, array<int, mixed>, ?class-string}>
	 */
	public static function createProvider(): iterable {
		yield 'day archive' => array( 'is_day', 'get_query_var', 6, array( 1969, 6, 26 ), Day::class );
		yield 'month archive' => array( 'is_month', 'get_query_var', 4, array( 1969, 6 ), Month::class );
		yield 'year archive' => array( 'is_year', 'get_query_var', 2, array( 1969 ), Year::class );
		yield 'author archive' => array( 'is_author', 'get_queried_object_id', 2, array( 42 ), Author::class );
		yield 'post type archive' => array( 'is_post_type_archive', 'get_query_var', 2, array( 'book' ), PostType::class );
		yield 'no archive whatever' => array( null, null, 0, array(), null );
	}

	/**
	 * @param array<int, mixed> $values
	 * @param ?class-string     $expected
	 */
	#[Test]
	#[DataProvider( 'createProvider' )]
	public function create_gives_the_options_of_the_matching_archive( ?string $matching, ?string $getter, int $getter_times, array $values, ?string $expected ): void {
		foreach ( self::CREATE_CHAIN as $conditional ) {
			Functions\expect( $conditional )->once()->andReturn( $matching === $conditional );

			if ( $matching === $conditional ) {
				break;
			}
		}

		if ( null !== $getter ) {
			Functions\expect( $getter )->times( $getter_times )->andReturnValues( $values );
			Functions\expect( 'get_option' )->once();
		}

		if ( null === $expected ) {
			$this->assertNull( Query::create() );

			return;
		}

		$this->assertInstanceOf( $expected, Query::create() );
	}

	public static function postlinkLanguages(): iterable {
		yield 'linked language' => array( 'de_DE', 1, 'https://msls.co/' );
		yield 'unlinked language' => array( 'fr_FR', 0, '' );
	}

	#[Test]
	#[DataProvider( 'postlinkLanguages' )]
	public function get_postlink_gives_the_home_url_only_for_linked_languages( string $language, int $home_url_calls, string $expected ): void {
		Functions\expect( 'get_option' )->once()->andReturn( array( 'de_DE' => 42 ) );
		Functions\expect( 'home_url' )->times( $home_url_calls )->andReturn( 'https://msls.co/' );

		$sql_cache = \Mockery::mock( SqlCacher::class );

		$this->assertSame( $expected, ( new Query( $sql_cache ) )->get_postlink( $language ) );
	}

	#[Test]
	public function get_permalink_without_translation_gives_empty_string(): void {
		Functions\expect( 'get_option' )->once()->andReturn( array( 'de_DE' => 42 ) );

		$sql_cache = \Mockery::mock( SqlCacher::class );

		$this->assertSame( '', ( new Query( $sql_cache ) )->get_permalink( 'fr_FR' ) );
	}
}
