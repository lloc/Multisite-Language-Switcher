<?php

namespace lloc\MslsTests\ContentImport;

use lloc\Msls\ContentImport\ImportCoordinates;
use lloc\Msls\ContentImport\ImportLogger;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestImportLogger extends MslsUnitTestCase {

	/**
	 * @return array<string, array{string}>
	 */
	public static function logLevels(): array {
		$data = array();

		foreach ( array( 'info', 'error', 'success' ) as $type ) {
			$data[ $type ] = array( $type );
		}

		return $data;
	}

	#[Test]
	#[DataProvider( 'logLevels' )]
	public function get_data_has_a_key_per_log_level( $key ): void {
		$coordinates = \Mockery::mock( ImportCoordinates::class );
		$test        = new ImportLogger( $coordinates );

		$this->assertArrayHasKey( $key, $test->get_data() );
	}

	/**
	 * @return iterable<string, array{string, mixed, array<string, mixed>}>
	 */
	public static function logPaths(): iterable {
		yield 'one level' => array( 'term', 'value', array( 'term' => 'value' ) );
		yield 'nested levels' => array( 'term/created/category', 'value', array( 'term' => array( 'created' => array( 'category' => 'value' ) ) ) );
		yield 'quote in a level' => array( 'term/"quoted"', 'value', array( 'term' => array( '"quoted"' => 'value' ) ) );
		yield 'array value' => array( 'meta/added', array( 'color' => 'red' ), array( 'meta' => array( 'added' => array( 'color' => 'red' ) ) ) );
	}

	/**
	 * @param array<string, mixed> $expected
	 */
	#[Test]
	#[DataProvider( 'logPaths' )]
	public function log_error_nests_the_value_under_each_path_level( string $where, $what, array $expected ): void {
		$test = new ImportLogger( \Mockery::mock( ImportCoordinates::class ) );

		$test->log_error( $where, $what );

		$this->assertSame( $expected, $test->get_data()['error'] );
	}
}
