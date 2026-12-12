<?php declare( strict_types=1 );

namespace lloc\MslsTests\Component\Input;

use Brain\Monkey\Functions;
use lloc\Msls\Component\Input\Option;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TestOption extends MslsUnitTestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'esc_attr' )->alias( 'htmlspecialchars' );
		Functions\when( 'esc_html' )->alias( 'htmlspecialchars' );
	}

	#[Test]
	public function render_keeps_the_selected_attribute(): void {
		Functions\expect( 'selected' )->once()->with( 'a&b', 'a&b', false )->andReturn( " selected='selected'" );

		$this->assertSame(
			'<option value="a&amp;b"  selected=\'selected\'>Tom &amp; Jerry</option>',
			( new Option( 'a&b', 'Tom & Jerry', 'a&b' ) )->render()
		);
	}
}
