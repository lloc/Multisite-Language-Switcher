<?php declare( strict_types=1 );

namespace lloc\MslsTests\Component\Input;

use Brain\Monkey\Functions;
use lloc\Msls\Component\Input\Checkbox;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TestCheckbox extends MslsUnitTestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'esc_attr' )->alias( 'htmlspecialchars' );
		Functions\when( 'esc_html' )->alias( 'htmlspecialchars' );
	}

	#[Test]
	public function render_escapes_key_once(): void {
		Functions\expect( 'checked' )->once()->with( 1, '1', false )->andReturn( " checked='checked'" );

		$this->assertSame(
			'<input type="checkbox" id="a&amp;b" name="msls[a&amp;b]" value="1"  checked=\'checked\'/>',
			( new Checkbox( 'a&b', '1' ) )->render()
		);
	}
}
