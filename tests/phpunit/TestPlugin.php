<?php declare( strict_types=1 );

namespace lloc\MslsTests;

use Brain\Monkey\Functions;
use lloc\Msls\ContentImport\AttachmentPathFinder;
use lloc\Msls\Frontend\Output;
use lloc\Msls\Blog\Collection;
use lloc\Msls\Options\Options;
use lloc\Msls\Plugin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestPlugin extends MslsUnitTestCase {

	public static function enqueueProvider(): iterable {
		yield 'no admin scripts' => array( array(), 2, 0 );
		yield 'autocomplete' => array( array( 'activate_autocomplete' => true ), 3, 1 );
		yield 'quick create' => array( array( 'activate_quick_create' => true ), 3, 1 );
	}

	#[Test]
	#[DataProvider( 'enqueueProvider' )]
	public function custom_enqueue_adds_the_scripts_of_the_active_features( array $props, int $urls, int $scripts ): void {
		Functions\expect( 'is_admin_bar_showing' )->once()->andReturnTrue();
		Functions\expect( 'wp_enqueue_style' )->twice();
		Functions\expect( 'plugins_url' )->times( $urls )->andReturn( 'https://msls.co/wp-content/plugins' );
		Functions\expect( 'wp_enqueue_script' )->times( $scripts );

		$options = \Mockery::mock( Options::class );
		foreach ( $props as $name => $value ) {
			$options->$name = $value;
		}

		$this->expectNotToPerformAssertions();
		( new Plugin( $options ) )->custom_enqueue();
	}

	#[Test]
	public function custom_enqueue_without_admin_bar_adds_nothing(): void {
		Functions\expect( 'is_admin_bar_showing' )->once()->andReturnFalse();

		$options = \Mockery::mock( Options::class );

		$options->activate_autocomplete = true;

		$test = new Plugin( $options );

		$this->expectNotToPerformAssertions();
		$test->custom_enqueue();
	}

	#[Test]
	public function message_handler_prints_a_warning(): void {
		$this->expectOutputString( '<div id="msls-warning" class="error"><p>Test</p></div>' );

		Plugin::message_handler( 'Test' );
	}

	#[Test]
	public function dirname_prefixes_the_plugin_folder(): void {
		$expected = 'multisite-language-switcher/subpath';
		$this->assertSame( $expected, Plugin::dirname( '/subpath' ) );
	}

	#[Test]
	public function uninstall_cleans_up_every_blog(): void {
		Functions\expect( 'delete_option' )->times( 3 )->andReturn( false );
		Functions\expect( 'is_multisite' )->once()->andReturn( true );

		global $wpdb;
		$wpdb = \Mockery::mock( '\wpdb' );
		$wpdb->shouldReceive( 'prepare' )->andReturn( '' );
		$wpdb->shouldReceive( 'get_results' )->andReturn( array() );

		$blogs = array(
			(object) array( 'blog_id' => 1 ),
			(object) array( 'blog_id' => 2 ),
		);

		Functions\expect( 'wp_cache_get' )->once()->andReturn( $blogs );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'is_excluded' )->andReturn( false );

		Functions\expect( 'switch_to_blog' )->times( count( $blogs ) );
		Functions\expect( 'restore_current_blog' )->times( count( $blogs ) );

		$test = new Plugin( $options );

		$test->uninstall();

		$this->expectNotToPerformAssertions();
	}

	#[Test]
	public function cleanup_stops_when_the_option_was_not_deleted(): void {
		Functions\expect( 'delete_option' )->once()->andReturn( false );

		Plugin::cleanup();

		$this->expectNotToPerformAssertions();
	}

	#[Test]
	public function cleanup_deletes_the_link_options_after_the_main_option(): void {
		Functions\expect( 'delete_option' )->once()->andReturn( true );

		global $wpdb;
		$wpdb = \Mockery::mock( '\wpdb' );
		$wpdb->shouldReceive( 'prepare' )->andReturn( '' );
		$wpdb->shouldReceive( 'esc_like' )->andReturnArg( 0 );
		$wpdb->shouldReceive( 'query' )->andReturn( true );

		Plugin::cleanup();

		$this->expectNotToPerformAssertions();
	}

	#[Test]
	public function plugin_dir_path_resolves_inside_the_plugin_folder(): void {
		Functions\expect( 'plugin_dir_path' )->once()->andReturnUsing(
			function () {
				return trailingslashit( dirname( MSLS_PLUGIN__FILE__ ) );
			}
		);

		$expected = '/var/www/html/wp-content/plugins/multisite-language-switcher/dist/msls-widget-block';
		$this->assertSame( $expected, Plugin::plugin_dir_path( 'dist/msls-widget-block' ) );
	}

	#[Test]
	public function print_alternate_links_without_blogs_prints_an_empty_line(): void {
		Functions\expect( 'is_admin' )->once()->andReturn( false );
		Functions\expect( 'is_front_page' )->once()->andReturn( true );
		Functions\expect( 'get_option' )->once()->andReturn( array() );

		$options = \Mockery::mock( Options::class );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_objects' )->twice()->andReturn( array() );

		Functions\expect( 'msls_options' )->once()->andReturn( $options );
		Functions\expect( 'msls_blog_collection' )->twice()->andReturn( $collection );
		Functions\expect( 'msls_output' )->once()->andReturn( Output::create() );

		$this->expectOutputString( '' . PHP_EOL );

		Plugin::print_alternate_links();
	}

	#[Test]
	public function activate_registers_the_uninstall_hook(): void {
		Functions\expect( 'register_uninstall_hook' )->once();

		Plugin::activate();

		$this->expectOutputString( '' );
	}

	#[Test]
	public function init_hooks_the_linked_attachment_protection(): void {
		$options                          = \Mockery::mock( Options::class );
		$options->activate_content_import = false;

		Functions\when( 'msls_options' )->justReturn( $options );
		Functions\when( 'register_activation_hook' )->justReturn( true );
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'is_admin' )->justReturn( false );

		Plugin::init();

		$finder = AttachmentPathFinder::instance();

		$this->assertSame( 1, has_action( 'delete_attachment', array( $finder, 'protect_linked_files' ) ) );
		$this->assertSame( 10, has_action( 'deleted_post', array( $finder, 'mark_row_deleted' ) ) );
		$this->assertSame( 10, has_action( 'clean_post_cache', array( $finder, 'release_linked_files' ) ) );
		$this->assertSame( PHP_INT_MAX, has_filter( 'wp_delete_file', array( $finder, 'skip_file_deletion' ) ) );
	}
}
