<?php declare( strict_types=1 );

namespace lloc\MslsTests\Registry;

use lloc\Msls\Registry\GetSet;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestGetSet extends MslsUnitTestCase {

	#[Test]
	public function new_object_is_empty(): void {
		$this->assertTrue( ( new GetSet() )->is_empty() );
	}

	public static function clearingActions(): iterable {
		yield 'unset' => array( 'unset' );
		yield 'empty string' => array( 'empty' );
	}

	#[Test]
	#[DataProvider( 'clearingActions' )]
	public function clearing_the_only_property_makes_the_object_empty_again( string $action ): void {
		$obj      = new GetSet();
		$obj->abc = 'Test';

		$this->assertFalse( $obj->is_empty() );

		if ( 'unset' === $action ) {
			unset( $obj->abc );
		} else {
			$obj->abc = '';
		}

		$this->assertTrue( $obj->is_empty() );
	}

	#[Test]
	public function set_property_can_be_read_and_is_set(): void {
		$obj      = new GetSet();
		$obj->abc = 'test';

		$this->assertSame( 'test', $obj->abc );
		$this->assertTrue( isset( $obj->abc ) );
	}

	#[Test]
	public function has_value_is_true_for_a_set_property(): void {
		$obj        = new GetSet();
		$obj->a_key = 'test';

		$this->assertTrue( $obj->has_value( 'a_key' ) );
	}

	#[Test]
	public function reset_empties_the_array(): void {
		$obj       = new GetSet();
		$obj->temp = 'test';

		$this->assertSame( array( 'temp' => 'test' ), $obj->get_arr() );

		$obj->reset();

		$this->assertSame( array(), $obj->get_arr() );
	}
}
