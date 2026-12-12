<?php declare( strict_types=1 );

namespace lloc\MslsTests\Registry;

use lloc\Msls\Registry\Registry;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestRegistry extends MslsUnitTestCase {

	public static function storedValues(): iterable {
		yield 'nothing stored' => array( array(), null );
		yield 'value stored' => array( array( 1 ), 1 );
		yield 'value overwritten with null' => array( array( 1, null ), null );
	}

	/**
	 * @param array<int, mixed> $values
	 * @param mixed             $expected
	 */
	#[Test]
	#[DataProvider( 'storedValues' )]
	public function get_object_gives_the_last_stored_value( array $values, $expected ): void {
		foreach ( $values as $value ) {
			Registry::set_object( 'test_var', $value );
		}

		$this->assertSame( $expected, Registry::get_object( 'test_var' ) );
	}
}
