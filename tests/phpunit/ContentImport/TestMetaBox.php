<?php

namespace lloc\MslsTests\ContentImport;

use lloc\Msls\ContentImport\MetaBox;
use lloc\MslsTests\MslsUnitTestCase;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\Test;

final class TestMetaBox extends MslsUnitTestCase {

	#[Test]
	public function render_without_translations_prints_the_disabled_notice(): void {
		$post     = \Mockery::mock( 'WP_Post' );
		$post->ID = 1;

		Functions\expect( 'get_post' )->once()->andReturn( $post );
		Functions\expect( 'get_option' )->twice()->andReturn( array() );
		Functions\expect( 'get_available_languages' )->once()->andReturn( array() );
		Functions\expect( 'get_current_blog_id' )->once()->andReturn( 1 );
		Functions\expect( 'get_blog_option' )->once()->andReturn( 'de_DE' );
		Functions\expect( 'msls_blog_collection' )->once()->andReturn( array() );

		$expected = '<p>No translated versions linked to this post: import content functionality is disabled.</p>';

		( new MetaBox() )->render();

		$this->expectOutputString( $expected );
	}

	#[Test]
	public function print_modal_html_prints_one_dialog_per_language(): void {
		Functions\when( 'wp_nonce_field' )->justReturn( '' );
		Functions\when( 'add_query_arg' )->justReturn( '' );
		Functions\when( 'esc_html_e' )->echoArg();
		Functions\when( 'plugin_dir_path' )->justReturn( '' );
		\Brain\Monkey\Filters\expectApplied( 'msls_content_import_importers_factories_map' )->andReturn( array() );

		$test     = new MetaBox();
		$property = new \ReflectionProperty( MetaBox::class, 'data' );
		$property->setValue( $test, array( array( 'msls_import' => '2|13' ), array( 'msls_import' => '3|14' ) ) );

		ob_start();
		$test->print_modal_html();
		$html = (string) ob_get_clean();

		$this->assertSame( 1, substr_count( $html, 'id="msls-import-dialog-2-13"' ) );
		$this->assertSame( 1, substr_count( $html, 'id="msls-import-dialog-3-14"' ) );
	}

	#[Test]
	public function print_modal_html_without_data_prints_nothing(): void {
		$this->expectOutputString( '' );

		( new MetaBox() )->print_modal_html();
	}
}
