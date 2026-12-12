<?php declare( strict_types=1 );

namespace lloc\MslsTests\Link;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use lloc\Msls\Link\Link;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

use function Brain\Monkey\Filters;
use function Brain\Monkey\Functions;

final class TestLink extends MslsUnitTestCase {

	#[Test]
	public function create_with_filter_gives_the_filtered_link(): void {
		Functions\expect( 'has_filter' )->once()->with( 'msls_link_create' )->andReturn( true );

		$obj     = new Link();
		$display = 0;

		Filters\expectApplied( 'msls_link_create' )->once()->andReturn( $obj );

		$obj = Link::create( $display );

		$this->assertInstanceOf( Link::class, $obj );
	}

	#[Test]
	public function get_types_lists_four_types(): void {
		$this->assertCount( 4, Link::get_types() );
	}

	#[Test]
	public function get_description_names_flag_and_description(): void {
		$this->assertSame( 'Flag and description', Link::get_description() );
	}

	#[Test]
	public function get_types_description_lists_four_descriptions(): void {
		$this->assertCount( 4, Link::get_types_description() );
	}

	#[Test]
	public function callback_wraps_the_key_in_braces(): void {
		$this->assertSame( '{Test}', Link::callback( 'Test' ) );
	}

	#[Test]
	public function to_string_gives_the_template(): void {
		$obj = Link::create( 0 );

		$this->assertSame( '<img src="{src}" alt="{alt}"/> {txt}', strval( $obj ) );
	}
}
