<?php declare( strict_types=1 );

namespace lloc\MslsTests;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestDeprecated extends MslsUnitTestCase {

	/**
	 * Maps every deprecated global to the arguments it is called with and the function it
	 * has to forward to.
	 *
	 * @return iterable<string, array{string, array<int, mixed>, string}>
	 */
	public static function deprecatedFunctions(): iterable {
		$legacy_functions = array(
			'get_the_msls'              => array( array( null ), 'msls_get_switcher' ),
			'the_msls'                  => array( array(), 'msls_the_switcher' ),
			'get_msls_flag_url'         => array( array( 'en' ), 'msls_get_flag_url' ),
			'get_msls_blog_description' => array( array( 'en' ), 'msls_get_blog_description' ),
			'get_msls_permalink'        => array( array( 'en' ), 'msls_get_permalink' ),
		);

		foreach ( $legacy_functions as $legacy => list( $args, $replacement ) ) {
			yield $legacy => array( $legacy, $args, $replacement );
		}
	}

	/**
	 * @param array<int, mixed> $args
	 */
	#[Test]
	#[DataProvider( 'deprecatedFunctions' )]
	public function legacy_function_warns_and_forwards( string $legacy, array $args, string $replacement ): void {
		Functions\expect( '_deprecated_function' )->once();
		Functions\expect( $replacement )->once()->andReturn( '' );

		$legacy( ...$args );

		$this->expectNotToPerformAssertions();
	}
}
