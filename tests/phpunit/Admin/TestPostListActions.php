<?php declare( strict_types=1 );

namespace lloc\MslsTests\Admin;

use Brain\Monkey\Filters;
use lloc\Msls\Admin\PostListActions;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestPostListActions extends MslsUnitTestCase {

	public static function buttonFilterResults(): iterable {
		yield 'filter keeps the default' => array( 'post', true );
		yield 'filter turns the button off' => array( 'page', false );
	}

	#[Test]
	#[DataProvider( 'buttonFilterResults' )]
	public function show_button_follows_the_filter( string $post_type, bool $filtered ): void {
		Filters\expectApplied( 'msls_translation_picker_button' )->once()->with( true, $post_type )->andReturn( $filtered );

		$this->assertSame( $filtered, PostListActions::show_button( $post_type ) );
	}
}
