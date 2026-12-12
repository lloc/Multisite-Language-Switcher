<?php declare( strict_types=1 );

namespace lloc\MslsTests\Data;

use lloc\Msls\Data\LanguageArray;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TestLanguageArray extends MslsUnitTestCase {

	private function MslsLanguageArrayFactory(): LanguageArray {
		$arr = array(
			'fr_FR' => 0, // not ok, value 0 is not ok as blog_id
			'it'    => 1,
			'de_DE' => 2,
			'x'     => 3, // not ok, minlength of string is 2
		);

		return new LanguageArray( $arr );
	}

	#[Test]
	public function get_val_gives_zero_for_rejected_entries(): void {
		$obj = $this->MslsLanguageArrayFactory();

		$this->assertEquals( 1, $obj->get_val( 'it' ) );
		$this->assertEquals( 0, $obj->get_val( 'fr_FR' ) );
	}

	#[Test]
	public function get_arr_leaves_out_the_given_language(): void {
		$obj = $this->MslsLanguageArrayFactory();

		$this->assertEquals(
			array(
				'it'    => 1,
				'de_DE' => 2,
			),
			$obj->get_arr()
		);
		$this->assertEquals( array( 'it' => 1 ), $obj->get_arr( 'de_DE' ) );
	}

	#[Test]
	public function set_adds_a_valid_entry(): void {
		$obj = $this->MslsLanguageArrayFactory();

		$this->assertEquals(
			array(
				'it'    => 1,
				'de_DE' => 2,
			),
			$obj->get_arr()
		);
		$obj->set( 'fr_FR', 3 );
		$this->assertEquals(
			array(
				'it'    => 1,
				'de_DE' => 2,
				'fr_FR' => 3,
			),
			$obj->get_arr()
		);
	}

	#[Test]
	public function get_arr_without_valid_input_gives_empty_array(): void {
		$this->assertSame(
			array(),
			( new LanguageArray(
				array(
					'x'     => 1,
					'de_DE' => 0,
				)
			) )->get_arr()
		);
	}
}
