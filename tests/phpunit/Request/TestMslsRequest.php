<?php declare( strict_types=1 );

namespace lloc\MslsTests\Request;

use Brain\Monkey\Functions;
use lloc\Msls\Request\Fields;
use lloc\Msls\RestApi\Request;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

use function Brain\Monkey\Functions;

final class TestMslsRequest extends MslsUnitTestCase {

	#[Test]
	public function isset_with_all_fields_present_is_true(): void {
		Functions\expect( 'filter_has_var' )->once()->with( INPUT_GET, Fields::FIELD_MSLS_ID )->andReturn( true );
		Functions\expect( 'filter_has_var' )->once()->with( INPUT_GET, Fields::FIELD_MSLS_FILTER )->andReturn( true );

		$this->assertTrue( Request::isset( array( Fields::FIELD_MSLS_FILTER, Fields::FIELD_MSLS_ID ) ) );
	}

	#[Test]
	public function has_var_with_present_field_is_true(): void {
		Functions\expect( 'filter_has_var' )->once()->with( INPUT_GET, Fields::FIELD_MSLS_ID )->andReturn( true );

		$this->assertTrue( Request::has_var( Fields::FIELD_MSLS_ID ) );
	}

	public static function removedInputTypes(): iterable {
		yield 'INPUT_REQUEST' => array( 99 );
		yield 'INPUT_SESSION' => array( 6 );
	}

	#[Test]
	#[DataProvider( 'removedInputTypes' )]
	public function get_var_with_removed_input_type_gives_null( int $input_type ): void {
		$this->assertNull( Request::get_var( Fields::FIELD_MSLS_FILTER, $input_type ) );
	}

	#[Test]
	public function get_var_gives_the_filtered_value(): void {
		Functions\expect( 'filter_input' )->once()->with( INPUT_GET, Fields::FIELD_MSLS_FILTER, FILTER_SANITIZE_NUMBER_INT )->andReturn( 17 );

		$this->assertSame( 17, Request::get_var( Fields::FIELD_MSLS_FILTER ) );
	}

	#[Test]
	public function isset_with_a_missing_field_is_false(): void {
		Functions\expect( 'filter_has_var' )->once()->with( INPUT_GET, Fields::FIELD_MSLS_FILTER )->andReturn( false );

		$this->assertFalse( Request::isset( array( Fields::FIELD_MSLS_FILTER, 'non_existent_key' ) ) );
	}

	#[Test]
	public function has_var_with_unknown_field_is_false(): void {
		$this->assertFalse( Request::has_var( 'non_existent_key' ) );
	}

	#[Test]
	public function get_var_with_unknown_field_gives_null(): void {
		$this->assertNull( Request::get_var( 'non_existent_key' ) );
	}

	#[Test]
	public function get_request_reads_each_field_from_post_or_get(): void {
		Functions\expect( 'filter_has_var' )->once()->with( INPUT_POST, Fields::FIELD_POST_TYPE )->andReturn( false );
		Functions\expect( 'filter_has_var' )->once()->with( INPUT_GET, Fields::FIELD_POST_TYPE )->andReturn( true );

		Functions\expect( 'filter_input' )->once()->with( INPUT_GET, Fields::FIELD_POST_TYPE, FILTER_SANITIZE_FULL_SPECIAL_CHARS )->andReturn( 'book' );

		Functions\expect( 'filter_has_var' )->once()->with( INPUT_POST, Fields::FIELD_TAXONOMY )->andReturn( true );
		Functions\expect( 'filter_input' )->once()->with( INPUT_POST, Fields::FIELD_TAXONOMY, FILTER_SANITIZE_FULL_SPECIAL_CHARS )->andReturn( 'fantasy' );

		$expected = array(
			'post_type' => 'book',
			'taxonomy'  => 'fantasy',
		);

		$this->assertSame( $expected, Request::get_request( array( Fields::FIELD_POST_TYPE, Fields::FIELD_TAXONOMY ) ) );
	}

	#[Test]
	public function get_request_without_input_gives_empty_strings(): void {
		Functions\expect( 'filter_has_var' )->times( 4 )->andReturn( false );

		$expected = array(
			'post_type' => '',
			'taxonomy'  => '',
		);

		$this->assertSame( $expected, Request::get_request( array( Fields::FIELD_POST_TYPE, Fields::FIELD_TAXONOMY ) ) );
	}
}
