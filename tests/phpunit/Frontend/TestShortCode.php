<?php declare( strict_types=1 );

namespace lloc\MslsTests\Frontend;

use Brain\Monkey\Functions;
use lloc\Msls\Frontend\ShortCode;
use lloc\Msls\Options\Options;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TestShortCode extends MslsUnitTestCase {

	#[Test]
	public function init_adds_both_shortcodes(): void {
		Functions\expect( 'add_shortcode' )->once()->with( 'sc_msls_widget', array( ShortCode::class, 'render_widget' ) );
		Functions\expect( 'add_shortcode' )->once()->with( 'sc_msls', 'msls_get_switcher' );

		$this->expectNotToPerformAssertions();
		ShortCode::init();
	}

	#[Test]
	public function render_widget_on_excluded_blog_gives_empty_string(): void {
		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'is_excluded' )->andReturn( true );

		Functions\expect( 'msls_options' )->once()->andReturn( $options );

		$this->assertSame( '', ShortCode::render_widget() );
	}

	#[Test]
	public function render_widget_gives_the_widget_output(): void {
		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'is_excluded' )->andReturn( false );

		Functions\expect( 'msls_options' )->once()->andReturn( $options );

		$expected = '<div class="msls-shortcode">Widget Output</div>';

		Functions\when( 'the_widget' )->justEcho( $expected );

		$this->assertSame( $expected, ShortCode::render_widget() );
	}
}
