<?php declare( strict_types=1 );

namespace lloc\MslsTests\Link;

use lloc\Msls\Link\ImageOnly;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TestImageOnly extends MslsUnitTestCase {

	#[Test]
	public function get_description_gives_a_string(): void {
		$this->assertIsString( ImageOnly::get_description() );
	}
}
