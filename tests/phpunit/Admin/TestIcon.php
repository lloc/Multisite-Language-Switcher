<?php declare( strict_types=1 );

namespace lloc\MslsTests\Admin;

use Brain\Monkey\Functions;
use lloc\Msls\Admin\Icon;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

final class TestIcon extends MslsUnitTestCase {

	protected string $admin_url = 'https://msls.co/wp-admin/';

	protected string $lang = 'de_DE';

	protected string $src = '/dev/german_flag.png';

	private function IconFactory( $post ): Icon {
		return ( new Icon( $post->post_type ) )
			->set_path()
			->set_language( $this->lang )
			->set_src( $this->src )
			->set_href( $post->ID );
	}

	public function get_post( $post_type, $id = 0 ): \WP_Post {
		$post              = \Mockery::mock( '\WP_Post' );
		$post->ID          = $id;
		$post->post_type   = $post_type;
		$post->post_author = $this->get_user();

		return $post;
	}

	public function get_user(): \WP_User {
		$user       = \Mockery::mock( '\WP_User' );
		$user->ID   = 1;
		$user->role = 'editor';

		return $user;
	}

	public static function postTypeFixtures(): array {
		return array(
			array(
				'post',
				'http://example.org/wp-admin/post-new.php',
				'http://example.org/wp-admin/post.php?post=2&amp;action=edit',
			),
			array(
				'page',
				'http://example.org/wp-admin/post-new.php?post_type=page',
				'http://example.org/wp-admin/post.php?post=2&amp;action=edit',
			),
		);
	}

	/**
	 * Columns: index in postTypeFixtures(), add_query_arg() calls. Only pages get a post_type query arg.
	 *
	 * @return iterable<string, array{int, int}>
	 */
	public static function postTypeProvider(): iterable {
		yield 'post' => array( 0, 0 );
		yield 'page' => array( 1, 2 );
	}

	#[Test]
	#[DataProvider( 'postTypeProvider' )]
	public function get_a_with_translation_links_to_its_edit_screen( int $index, int $add_query_arg_calls ): void {
		list ( $post_type, $create_link, $edit_link ) = $this->postTypeFixtures()[ $index ];

		Functions\expect( 'add_query_arg' )->times( $add_query_arg_calls )->andReturn( $edit_link );
		Functions\expect( 'get_edit_post_link' )->once()->andReturn( $edit_link );

		$obj = $this->IconFactory( $this->get_post( $post_type, 2 ) );

		$value = '<a title="Edit the translation in the de_DE-blog" href="' . $edit_link . '"><span class="dashicons dashicons-edit"></span></a>&nbsp;';
		$this->assertSame( $value, $obj->get_a() );
		$this->assertSame( $value, $obj->__toString() );
	}

	#[Test]
	#[DataProvider( 'postTypeProvider' )]
	public function get_a_without_translation_links_to_the_new_post_screen( int $index, int $add_query_arg_calls ): void {
		list ( $post_type, $create_link, $edit_link ) = $this->postTypeFixtures()[ $index ];

		Functions\expect( 'get_current_blog_id' )->twice()->andReturn( 1 );
		Functions\expect( 'get_admin_url' )->twice()->andReturn( $create_link );
		Functions\expect( 'add_query_arg' )->times( $add_query_arg_calls )->andReturn( $create_link );
		Functions\expect( 'get_edit_post_link' )->twice()->andReturn( null );

		$obj = $this->IconFactory( $this->get_post( $post_type ) );

		$this->assertInstanceOf( Icon::class, $obj->set_href( 0 ) );

		$value = sprintf(
			'<a title="Create a new translation in the de_DE-blog" href="%s"><span class="dashicons dashicons-plus"></span></a>&nbsp;',
			$create_link
		);
		$this->assertSame( $value, $obj->get_a() );
		$this->assertSame( $value, $obj->__toString() );
	}

	#[Test]
	#[DataProvider( 'postTypeProvider' )]
	public function get_img_renders_the_flag_and_get_edit_new_the_admin_url( int $index, int $add_query_arg_calls ): void {
		list ( $post_type, $create_link, $edit_link ) = $this->postTypeFixtures()[ $index ];

		Functions\expect( 'add_query_arg' )->times( $add_query_arg_calls )->andReturn( $edit_link );
		Functions\expect( 'get_current_blog_id' )->once()->andReturn( 1 );
		Functions\expect( 'get_admin_url' )->once()->andReturn( $this->admin_url );
		Functions\expect( 'get_edit_post_link' )->once()->andReturn( $edit_link );

		$obj = $this->IconFactory( $this->get_post( $post_type ) );

		$this->assertSame( '<img alt="de_DE" src="' . $this->src . '" />', $obj->get_img() );
		$this->assertSame( $this->admin_url, $obj->get_edit_new() );
	}

	#[Test]
	public function set_id_without_post_type_returns_the_icon(): void {
		Functions\expect( 'add_query_arg' )->once()->andReturn( 'post-new.php' );

		$obj = new Icon( null );

		$this->assertInstanceOf( Icon::class, $obj->set_id( 1 ) );
	}

	#[Test]
	public function set_id_returns_the_icon(): void {
		$obj = new Icon( 'post' );

		$this->assertInstanceOf( Icon::class, $obj->set_id( 1 ) );
	}

	#[Test]
	public function set_origin_language_returns_the_icon(): void {
		$obj = new Icon( 'post' );

		$this->assertInstanceOf( Icon::class, $obj->set_origin_language( 'it_IT' ) );
	}

	#[Test]
	public function set_icon_type_returns_the_icon(): void {
		$obj = new Icon( 'post' );

		$this->assertInstanceOf( Icon::class, $obj->set_icon_type( 'flag' ) );
	}

	/**
	 * A null language means none was set, which is what the empty expectation is about.
	 *
	 * @return iterable<string, array{string, ?string, string}>
	 */
	public static function iconTypeProvider(): iterable {
		yield 'flag with a language' => array( 'flag', 'de_DE', '<span class="flag-icon flag-icon-de">de_DE</span>' );
		yield 'label with a language' => array( 'label', 'it_IT', '<span class="language-badge it_IT"><span>it</span><span>IT</span></span>' );
		yield 'flag without a language' => array( 'flag', null, '' );
	}

	#[Test]
	#[DataProvider( 'iconTypeProvider' )]
	public function get_icon_renders_the_configured_icon_type( string $icon_type, ?string $language, string $expected ): void {
		Functions\expect( 'plugin_dir_path' )->andReturn( dirname( __DIR__, 3 ) . '/' );

		$obj = new Icon( 'post' );
		$obj->set_icon_type( $icon_type );

		if ( ! is_null( $language ) ) {
			$obj->set_language( $language );
		}

		$this->assertSame( $expected, $obj->get_icon() );
	}

	#[Test]
	public function get_edit_new_gives_the_admin_url(): void {
		$obj = new Icon( 'post' );
		$obj->set_id( 123 );
		$obj->set_origin_language( 'de_DE' );

		Functions\expect( 'add_query_arg' )->once()->andReturn( '' );
		Functions\expect( 'get_current_blog_id' )->once()->andReturn( 1 );
		Functions\expect( 'get_admin_url' )->once()->andReturn( 'fake-url' );

		$this->assertSame( 'fake-url', $obj->get_edit_new() );
	}
}
