<?php declare( strict_types=1 );

namespace lloc\MslsTests\Admin;

use Brain\Monkey\Functions;
use lloc\Msls\Admin\IconTaxonomy;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TestIconTaxonomy extends MslsUnitTestCase {

	const LANGUAGE  = 'de_DE';
	const IMAGE_SRC = '/dev/german_flag.png';

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'get_query_var' )->justReturn( 'post_tag' );
		Functions\when( 'get_taxonomies' )->justReturn( array() );
		Functions\expect( 'add_query_arg' )->twice()->andReturn( 'https://msls.co/added-args' );
	}

	#[Test]
	public function get_img_renders_the_flag_image(): void {
		$obj = ( new IconTaxonomy( 'post_tag' ) )->set_path()->set_language( self::LANGUAGE )->set_src(
			self::IMAGE_SRC
		);

		$expected = sprintf( '<img alt="de_DE" src="%s" />', self::IMAGE_SRC );

		$this->assertSame( $expected, $obj->get_img() );
	}

	#[Test]
	public function get_edit_new_gives_the_new_term_url(): void {
		$admin_url = 'https://msls.co/wp-admin/?new_tag';

		Functions\expect( 'get_admin_url' )->once()->andReturn( $admin_url );
		Functions\expect( 'get_current_blog_id' )->once()->andReturn( 1 );

		$obj = ( new IconTaxonomy( 'post_tag' ) )->set_path()->set_language( self::LANGUAGE )->set_src(
			self::IMAGE_SRC
		);

		$this->assertSame( $admin_url, $obj->get_edit_new() );
	}

	#[Test]
	public function set_href_with_term_links_to_its_edit_screen(): void {
		Functions\expect( 'get_edit_term_link' )->once()->andReturn( 'get-edit-post-link' );

		$obj = ( new IconTaxonomy( 'post_tag' ) )->set_path()->set_language( self::LANGUAGE )->set_src(
			self::IMAGE_SRC
		);

		$this->assertInstanceOf( IconTaxonomy::class, $obj->set_href( 42 ) );

		$expected = '<a title="Edit the translation in the de_DE-blog" href="get-edit-post-link"><span class="dashicons dashicons-edit"></span></a>&nbsp;';

		$this->assertSame( $expected, $obj->get_a() );
		$this->assertSame( $expected, $obj->__toString() );
	}

	#[Test]
	public function set_href_without_term_links_to_the_new_term_screen(): void {
		Functions\expect( 'get_current_blog_id' )->twice()->andReturn( 1 );
		Functions\expect( 'get_edit_term_link' )->once()->andReturn( '' );
		Functions\expect( 'get_admin_url' )->twice()->andReturn( 'admin-url-empty' );

		$obj = ( new IconTaxonomy( 'post_tag' ) )->set_path()->set_language( self::LANGUAGE )->set_src(
			self::IMAGE_SRC
		);

		$this->assertInstanceOf( IconTaxonomy::class, $obj->set_href( 0 ) );

		$expected = '<a title="Create a new translation in the de_DE-blog" href="admin-url-empty"><span class="dashicons dashicons-plus"></span></a>&nbsp;';

		$this->assertSame( $expected, $obj->get_a() );
		$this->assertSame( $expected, $obj->__toString() );
	}
}
