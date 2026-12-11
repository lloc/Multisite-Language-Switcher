<?php

namespace lloc\MslsTests\ContentImport\Importers\Terms;

use Brain\Monkey\Functions;
use lloc\Msls\ContentImport\ImportCoordinates;
use lloc\Msls\ContentImport\Importers\Terms\ShallowDuplicating;
use lloc\Msls\Options\Tax\OptionsTaxInterface;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestShallowDuplicating extends MslsUnitTestCase {

	#[Test]
	public function import_with_term_error_restores_the_current_blog(): void {
		$this->track_blog_switches();

		Functions\when( 'get_taxonomies' )->justReturn( array() );
		Functions\when( 'wp_get_post_terms' )->justReturn( \Mockery::mock( 'WP_Error' ) );
		Functions\when( 'is_wp_error' )->justReturn( true );

		$coordinates                 = \Mockery::mock( ImportCoordinates::class );
		$coordinates->source_blog_id = 1;
		$coordinates->source_post_id = 42;
		$coordinates->dest_blog_id   = 2;
		$coordinates->dest_post_id   = 13;
		$coordinates->dest_lang      = 'de_DE';

		( new ShallowDuplicating( $coordinates ) )->import( array() );

		$this->assert_blog_switches_balanced();
	}

	/**
	 * @return iterable<string, array{array<string, mixed[]>, array<int, array{string, mixed}>}>
	 */
	public static function termMeta(): iterable {
		yield 'no meta' => array( array(), array() );
		yield 'one value' => array( array( 'color' => array( 'red' ) ), array( array( 'color', 'red' ) ) );
		yield 'several values for one key' => array(
			array( 'color' => array( 'red', 'blue' ) ),
			array( array( 'color', 'red' ), array( 'color', 'blue' ) ),
		);
		yield 'serialized value' => array(
			array( 'size' => array( 'a:1:{i:0;s:1:"L";}' ) ),
			array( array( 'size', array( 'L' ) ) ),
		);
	}

	/**
	 * @param array<string, mixed[]>           $meta
	 * @param array<int, array{string, mixed}> $expected
	 */
	#[Test]
	#[DataProvider( 'termMeta' )]
	public function create_local_term_adds_each_source_meta_value( array $meta, array $expected ): void {
		$added = array();

		Functions\when( 'wp_create_term' )->justReturn( array( 'term_id' => 5 ) );
		Functions\when( 'maybe_unserialize' )->alias(
			static function ( $value ) {
				return is_string( $value ) && str_starts_with( $value, 'a:' ) ? unserialize( $value ) : $value; // phpcs:ignore
			}
		);
		Functions\expect( 'get_term_meta' )->never();
		Functions\when( 'add_term_meta' )->alias(
			static function ( int $term_id, string $key, $value ) use ( &$added ): void {
				$added[] = array( $key, $value );
			}
		);

		$term           = \Mockery::mock( 'WP_Term' );
		$term->term_id  = 7;
		$term->name     = 'Colors';
		$term->taxonomy = 'category';

		$test   = new ShallowDuplicating( \Mockery::mock( ImportCoordinates::class ) );
		$method = new \ReflectionMethod( ShallowDuplicating::class, 'create_local_term' );

		$this->assertSame( 5, $method->invoke( $test, $term, \Mockery::mock( OptionsTaxInterface::class ), 'de_DE', $meta ) );
		$this->assertSame( $expected, $added );
	}
}
