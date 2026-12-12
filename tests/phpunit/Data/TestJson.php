<?php declare( strict_types=1 );

namespace lloc\MslsTests\Data;

use lloc\Msls\Data\Json;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TestJson extends MslsUnitTestCase {

	#[Test]
	public function get_casts_the_values_and_sorts_by_label(): void {
		$obj = ( new Json() )->add( null, 'Test 3' )->add( '2', 'Test 2' )->add( 1, 'Test 1' );

		$expected = array(
			array(
				'value' => 1,
				'label' => 'Test 1',
			),
			array(
				'value' => 2,
				'label' => 'Test 2',
			),
			array(
				'value' => 0,
				'label' => 'Test 3',
			),
		);

		$this->assertSame( $expected, $obj->get() );
	}

	#[Test]
	public function to_string_gives_the_sorted_json(): void {
		$obj = ( new Json() )->add( null, 'Test 3' )->add( '2', 'Test 2' )->add( 1, 'Test 1' );

		$expected = '[{"value":1,"label":"Test 1"},{"value":2,"label":"Test 2"},{"value":0,"label":"Test 3"}]';

		$this->assertSame( $expected, $obj->__toString() );
	}
}
