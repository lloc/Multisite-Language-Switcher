<?php declare( strict_types=1 );

namespace lloc\MslsTests\Options\Tax;

use Brain\Monkey\Functions;
use lloc\Msls\Options\Tax\Category;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

use function Brain\Monkey\Functions;

final class TestCategory extends MslsUnitTestCase {

	#[Test]
	public function get_postlink_without_language_gives_a_string(): void {
		Functions\expect( 'get_option' )->once()->andReturn( array() );

		$obj = new Category( 0 );

		$this->assertIsString( $obj->get_postlink( '' ) );
	}
}
