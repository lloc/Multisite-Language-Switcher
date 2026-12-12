<?php declare( strict_types=1 );

namespace lloc\MslsTests;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class TestApi extends MslsUnitTestCase {

	protected function setUp(): void {
		parent::setUp();

		require_once __DIR__ . '/../../includes/api.php';
	}

	#[Test]
	public function get_switcher_without_output_gives_empty_string(): void {
		Functions\expect( 'apply_filters' )->once()->with( 'msls_get_output', null )->andReturn( null );

		$this->assertSame( '', msls_get_switcher() );
	}

	public static function switcherAttributes(): iterable {
		yield 'array of tags' => array( array( 'before_item' => '<li>' ), array( 'before_item' => '<li>' ) );
		yield 'empty string from the shortcode' => array( '', array() );
	}

	/**
	 * @param mixed                 $attr
	 * @param array<string, string> $tags
	 */
	#[Test]
	#[DataProvider( 'switcherAttributes' )]
	public function get_switcher_passes_the_attributes_as_tags( $attr, array $tags ): void {
		$output = \Mockery::mock();
		$output->shouldReceive( 'set_tags' )->once()->with( $tags )->andReturn( 'switcher' );

		Functions\expect( 'apply_filters' )->once()->with( 'msls_get_output', null )->andReturn( $output );

		$this->assertSame( 'switcher', msls_get_switcher( $attr ) );
	}
}
