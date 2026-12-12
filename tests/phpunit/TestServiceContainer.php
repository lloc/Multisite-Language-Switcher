<?php declare( strict_types=1 );

namespace lloc\MslsTests;

use lloc\Msls\ServiceContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestServiceContainer extends MslsUnitTestCase {

	#[Test]
	public function get_resolves_a_closure_with_the_container(): void {
		$test = new ServiceContainer(
			array(
				'answer'  => 42,
				'derived' => function ( ServiceContainer $container ): int {
					return $container->get( 'answer' ) + 1;
				},
			)
		);

		$this->assertSame( 43, $test->get( 'derived' ) );
	}

	#[Test]
	public function get_returns_a_value_definition_as_it_is(): void {
		$test = new ServiceContainer( array( 'flag' => false ) );

		$this->assertFalse( $test->get( 'flag' ) );
	}

	#[Test]
	public function get_keeps_the_resolved_entry(): void {
		$test = new ServiceContainer(
			array(
				'object' => function (): \stdClass {
					return new \stdClass();
				},
			)
		);

		$this->assertSame( $test->get( 'object' ), $test->get( 'object' ) );
	}

	#[Test]
	public function get_builds_an_undefined_class(): void {
		$test = new ServiceContainer();

		$this->assertInstanceOf( \stdClass::class, $test->get( \stdClass::class ) );
	}

	#[Test]
	public function get_throws_for_an_unknown_id(): void {
		$test = new ServiceContainer();

		$this->expectException( \RuntimeException::class );

		$test->get( 'lloc\Msls\ThereIsNoSuchClass' );
	}

	public static function entryIds(): iterable {
		yield 'defined entry' => array( 'flag', true );
		yield 'existing class' => array( \stdClass::class, true );
		yield 'unknown id' => array( 'lloc\Msls\ThereIsNoSuchClass', false );
	}

	#[Test]
	#[DataProvider( 'entryIds' )]
	public function has_knows_defined_entries_and_existing_classes( string $id, bool $expected ): void {
		$test = new ServiceContainer( array( 'flag' => false ) );

		$this->assertSame( $expected, $test->has( $id ) );
	}
}
