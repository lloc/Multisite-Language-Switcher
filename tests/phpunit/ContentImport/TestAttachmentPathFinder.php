<?php

namespace lloc\MslsTests\ContentImport;

use lloc\Msls\ContentImport\AttachmentPathFinder;
use lloc\MslsTests\MslsUnitTestCase;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestAttachmentPathFinder extends MslsUnitTestCase {

	/**
	 * Every row supplies the full column set: the trailing numbers are Mockery invocation
	 * counts for get_post_meta(), delete_post_meta() and get_blog_post().
	 *
	 * @return array<string, array{array<int, array<string, string>>, string, mixed, array<int, array<string, string>>, array<string, int>|null, int, int, int, object|null}>
	 */
	public static function srcsetCases(): array {
		$image_src     = 'http://example.com/image.jpg';
		$sized_src     = 'http://example.com/image-300x300.jpg';
		$msls_imported = array(
			'blog' => 1,
			'post' => 1,
		);
		$source_post   = (object) array( 'guid' => 'http://example.com/image.jpg' );

		return array(
			'attachment id zero'                => array( array(), $image_src, 0, array(), null, 0, 0, 0, null ),
			'attachment id empty string'        => array( array(), $image_src, '', array(), null, 0, 0, 0, null ),
			'attachment id null'                => array( array(), $image_src, null, array(), null, 0, 0, 0, null ),
			'no import meta'                    => array( array(), $image_src, 1, array(), '', 1, 0, 0, null ),
			'import meta without blog and post' => array( array(), $image_src, 1, array(), array( 'random' => 'item' ), 1, 1, 0, null ),
			'source post gone'                  => array( array( array( 'url' => $image_src ) ), $image_src, 1, array( array( 'url' => $image_src ) ), $msls_imported, 1, 0, 1, null ),
			'source url rewritten to itself'    => array( array( array( 'url' => $image_src ) ), $image_src, 1, array( array( 'url' => $image_src ) ), $msls_imported, 1, 0, 1, $source_post ),
			'sized source url keeps its size'   => array( array( array( 'url' => $sized_src ) ), $image_src, 1, array( array( 'url' => $sized_src ) ), $msls_imported, 1, 0, 1, $source_post ),
		);
	}

	#[Test]
	#[DataProvider( 'srcsetCases' )]
	public function filter_srcset_gives_the_expected_sources( $source, $imageSrc, $attachmentId, $expected, $msls_imported = null, $times_gpm = 0, $time_dpm = 0, $times_gbp = 0, $blog_post = null ) {
		Functions\expect( 'get_post_meta' )->times( $times_gpm )->andReturn( $msls_imported );
		Functions\expect( 'delete_post_meta' )->times( $time_dpm );
		Functions\expect( 'get_blog_post' )->times( $times_gbp )->andReturn( $blog_post );

		$test = new AttachmentPathFinder();

		$this->assertEquals( $expected, $test->filter_srcset( $source, null, $imageSrc, null, $attachmentId ) );
	}

	/**
	 * @return array<string, array{string, object, int}>
	 */
	public static function attachmentUrlCases(): array {
		$generic_obj = (object) array( 'guid' => 'http://example.com/image.jpg' );

		$post_mock       = \Mockery::mock( '\WP_Post' );
		$post_mock->guid = 'http://example.com/image.jpg';

		return array(
			'source post is not a WP_Post' => array( 'http://example.com/image.jpg', $generic_obj, 42 ),
			'no import data for the id'    => array( 'http://example.com/image.jpg', $generic_obj, 0 ),
			'source post is a WP_Post'     => array( 'http://example.com/image.jpg', $post_mock, 42 ),
		);
	}

	#[Test]
	#[DataProvider( 'attachmentUrlCases' )]
	public function filter_attachment_url_gives_the_source_guid( string $image_src, $source_post, int $attachment_id ): void {
		$msls_imported = array(
			'blog' => 1,
			'post' => 1,
		);

		Functions\expect( 'get_post_meta' )->zeroOrMoreTimes()->andReturn( $msls_imported );
		Functions\expect( 'delete_post_meta' )->zeroOrMoreTimes();
		Functions\expect( 'get_blog_post' )->zeroOrMoreTimes()->andReturn( $source_post );

		$test = new AttachmentPathFinder();

		$this->assertEquals( $source_post->guid, $test->filter_attachment_url( $image_src, $attachment_id ) );
	}

	private string $uploads = '';

	protected function setUp(): void {
		parent::setUp();

		$this->uploads = sys_get_temp_dir() . '/msls-uploads-' . uniqid();
		mkdir( $this->uploads . '/source/2026/10', 0777, true );
		mkdir( $this->uploads . '/dest/2026/10', 0777, true );
		touch( $this->uploads . '/source/2026/10/image.jpg' );
		touch( $this->uploads . '/source/2026/10/image-300x169.jpg' );
		touch( $this->uploads . '/dest/2026/10/other.jpg' );

		Functions\when( 'wp_normalize_path' )->alias(
			function ( $path ) {
				return str_replace( '\\', '/', $path );
			}
		);
	}

	protected function tearDown(): void {
		foreach ( array( 'source/2026/10/image.jpg', 'source/2026/10/image-300x169.jpg', 'dest/2026/10/other.jpg' ) as $file ) {
			@unlink( $this->uploads . '/' . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		foreach ( array( 'source/2026/10', 'source/2026', 'source', 'dest/2026/10', 'dest/2026', 'dest', '' ) as $dir ) {
			@rmdir( $this->uploads . '/' . $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		parent::tearDown();
	}

	private function linked_attachment( int $attachment_id ): void {
		Functions\expect( 'get_post_meta' )->once()->with( $attachment_id, '_msls_linked', true )->andReturn(
			array(
				'blog' => 1,
				'post' => 9,
			)
		);
		Functions\expect( 'get_attached_file' )->once()->with( $attachment_id )->andReturn( $this->uploads . '/source/2026/10/image.jpg' );
	}

	public function test_protect_linked_files_skips_source_files_until_row_deleted_and_cache_cleaned(): void {
		$this->linked_attachment( 11 );

		$source = $this->uploads . '/source/2026/10/image-300x169.jpg';

		$test = new AttachmentPathFinder();
		$test->protect_linked_files( 11 );

		$this->assertSame( '', $test->skip_file_deletion( $source ) );

		// Core flushes the comment counts with clean_post_cache() before the row and the files are deleted.
		$test->release_linked_files( 11 );
		$this->assertSame( '', $test->skip_file_deletion( $source ) );

		$test->mark_row_deleted( 11 );
		$this->assertSame( '', $test->skip_file_deletion( $source ) );

		$test->release_linked_files( 11 );
		$this->assertSame( $source, $test->skip_file_deletion( $source ) );
	}

	public function test_protect_linked_files_keeps_other_deletions(): void {
		$this->linked_attachment( 13 );

		$other = $this->uploads . '/dest/2026/10/other.jpg';

		$test = new AttachmentPathFinder();
		$test->protect_linked_files( 13 );

		$this->assertSame( $other, $test->skip_file_deletion( $other ) );
		$this->assertSame( $this->uploads . '/missing/file.jpg', $test->skip_file_deletion( $this->uploads . '/missing/file.jpg' ) );
	}

	public function test_mark_row_deleted_ignores_unprotected_attachment(): void {
		$this->linked_attachment( 14 );

		$source = $this->uploads . '/source/2026/10/image.jpg';

		$test = new AttachmentPathFinder();
		$test->protect_linked_files( 14 );

		$test->mark_row_deleted( 99 );
		$test->release_linked_files( 99 );
		$test->release_linked_files( 14 );

		$this->assertSame( '', $test->skip_file_deletion( $source ) );
	}

	public function test_protect_linked_files_ignores_unlinked_attachment(): void {
		Functions\expect( 'get_post_meta' )->once()->with( 12, '_msls_linked', true )->andReturn( '' );
		Functions\expect( 'get_attached_file' )->never();

		$source = $this->uploads . '/source/2026/10/image.jpg';

		$test = new AttachmentPathFinder();
		$test->protect_linked_files( 12 );

		$this->assertSame( $source, $test->skip_file_deletion( $source ) );
	}
}
