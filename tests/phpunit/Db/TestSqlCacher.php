<?php declare( strict_types=1 );

namespace lloc\MslsTests\Db;

use Brain\Monkey\Functions;
use lloc\Msls\Db\SqlCacher;
use lloc\MslsTests\MslsUnitTestCase;

final class TestSqlCacher extends MslsUnitTestCase {

	public function test_create(): void {
		global $wpdb;

		$wpdb = \Mockery::mock( \WPDB::class );

		$this->assertInstanceOf( SqlCacher::class, SqlCacher::create( 'MslsSqlCacherTest', '' ) );
		$this->assertInstanceOf( SqlCacher::class, SqlCacher::create( 'MslsSqlCacherTest', 'abc' ) );
		$this->assertInstanceOf( SqlCacher::class, SqlCacher::create( 'MslsSqlCacherTest', array() ) );
		$this->assertInstanceOf( SqlCacher::class, SqlCacher::create( 'MslsSqlCacherTest', array( 'abc', 'def' ) ) );
	}

	public function test_set_params_method(): void {
		global $wpdb;

		$wpdb = \Mockery::mock( \WPDB::class );

		$wpdb->shouldReceive( 'prepare' )->andReturn( '' );
		$wpdb->shouldReceive( 'get_results' )->andReturn( array() );

		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'wp_cache_set' )->justReturn( true );

		$test = new SqlCacher( $wpdb, 'MslsSqlCacherTest' );

		$sql = $test->prepare(
			"SELECT blog_id FROM {$test->blogs} WHERE blog_id != %d AND site_id = %d",
			$test->blogid,
			$test->siteid
		);

		$this->assertIsString( $sql );
		$this->assertIsArray( $test->get_results( $sql ) );
	}

	public function test_cache_key_depends_on_query(): void {
		$wpdb = \Mockery::mock( \WPDB::class );
		$wpdb->shouldReceive( 'get_results' )->twice()->andReturn( array( 'de' ), array( 'it' ) );

		$cache = array();
		Functions\when( 'wp_cache_get' )->alias(
			function ( $key ) use ( &$cache ) {
				return $cache[ $key ] ?? false;
			}
		);
		Functions\when( 'wp_cache_set' )->alias(
			function ( $key, $value ) use ( &$cache ) {
				$cache[ $key ] = $value;
				return true;
			}
		);

		$test = new SqlCacher( $wpdb, 'MslsSqlCacherTest' );

		$this->assertSame( array( 'de' ), $test->get_results( 'de_DE' ) );
		$this->assertSame( array( 'it' ), $test->get_results( 'it_IT' ) );
		$this->assertSame( array( 'de' ), $test->get_results( 'de_DE' ) );
	}

	public function test_invalidate_option(): void {
		$this->expectNotToPerformAssertions();

		Functions\expect( 'wp_cache_delete' )->once()->with( 'last_changed', SqlCacher::CACHE_GROUP );

		SqlCacher::invalidate_option( 'msls_42' );
		SqlCacher::invalidate_option( 'msls' );
		SqlCacher::invalidate_option( 'blogname' );
	}
}
