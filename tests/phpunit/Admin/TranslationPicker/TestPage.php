<?php declare( strict_types=1 );

namespace lloc\MslsTests\Admin\TranslationPicker;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use lloc\Msls\Admin\TranslationPicker\Page;
use lloc\Msls\Blog\Blog;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestPage extends MslsUnitTestCase {

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function pageSlugs(): iterable {
		yield 'post' => array( 'post', 'msls-translation-picker-post' );
		yield 'page' => array( 'page', 'msls-translation-picker-page' );
		yield 'event' => array( 'event', 'msls-translation-picker-event' );
	}

	#[Test]
	#[DataProvider( 'pageSlugs' )]
	public function page_slug_includes_the_post_type( string $post_type, string $expected ): void {
		$this->assertSame( $expected, Page::page_slug( $post_type ) );
	}

	/**
	 * Only the built-in post type lives on the bare edit.php, and an empty post type has
	 * no parent at all.
	 *
	 * @return iterable<string, array{string, string}>
	 */
	public static function parentSlugs(): iterable {
		yield 'built-in post' => array( 'post', 'edit.php' );
		yield 'built-in page' => array( 'page', 'edit.php?post_type=page' );
		yield 'custom type' => array( 'event', 'edit.php?post_type=event' );
		yield 'empty post type' => array( '', '' );
	}

	#[Test]
	#[DataProvider( 'parentSlugs' )]
	public function parent_slug_points_to_the_list_of_the_post_type( string $post_type, string $expected ): void {
		$this->assertSame( $expected, Page::parent_slug( $post_type ) );
	}

	#[Test]
	public function new_slug_adds_the_post_type_except_for_posts(): void {
		$this->assertSame( 'post-new.php', Page::new_slug( 'post' ) );
		$this->assertSame( 'post-new.php?post_type=page', Page::new_slug( 'page' ) );
	}

	#[Test]
	public function url_for_posts_adds_the_page_to_edit_php(): void {
		Functions\expect( 'admin_url' )
			->once()
			->with( 'edit.php' )
			->andReturn( 'https://example.tld/wp-admin/edit.php' );

		Functions\expect( 'add_query_arg' )
			->once()
			->andReturnUsing(
				function ( $args, $url ) {
					return $url . '?' . http_build_query( $args );
				}
			);

		$result = Page::url( 'post' );

		$this->assertSame(
			'https://example.tld/wp-admin/edit.php?page=msls-translation-picker-post',
			$result
		);
	}

	#[Test]
	public function url_for_other_post_types_adds_the_page_to_their_list(): void {
		Functions\expect( 'admin_url' )
			->once()
			->with( 'edit.php?post_type=page' )
			->andReturn( 'https://example.tld/wp-admin/edit.php?post_type=page' );

		Functions\expect( 'add_query_arg' )
			->once()
			->andReturnUsing(
				function ( $args, $url ) {
					return $url . '&' . http_build_query( $args );
				}
			);

		$result = Page::url( 'page' );

		$this->assertSame(
			'https://example.tld/wp-admin/edit.php?post_type=page&page=msls-translation-picker-page',
			$result
		);
	}

	/**
	 * @return iterable<string, array{string, string, int|false}>
	 */
	public static function perPageOptions(): iterable {
		yield 'picker option' => array( 'msls_tp_per_page', '42', 42 );
		yield 'non-positive value' => array( 'msls_tp_per_page', '0', Page::PER_PAGE_DEFAULT );
		yield 'unrelated option ignored' => array( 'unrelated_option', '5', false );
	}

	/**
	 * @param int|false $expected
	 */
	#[Test]
	#[DataProvider( 'perPageOptions' )]
	public function save_per_page_option_stores_only_the_picker_option( string $option, string $value, $expected ): void {
		$this->assertSame( $expected, Page::save_per_page_option( false, $option, $value ) );
	}

	public static function menuFilterResults(): iterable {
		yield 'filter keeps the default' => array( 'post', true );
		yield 'filter turns the menu off' => array( 'page', false );
	}

	#[Test]
	#[DataProvider( 'menuFilterResults' )]
	public function show_menu_follows_the_filter( string $post_type, bool $filtered ): void {
		Filters\expectApplied( 'msls_translation_picker_menu' )->once()->with( true, $post_type )->andReturn( $filtered );

		$this->assertSame( $filtered, Page::show_menu( $post_type ) );
	}

	/**
	 * @param int[] $blog_ids
	 *
	 * @return Blog[]
	 */
	private function blogs( array $blog_ids ): array {
		Functions\when( 'get_blog_option' )->justReturn( 'de_DE' );

		return array_map( fn( int $id ) => new Blog( (object) array( 'userblog_id' => $id ), 'Test' ), $blog_ids );
	}

	#[Test]
	public function listable_blogs_leaves_out_blogs_the_user_cannot_read(): void {
		Functions\when( 'current_user_can_for_site' )->alias( fn( $blog_id, $capability ) => 3 === $blog_id && 'read' === $capability );

		$blogs = $this->blogs( array( 2, 3 ) );

		$this->assertSame( array( $blogs[1] ), Page::listable_blogs( $blogs, 1 ) );
	}

	#[Test]
	public function listable_blogs_follows_the_capability_filter(): void {
		Functions\when( 'current_user_can_for_site' )->justReturn( false );
		Filters\expectApplied( 'msls_quick_create_capability' )->once()->with( false, 0, 2, 1, 'read' )->andReturn( true );

		$blogs = $this->blogs( array( 2 ) );

		$this->assertSame( $blogs, Page::listable_blogs( $blogs, 1 ) );
	}

	/**
	 * @return iterable<string, array{int, int[], int}>
	 */
	public static function requestedSources(): iterable {
		yield 'available blog' => array( 3, array( 2, 3 ), 3 );
		yield 'unavailable blog' => array( 5, array( 2, 3 ), 0 );
		yield 'unavailable blog with a single source' => array( 5, array( 2 ), 0 );
		yield 'no request with a single source' => array( 0, array( 2 ), 2 );
		yield 'no request with several sources' => array( 0, array( 2, 3 ), 0 );
		yield 'nothing available' => array( 5, array(), 0 );
	}

	/**
	 * @param int[] $blog_ids
	 */
	#[Test]
	#[DataProvider( 'requestedSources' )]
	public function resolve_source_accepts_only_available_blogs( int $source, array $blog_ids, int $expected ): void {
		$this->assertSame( $expected, Page::resolve_source( $source, $this->blogs( $blog_ids ) ) );
	}
}
