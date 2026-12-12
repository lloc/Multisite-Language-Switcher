<?php declare( strict_types=1 );

namespace lloc\MslsTests\ContentTypes;

use Brain\Monkey\Functions;
use lloc\Msls\ContentTypes\PostType;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

use function Brain\Monkey\Functions;

final class TestPostType extends MslsUnitTestCase {

	private function MslsPostTypeFactory(): PostType {
		Functions\when( 'get_post_types' )->justReturn( array() );
		Functions\when( 'get_post_type' )->justReturn( array() );

		return new PostType();
	}

	#[Test]
	public function is_post_type_gives_true(): void {
		$test = $this->MslsPostTypeFactory();

		$this->assertTrue( $test->is_post_type() );
	}

	#[Test]
	public function acl_request_gives_empty_string(): void {
		$test = $this->MslsPostTypeFactory();

		$this->assertSame( '', $test->acl_request() );
	}
}
