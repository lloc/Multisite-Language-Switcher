<?php

namespace lloc\MslsTests\ContentImport\Importers\PostThumbnail;

use Brain\Monkey\Functions;
use lloc\Msls\ContentImport\ImportCoordinates;
use lloc\Msls\ContentImport\Importers\PostThumbnail\Linking;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestLinking extends MslsUnitTestCase {

	/**
	 * @return iterable<string, array{int}>
	 */
	public static function sourcesWithoutThumbnail(): iterable {
		yield 'no thumbnail set' => array( 0 );
		yield 'thumbnail attachment deleted' => array( 99 );
	}

	#[Test]
	#[DataProvider( 'sourcesWithoutThumbnail' )]
	public function import_without_source_thumbnail_restores_the_current_blog( int $thumbnail_id ): void {
		$this->track_blog_switches();

		Functions\when( 'get_post_thumbnail_id' )->justReturn( $thumbnail_id );
		Functions\when( 'get_post' )->justReturn( null );

		$coordinates                 = \Mockery::mock( ImportCoordinates::class );
		$coordinates->source_blog_id = 1;
		$coordinates->source_post_id = 42;
		$coordinates->dest_blog_id   = 2;
		$coordinates->dest_post_id   = 13;

		$this->assertSame( array(), ( new Linking( $coordinates ) )->import( array() ) );
		$this->assert_blog_switches_balanced();
	}

	/**
	 * @return iterable<string, array{int[], int}>
	 */
	public static function destinationAttachments(): iterable {
		yield 'existing attachment is reused' => array( array( 55 ), 55 );
		yield 'new attachment is created' => array( array(), 66 );
	}

	/**
	 * @param int[] $found
	 */
	#[Test]
	#[DataProvider( 'destinationAttachments' )]
	public function import_sets_the_thumbnail_of_the_destination_post( array $found, int $expected_id ): void {
		$this->track_blog_switches();

		$source_attachment       = \Mockery::mock( 'WP_Post' );
		$source_attachment->guid = 'http://example.com/uploads/image.jpg';

		Functions\when( 'get_post_thumbnail_id' )->justReturn( 7 );
		Functions\when( 'get_post' )->justReturn( $source_attachment );
		Functions\when( 'get_post_meta' )->justReturn( 'image.jpg' );
		Functions\when( 'wp_upload_dir' )->justReturn(
			array(
				'path'   => '/uploads/2026/12',
				'subdir' => '/2026/12',
			)
		);
		Functions\when( 'untrailingslashit' )->alias( 'rtrim' );
		Functions\when( 'wp_check_filetype' )->justReturn( array( 'type' => 'image/jpeg' ) );
		Functions\when( 'maybe_serialize' )->alias( 'serialize' );
		Functions\expect( 'get_posts' )->once()->with(
			array(
				'post_type'      => 'attachment',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_msls_linked',
				'meta_value'     => serialize(
					array(
						'blog' => 1,
						'post' => 7,
					)
				),
			)
		)->andReturn( $found );
		Functions\when( 'wp_insert_attachment' )->justReturn( 66 );
		Functions\when( 'add_post_meta' )->justReturn( true );
		Functions\when( 'update_post_meta' )->justReturn( true );
		Functions\expect( 'set_post_thumbnail' )->once()->with( 13, $expected_id )->andReturn( true );

		$coordinates                 = \Mockery::mock( ImportCoordinates::class );
		$coordinates->source_blog_id = 1;
		$coordinates->source_post_id = 42;
		$coordinates->dest_blog_id   = 2;
		$coordinates->dest_post_id   = 13;

		( new Linking( $coordinates ) )->import( array() );

		$this->assert_blog_switches_balanced();
	}
}
