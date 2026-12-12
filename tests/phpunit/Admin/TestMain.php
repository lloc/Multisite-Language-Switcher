<?php declare( strict_types=1 );

namespace lloc\MslsTests\Admin;

use Brain\Monkey\Functions;
use lloc\Msls\Admin\Main;
use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\Options\Options;
use lloc\Msls\Options\Post\Post;
use lloc\Msls\Options\Tax\Tax;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

use function Brain\Monkey\Functions;

final class TestMain extends MslsUnitTestCase {

	private function MslsMainFactory(): Main {
		$options = \Mockery::mock( Options::class );

		$blog = \Mockery::mock( Blog::class );
		$blog->shouldReceive( 'get_language' )->andReturn( 'de_DE' );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_current_blog' )->andReturn( $blog );

		return new Main( $options, $collection );
	}

	#[Test]
	public function get_input_array_without_input_gives_the_current_language(): void {
		$test = $this->MslsMainFactory();

		$this->assertSame( array( 'de_DE' => 0 ), $test->get_input_array( 0 ) );
	}

	#[Test]
	public function get_input_array_reads_the_prefixed_inputs(): void {
		Functions\when( 'filter_input_array' )->justReturn(
			array(
				'some_other_key'   => 1,
				'msls_input_de_DE' => 2,
			)
		);

		$test = $this->MslsMainFactory();

		$this->assertSame( array( 'de_DE' => 2 ), $test->get_input_array( 1 ) );
	}

	public static function editCapabilityProvider(): iterable {
		yield 'post denied' => array( Post::class, 'edit_post', false );
		yield 'term granted' => array( Tax::class, 'edit_term', true );
	}

	#[Test]
	#[DataProvider( 'editCapabilityProvider' )]
	public function current_user_can_edit_checks_the_capability_of_the_type( string $options_class, string $capability, bool $can ): void {
		Functions\expect( 'current_user_can_for_site' )->once()->with( 3, $capability, 42 )->andReturn( $can );

		$this->assertSame( $can, $this->MslsMainFactory()->current_user_can_edit( 3, 42, $options_class ) );
	}

	#[Test]
	public function is_autosave_gives_a_bool(): void {
		Functions\when( 'wp_is_post_revision' )->justReturn( true );

		$test = $this->MslsMainFactory();

		$this->assertIsBool( $test->is_autosave( 0 ) );
	}

	#[Test]
	public function verify_nonce_without_nonce_fails(): void {
		$test = $this->MslsMainFactory();

		$this->assertFalse( $test->verify_nonce() );
	}

	#[Test]
	public function debugger_logs_a_string(): void {
		$capture = tmpfile();
		$backup  = ini_set( 'error_log', stream_get_meta_data( $capture )['uri'] );

		$test = $this->MslsMainFactory();

		$test->debugger( 'Test' );

		$this->assertStringContainsString( 'MSLS Debug: Test', stream_get_contents( $capture ) );

		ini_set( 'error_log', $backup );
	}

	#[Test]
	public function debugger_logs_an_object(): void {
		$capture = tmpfile();
		$backup  = ini_set( 'error_log', stream_get_meta_data( $capture )['uri'] );

		$test = $this->MslsMainFactory();

		$test->debugger( (object) array( 'test' => 'msls' ) );

		$this->assertStringContainsString( '[test] => msls', stream_get_contents( $capture ) );

		ini_set( 'error_log', $backup );
	}
}
