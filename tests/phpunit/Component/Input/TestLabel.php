<?php declare( strict_types=1 );

namespace lloc\MslsTests\Component\Input;

use Brain\Monkey\Functions;
use lloc\Msls\Component\Input\Label;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TestLabel extends MslsUnitTestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'esc_attr' )->alias( 'htmlspecialchars' );
		Functions\when( 'esc_html' )->alias( 'htmlspecialchars' );
	}

	#[Test]
	public function render_escapes_key_and_text_once(): void {
		$this->assertSame(
			'<label for="a&amp;b">Tom &amp; Jerry</label>',
			( new Label( 'a&b', 'Tom & Jerry' ) )->render()
		);
	}
}
