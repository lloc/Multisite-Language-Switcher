<?php declare( strict_types=1 );

namespace lloc\MslsTests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use lloc\Msls\Registry\Registry;
use PHPUnit\Framework\TestCase;

class MslsUnitTestCase extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		\Mockery::namedMock( 'WooCommerce', \stdClass::class );

		Functions\when( '__' )->returnArg();
		Functions\when( '_n' )->alias(
			function ( string $single, string $plural, int $number ): string {
				return 1 === $number ? $single : $plural;
			}
		);
		Functions\when( 'esc_attr' )->returnArg();
		Functions\when( 'esc_html' )->returnArg();
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'wp_kses' )->returnArg();
		Functions\when( 'wp_kses_post' )->returnArg();
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'wp_kses_allowed_html' )->justReturn( array() );
		Functions\when( 'wp_cache_get_last_changed' )->justReturn( '1' );
	}

	protected function tearDown(): void {
		Registry::clear();

		\Mockery::close();
		Monkey\tearDown();

		parent::tearDown();
	}
}
