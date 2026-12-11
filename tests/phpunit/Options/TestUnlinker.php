<?php declare( strict_types=1 );

namespace lloc\MslsTests\Options;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\Options\Unlinker;
use lloc\MslsTests\MslsUnitTestCase;

final class TestUnlinker extends MslsUnitTestCase {

	/**
	 * Option rows per blog ID, as the stubbed option API sees them
	 *
	 * @var array<int, array<string, array<string, int>>>
	 */
	private array $db = array();

	private int $blog_id = 1;

	/**
	 * @var int[]
	 */
	private array $stack = array();

	protected function setUp(): void {
		parent::setUp();

		$this->blog_id = 1;
		$this->stack   = array();

		Functions\when( 'wp_is_post_revision' )->justReturn( false );
		Functions\when( 'get_current_blog_id' )->alias(
			function (): int {
				return $this->blog_id;
			}
		);
		Functions\when( 'switch_to_blog' )->alias(
			function ( $blog_id ): bool {
				$this->stack[] = $this->blog_id;
				$this->blog_id = (int) $blog_id;

				return true;
			}
		);
		Functions\when( 'restore_current_blog' )->alias(
			function (): bool {
				$this->blog_id = (int) array_pop( $this->stack );

				return true;
			}
		);
		Functions\when( 'get_option' )->alias(
			function ( string $name ) {
				return $this->db[ $this->blog_id ][ $name ] ?? false;
			}
		);
		Functions\when( 'delete_option' )->alias(
			function ( string $name ): bool {
				unset( $this->db[ $this->blog_id ][ $name ] );

				return true;
			}
		);
		Functions\when( 'add_option' )->alias(
			function ( string $name, $value ): bool {
				$this->db[ $this->blog_id ][ $name ] = $value;

				return true;
			}
		);
	}

	private function blog( int $blog_id, string $language ): Blog {
		$blog = \Mockery::mock( Blog::class );
		$blog->shouldReceive( 'get_language' )->andReturn( $language );
		$blog->userblog_id = $blog_id;

		return $blog;
	}

	/**
	 * The request is served by blog 1 (en_US), like the collection of a real request.
	 */
	private function unlinker(): Unlinker {
		$blogs = array(
			1 => $this->blog( 1, 'en_US' ),
			2 => $this->blog( 2, 'de_DE' ),
			3 => $this->blog( 3, 'fr_FR' ),
		);

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_current_blog' )->andReturn( $blogs[1] );
		$collection->shouldReceive( 'get_objects' )->andReturn( $blogs );
		$collection->shouldReceive( 'get_object' )->andReturnUsing(
			function ( int $blog_id ) use ( $blogs ): ?Blog {
				return $blogs[ $blog_id ] ?? null;
			}
		);

		return new Unlinker( $collection );
	}

	public function test_init_builds_no_collection(): void {
		Functions\expect( 'msls_blog_collection' )->never();

		Actions\expectAdded( 'before_delete_post' )->once();
		Actions\expectAdded( 'delete_term' )->once();

		$this->expectNotToPerformAssertions();

		Unlinker::init();
	}

	public function test_delete_post_keeps_the_remaining_translations_linked(): void {
		$this->db = array(
			1 => array(
				'msls_10' => array(
					'de_DE' => 20,
					'fr_FR' => 30,
				),
			),
			2 => array(
				'msls_20' => array(
					'en_US' => 10,
					'fr_FR' => 30,
				),
			),
			3 => array(
				'msls_30' => array(
					'en_US' => 10,
					'de_DE' => 20,
				),
			),
		);

		$this->unlinker()->delete_post( 10 );

		$this->assertSame(
			array(
				1 => array(),
				2 => array( 'msls_20' => array( 'fr_FR' => 30 ) ),
				3 => array( 'msls_30' => array( 'de_DE' => 20 ) ),
			),
			$this->db
		);
		$this->assertSame( 1, $this->blog_id );
	}

	public function test_delete_post_removes_a_sibling_option_left_without_links(): void {
		$this->db = array(
			1 => array( 'msls_10' => array( 'de_DE' => 20 ) ),
			2 => array( 'msls_20' => array( 'en_US' => 10 ) ),
		);

		$this->unlinker()->delete_post( 10 );

		$this->assertSame(
			array(
				1 => array(),
				2 => array(),
			),
			$this->db
		);
	}

	public function test_delete_post_leaves_a_sibling_linked_to_another_post_alone(): void {
		$this->db = array(
			1 => array( 'msls_10' => array( 'de_DE' => 20 ) ),
			2 => array( 'msls_20' => array( 'en_US' => 11 ) ),
		);

		$this->unlinker()->delete_post( 10 );

		$this->assertSame(
			array(
				1 => array(),
				2 => array( 'msls_20' => array( 'en_US' => 11 ) ),
			),
			$this->db
		);
	}

	public function test_delete_post_while_switched_to_another_blog(): void {
		$this->db = array(
			1 => array(
				'msls_20' => array( 'de_DE' => 7 ),
				'msls_10' => array(
					'de_DE' => 20,
					'fr_FR' => 30,
				),
			),
			2 => array(
				'msls_20' => array(
					'en_US' => 10,
					'fr_FR' => 30,
				),
			),
			3 => array(
				'msls_30' => array(
					'en_US' => 10,
					'de_DE' => 20,
				),
			),
		);

		switch_to_blog( 2 );
		$this->unlinker()->delete_post( 20 );

		$this->assertSame(
			array(
				1 => array(
					'msls_20' => array( 'de_DE' => 7 ),
					'msls_10' => array( 'fr_FR' => 30 ),
				),
				2 => array(),
				3 => array( 'msls_30' => array( 'en_US' => 10 ) ),
			),
			$this->db
		);
		$this->assertSame( 2, $this->blog_id );
	}

	public function test_delete_post_skips_revisions(): void {
		$this->db = array(
			1 => array( 'msls_10' => array( 'de_DE' => 20 ) ),
			2 => array( 'msls_20' => array( 'en_US' => 10 ) ),
		);
		$before   = $this->db;

		Functions\when( 'wp_is_post_revision' )->justReturn( 9 );

		$this->unlinker()->delete_post( 10 );

		$this->assertSame( $before, $this->db );
	}

	public function test_collection_is_resolved_on_first_use(): void {
		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_object' )->once()->andReturn( null );

		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );

		$this->expectNotToPerformAssertions();

		( new Unlinker() )->delete_post( 10 );
	}

	public function test_delete_post_without_translations(): void {
		Functions\expect( 'switch_to_blog' )->never();

		$this->unlinker()->delete_post( 10 );

		$this->assertSame( array(), $this->db );
	}

	public function test_delete_term(): void {
		$this->db = array(
			1 => array( 'msls_term_5' => array( 'de_DE' => 6 ) ),
			2 => array(
				'msls_term_6' => array(
					'en_US' => 5,
					'fr_FR' => 7,
				),
			),
		);

		$this->unlinker()->delete_term( 5 );

		$this->assertSame(
			array(
				1 => array(),
				2 => array( 'msls_term_6' => array( 'fr_FR' => 7 ) ),
			),
			$this->db
		);
	}

	public function test_unlink_without_current_blog(): void {
		$this->db = array(
			1 => array( 'msls_10' => array( 'de_DE' => 20 ) ),
			2 => array( 'msls_20' => array( 'en_US' => 10 ) ),
		);
		$before   = $this->db;

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_object' )->andReturn( null );

		( new Unlinker( $collection ) )->delete_post( 10 );

		$this->assertSame( $before, $this->db );
	}
}
