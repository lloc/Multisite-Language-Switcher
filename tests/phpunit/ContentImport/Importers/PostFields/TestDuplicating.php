<?php

namespace lloc\MslsTests\ContentImport\Importers\PostFields;

use Brain\Monkey\Functions;
use lloc\Msls\ContentImport\ImportCoordinates;
use lloc\Msls\ContentImport\Importers\PostFields\Duplicating;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestDuplicating extends MslsUnitTestCase {

	public static function postTypes(): iterable {
		yield 'source type without request' => array( false, 'page', 'page' );
		yield 'request type wins' => array( true, 'page', 'book' );
	}

	#[Test]
	#[DataProvider( 'postTypes' )]
	public function import_copies_the_source_post_fields_and_keeps_the_post_type( bool $in_request, string $source_type, string $expected_type ): void {
		Functions\expect( 'wp_insert_post' )->once();
		Functions\when( 'filter_has_var' )->alias(
			function ( $type, $key ) use ( $in_request ) {
				return $in_request && INPUT_POST === $type && 'post_type' === $key;
			}
		);
		Functions\when( 'filter_input' )->justReturn( 'book' );

		$post                        = \Mockery::mock( \WP_Post::class );
		$post->post_type             = $source_type;
		$post->post_excerpt          = 'excerpt';
		$post->post_title            = 'title';
		$post->post_content          = 'content';
		$post->post_content_filtered = 'content_filtered';

		$coordinates               = \Mockery::mock( ImportCoordinates::class );
		$coordinates->source_post  = $post;
		$coordinates->dest_post_id = 13;

		$result = array(
			'post_type'             => $expected_type,
			'post_content'          => 'content',
			'post_content_filtered' => 'content_filtered',
			'post_title'            => 'title',
			'post_excerpt'          => 'excerpt',
		);

		$this->assertSame( $result, ( new Duplicating( $coordinates ) )->import( array() ) );
	}

	#[Test]
	public function filter_fields_lists_the_copied_fields(): void {
		$coordinates = \Mockery::mock( ImportCoordinates::class );

		$test = new Duplicating( $coordinates );

		$result = array(
			'post_content',
			'post_content_filtered',
			'post_title',
			'post_excerpt',
		);

		$this->assertEquals( $result, $test->filter_fields() );
	}
}
