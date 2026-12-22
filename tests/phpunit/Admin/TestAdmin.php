<?php declare( strict_types=1 );

namespace lloc\MslsTests\Admin;

use Brain\Monkey\Functions;
use lloc\Msls\Admin\Admin;
use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\Options\Options;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestAdmin extends MslsUnitTestCase {

	private function AdminFactory( array $users = array() ): Admin {
		Functions\when( 'get_option' )->justReturn( array() );
		Functions\when( 'update_option' )->justReturn( true );
		Functions\when( 'get_current_blog_id' )->justReturn( 1 );
		Functions\when( 'checked' )->justReturn( '' );
		Functions\when( 'selected' )->justReturn( '' );
		Functions\when( 'get_admin_url' )->justReturn( 'wp-admin' );
		Functions\when( 'get_locale' )->justReturn( 'de_DE' );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'is_empty' )->andReturns( false );
		$options->shouldReceive( 'get_available_languages' )->andReturns( array( 'de_DE', 'it_IT' ) );
		$options->shouldReceive( 'get_icon_type' )->andReturns( 'flag' );
		$options->shouldReceive( 'get_x_default' )->andReturns( '' );
		$options->shouldReceive( 'get_content_position' )->andReturns( 'before' );
		$options->shouldReceive( 'get_content_priority' )->andReturns( 20 );

		$blog = \Mockery::mock( Blog::class );
		$blog->shouldReceive( 'get_title' )->andReturns( 'abc (DEF)' );
		$blog->shouldReceive( 'get_description' )->andReturns( 'DEF' );
		$blog->userblog_id = 1;
		$blog->blogname    = 'abc';

		$blogs[] = $blog;

		$blog = \Mockery::mock( Blog::class );
		$blog->shouldReceive( 'get_title' )->andReturns( 'uvw (XYZ)' );
		$blog->shouldReceive( 'get_description' )->andReturns( 'XYZ' );
		$blog->userblog_id = 2;
		$blog->blogname    = 'uvw';

		$blogs[] = $blog;
		if ( empty( $users ) ) {
			$users = array(
				(object) array(
					'ID'            => 1,
					'user_nicename' => 'realloc',
				),
			);
		}

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_current_blog_id' )->andReturns( 1 );
		$collection->shouldReceive( 'get_plugin_active_blogs' )->andReturns( $blogs );
		$collection->shouldReceive( 'get_users' )->andReturns( $users );
		$collection->shouldReceive( 'get_objects' )->andReturns(
			array(
				1 => $blogs[0],
				2 => $blogs[1],
			)
		);

		return new Admin( $options, $collection );
	}

	/**
	 * @return iterable<string, array{array<string>, bool, string}>
	 */
	public static function problemStates(): iterable {
		$warning = '/^<div id="msls-warning" class="updated fade"><p>.*$/';

		yield 'two languages, options filled' => array( array( 'de_DE', 'it_IT' ), false, '/^$/' );
		yield 'only one language' => array( array( 'de_DE' ), false, $warning );
		yield 'no languages, options empty' => array( array(), true, $warning );
	}

	#[Test]
	#[DataProvider( 'problemStates' )]
	public function has_problems_warns_unless_two_languages_are_configured( array $languages, bool $is_empty, string $regex ): void {
		Functions\when( 'get_option' )->justReturn( array() );
		Functions\when( 'get_current_blog_id' )->justReturn( 1 );
		Functions\when( 'admin_url' )->justReturn( '' );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_available_languages' )->zeroOrMoreTimes()->andReturns( $languages );

		$collection = \Mockery::mock( Collection::class );
		$options->shouldReceive( 'is_empty' )->once()->andReturns( $is_empty );

		$this->expectOutputRegex( $regex );

		( new Admin( $options, $collection ) )->has_problems();
	}

	#[Test]
	public function subsubsub_lists_the_blogs_and_marks_the_current_one(): void {
		$obj = $this->AdminFactory();

		$expected = '<ul class="subsubsub"><li><a href="wp-admin" class="current">abc (DEF)</a> | </li><li><a href="wp-admin">uvw (XYZ)</a></li></ul>';

		$this->assertEquals( $expected, $obj->subsubsub() );
	}

	#[Test]
	public function blog_language_prints_a_select(): void {
		$obj = $this->AdminFactory();

		$this->expectOutputRegex( '/^<select id="blog_language" name="msls\[blog_language\]">.*$/' );
		$obj->blog_language();
	}

	#[Test]
	public function display_prints_the_four_link_types(): void {
		$obj = $this->AdminFactory();

		$this->expectOutputString(
			'<select id="display" name="msls[display]"><option value="0" >Flag and description</option><option value="1" >Description only</option><option value="2" >Flag only</option><option value="3" >Description and flag</option></select>'
		);
		$obj->display();
	}

	#[Test]
	public function admin_display_prints_flag_and_label(): void {
		$obj = $this->AdminFactory();

		$this->expectOutputString(
			'<select id="admin_display" name="msls[admin_display]"><option value="flag" >Flag</option><option value="label" >Label</option></select>'
		);
		$obj->admin_display();
	}

	#[Test]
	public function reference_user_prints_a_select_without_limit_note(): void {
		Functions\expect( 'wp_list_pluck' )->once()->andReturn( array( 1 => 'realloc' ) );

		$obj = $this->AdminFactory();

		ob_start();
		$obj->reference_user();
		$output = (string) ob_get_clean();

		$this->assertStringStartsWith( '<select id="reference_user" name="msls[reference_user]">', $output );
		$this->assertStringNotContainsString( 'class="description"', $output );
	}

	#[Test]
	public function reference_user_over_the_maximum_notes_the_limit(): void {
		$users = array();
		for ( $i = 1; $i <= Admin::MAX_REFERENCE_USERS + 1; $i++ ) {
			$users[] = (object) array(
				'ID'            => $i,
				'user_nicename' => 'user-' . $i,
			);
		}

		Functions\expect( 'wp_list_pluck' )->once()->andReturnUsing(
			function ( array $list ): array {
				$this->assertCount( Admin::MAX_REFERENCE_USERS, $list );

				return array_column( $list, 'user_nicename', 'ID' );
			}
		);

		$obj = $this->AdminFactory( $users );

		$this->expectOutputRegex(
			'#^<select id="reference_user" name="msls\[reference_user\]">.*</select><p class="description">The user list has been limited to 100 users\.</p>$#s'
		);
		$obj->reference_user();
	}

	#[Test]
	public function reference_user_limit_of_one_uses_the_singular(): void {
		$users = array(
			(object) array(
				'ID'            => 1,
				'user_nicename' => 'user-1',
			),
			(object) array(
				'ID'            => 2,
				'user_nicename' => 'user-2',
			),
		);

		Functions\when( 'apply_filters' )->alias(
			function ( string $hook, $value ) {
				return 'msls_max_reference_users_count' === $hook ? 1 : $value;
			}
		);

		Functions\expect( 'wp_list_pluck' )->once()->andReturnUsing(
			function ( array $list ): array {
				$this->assertCount( 1, $list );

				return array_column( $list, 'user_nicename', 'ID' );
			}
		);

		$obj = $this->AdminFactory( $users );

		$this->expectOutputRegex(
			'#^<select id="reference_user" name="msls\[reference_user\]">.*</select><p class="description">The user list has been limited to 1 user\.</p>$#s'
		);
		$obj->reference_user();
	}

	/**
	 * Every one of these renders a single settings field and writes nothing else, so a
	 * case is just the Admin method and the markup it has to produce.
	 *
	 * @return iterable<string, array{string, string}>
	 */
	public static function settingsFields(): iterable {
		$fields = array(
			'activate_autocomplete' => '<input type="checkbox" id="activate_autocomplete" name="msls[activate_autocomplete]" value="1" /> <label for="activate_autocomplete">Activate experimental autocomplete inputs</label>',
			'sort_by_description'   => '<input type="checkbox" id="sort_by_description" name="msls[sort_by_description]" value="1" /> <label for="sort_by_description">Sort languages by description</label>',
			'exclude_current_blog'  => '<input type="checkbox" id="exclude_current_blog" name="msls[exclude_current_blog]" value="1" /> <label for="exclude_current_blog">Exclude this blog from output</label>',
			'only_with_translation' => '<input type="checkbox" id="only_with_translation" name="msls[only_with_translation]" value="1" /> <label for="only_with_translation">Show only links with a translation</label>',
			'output_current_blog'   => '<input type="checkbox" id="output_current_blog" name="msls[output_current_blog]" value="1" /> <label for="output_current_blog">Display link to the current language</label>',
			'description'           => '<input type="text" class="regular-text" id="description" name="msls[description]" value="" size="40"/>',
			'before_output'         => '<input type="text" class="regular-text" id="before_output" name="msls[before_output]" value="" size="30"/>',
			'after_output'          => '<input type="text" class="regular-text" id="after_output" name="msls[after_output]" value="" size="30"/>',
			'before_item'           => '<input type="text" class="regular-text" id="before_item" name="msls[before_item]" value="" size="30"/>',
			'after_item'            => '<input type="text" class="regular-text" id="after_item" name="msls[after_item]" value="" size="30"/>',
			'content_filter'        => '<input type="checkbox" id="content_filter" name="msls[content_filter]" value="1" /> <label for="content_filter">Add hint for available translations</label>',
		);

		foreach ( $fields as $method => $expected ) {
			yield $method => array( $method, $expected );
		}
	}

	#[Test]
	#[DataProvider( 'settingsFields' )]
	public function settings_field_prints_its_input( string $method, string $expected ): void {
		$obj = $this->AdminFactory();

		$this->expectOutputString( $expected );
		$obj->{$method}();
	}

	/**
	 * @return iterable<string, array{string, mixed, string}>
	 */
	public static function rewriteSettings(): iterable {
		yield 'no rewrite' => array( 'tizio', false, '' );
		yield 'rewrite without slug' => array( 'pinko', true, '' );
		yield 'rewrite with slug' => array( 'pallino', array( 'slug' => 'pallino_slug' ), 'pallino_slug' );
	}

	/**
	 * @param mixed $rewrite
	 */
	#[Test]
	#[DataProvider( 'rewriteSettings' )]
	public function rewrite_field_shows_the_slug_of_the_post_type_read_only( string $name, $rewrite, string $value ): void {
		$obj = $this->AdminFactory();

		$post_type          = \Mockery::mock( \WP_Post_Type::class );
		$post_type->rewrite = $rewrite;

		Functions\when( 'get_post_type_object' )->justReturn( $post_type );

		$this->expectOutputString(
			sprintf( '<input type="text" class="regular-text" id="rewrite_%1$s" name="msls[rewrite_%1$s]" value="%2$s" size="30" readonly="readonly"/>', $name, $value )
		);
		$obj->{'rewrite_' . $name}( $name );
	}

	#[Test]
	public function content_priority_prints_a_select(): void {
		$obj = $this->AdminFactory();

		$this->expectOutputRegex( '/^<select id="content_priority" name="msls\[content_priority\]">.*<\/select><p class="description">.+<\/p>$/' );
		$obj->content_priority();
	}

	#[Test]
	public function content_position_prints_both_positions(): void {
		$obj = $this->AdminFactory();

		$this->expectOutputString( '<select id="content_position" name="msls[content_position]"><option value="after" >Below the content</option><option value="before" >Above the content</option></select>' );
		$obj->content_position();
	}

	#[Test]
	public function x_default_prints_the_blogs_and_a_description(): void {
		$obj = $this->AdminFactory();

		$this->expectOutputRegex( '/^<select id="x_default" name="msls\[x_default\]"><option value="" >Automatic \(main site\)<\/option><option value="1" >DEF<\/option><option value="2" >XYZ<\/option><option value="none" >None<\/option><\/select><p class="description">.+<\/p>$/' );
		$obj->x_default();
	}

	#[Test]
	public function x_default_with_filter_says_the_setting_has_no_effect(): void {
		$obj = $this->AdminFactory();

		add_filter( 'msls_output_get_alternate_links_default', '__return_empty_string' );

		$this->expectOutputRegex( '/<p class="description">A filter on msls_output_get_alternate_links_default sets the x-default entry, so this setting has no effect\.<\/p>$/' );
		$obj->x_default();
	}

	/**
	 * @return iterable<string, array{mixed, string}>
	 */
	public static function xDefaultInputs(): iterable {
		yield 'automatic' => array( '', '' );
		yield 'none' => array( 'none', 'none' );
		yield 'blog id' => array( '3', '3' );
		yield 'garbage' => array( '<script>', '' );
		yield 'negative' => array( '-1', '' );
		yield 'array' => array( array( '2' ), '' );
	}

	/**
	 * @param mixed $input
	 */
	#[Test]
	#[DataProvider( 'xDefaultInputs' )]
	public function validate_keeps_only_valid_x_default_values( $input, string $expected ): void {
		$obj = $this->AdminFactory();

		$result = $obj->validate( array( 'x_default' => $input ) );

		$this->assertSame( $expected, $result['x_default'] );
	}

	#[Test]
	public function validate_casts_display_and_trims_the_image_url(): void {
		$obj = $this->AdminFactory();

		$arr = array();
		$this->assertEquals( array( 'display' => 0 ), $obj->validate( $arr ) );
		$arr = array(
			'image_url' => '/test/',
			'display'   => '1',
		);
		$this->assertEquals(
			array(
				'image_url' => '/test',
				'display'   => 1,
			),
			$obj->validate( $arr )
		);
	}

	#[Test]
	public function set_blog_language_removes_it_from_the_options(): void {
		$obj = $this->AdminFactory();

		$arr = array(
			'abc'           => true,
			'blog_language' => 'it_IT',
		);
		$this->assertEquals( array( 'abc' => true ), $obj->set_blog_language( $arr ) );
	}

	#[Test]
	public function render_prints_the_options_page(): void {
		$obj = $this->AdminFactory();

		Functions\expect( 'settings_fields' )->once();
		Functions\expect( 'do_settings_sections' )->once();

		$this->expectOutputRegex(
			'/^<div class="wrap"><div class="icon32" id="icon-options-general"><br\/><\/div><h1>Multisite Language Switcher Options<\/h1>.*$/'
		);
		$obj->render();
	}

	#[Test]
	public function language_section_adds_one_field(): void {
		$obj = $this->AdminFactory();

		Functions\when( 'add_settings_field' )->returnArg();

		$this->assertEquals( 1, $obj->language_section() );
	}

	#[Test]
	public function main_section_adds_thirteen_fields(): void {
		$obj = $this->AdminFactory();

		Functions\expect( 'add_settings_field' )->times( 13 )->andReturnFirstArg();

		$this->assertEquals( 13, $obj->main_section() );
	}

	#[Test]
	public function advanced_section_adds_seven_fields(): void {
		$obj = $this->AdminFactory();

		Functions\expect( 'add_settings_field' )->times( 7 )->andReturnFirstArg();

		$this->assertEquals( 7, $obj->advanced_section() );
	}

	#[Test]
	public function rewrites_section_adds_one_field_per_post_type(): void {
		$obj = $this->AdminFactory();

		foreach ( array(
			'post' => 'Post',
			'page' => 'Page',
		) as $name => $label ) {
			$post_type        = \Mockery::mock( \WP_Post_Type::class );
			$post_type->name  = $name;
			$post_type->label = $label;

			$post_types[ $name ] = $post_type;
		}

		Functions\when( 'get_post_types' )->justReturn( $post_types );
		Functions\when( 'add_settings_field' )->returnArg();

		$this->assertEquals( 2, $obj->rewrites_section() );
	}

	#[Test]
	public function register_adds_the_setting_and_four_sections(): void {
		global $wp_rewrite;

		Functions\expect( 'register_setting' )->once();
		Functions\expect( 'add_settings_section' )->times( 4 );

		$wp_rewrite = \Mockery::mock( '\WP_Rewrite' );
		$wp_rewrite->shouldReceive( 'using_permalinks' )->andReturnTrue();

		$obj = $this->AdminFactory();

		$this->expectNotToPerformAssertions();
		$obj->register();
	}
}
