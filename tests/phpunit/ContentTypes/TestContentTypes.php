<?php declare( strict_types=1 );

namespace lloc\MslsTests\ContentTypes;

use Brain\Monkey\Functions;
use lloc\Msls\ContentTypes\ContentTypes;
use lloc\Msls\ContentTypes\PostType;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

use function Brain\Monkey\Functions;

final class TestContentTypes extends MslsUnitTestCase {

	#[Test]
	public function create_in_post_context_gives_post_type(): void {
		Functions\expect( 'get_post_types' )->once()->andReturn( array() );

		$obj = ContentTypes::create();

		$this->assertInstanceOf( PostType::class, $obj );
	}

	#[Test]
	public function post_type_context_is_no_taxonomy(): void {
		Functions\expect( 'get_post_types' )->once()->andReturn( array() );

		$this->assertFalse( ContentTypes::create()->is_taxonomy() );
	}
}
