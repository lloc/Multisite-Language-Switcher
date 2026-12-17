<?php declare( strict_types=1 );

namespace lloc\MslsTests\Admin;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use lloc\Msls\Admin\MetaBox;
use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\ContentTypes\PostType;
use lloc\Msls\Data\Json;
use lloc\Msls\Options\Options;
use lloc\Msls\Options\Post\Post;
use lloc\Msls\Request\Fields;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

final class TestMetaBox extends MslsUnitTestCase {

	private function MetaBoxFactory( array $props = array() ): MetaBox {
		Functions\when( 'plugin_dir_path' )->justReturn( dirname( __DIR__, 3 ) . '/' );

		$blog = \Mockery::mock( Blog::class );
		$blog->shouldReceive( 'get_language' )->andReturn( 'de_DE' );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_icon_type' )->andReturn( 'flag' );

		$options->activate_quick_create = false;
		foreach ( $props as $name => $value ) {
			$options->$name = $value;
		}

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get' )->andReturn( array( $blog ) );
		$collection->shouldReceive( 'has_current_blog' )->andReturnTrue();
		$collection->shouldReceive( 'get_current_blog' )->andReturn( $blog );
		$collection->shouldReceive( 'get_blog_id' )->andReturn( 1 );

		return new MetaBox( $options, $collection );
	}

	#[Test]
	public function init_adds_the_meta_box_and_save_hooks(): void {
		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'is_excluded' )->andReturn( false );

		$collection = \Mockery::mock( Collection::class );

		Functions\expect( 'msls_options' )->once()->andReturn( $options );
		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );

		Actions\expectAdded( 'add_meta_boxes' )->once();
		Actions\expectAdded( 'save_post' )->once();
		Actions\expectAdded( 'trashed_post' )->never();

		$this->expectNotToPerformAssertions();
		MetaBox::init();
	}

	public static function suggestProvider(): iterable {
		yield 'numeric search' => array( 17, '17', '17', 0, 'Test' );
		yield 'post search with source' => array( 2, 'post', 'test', 99, 'Test Post' );
	}

	#[Test]
	#[DataProvider( 'suggestProvider' )]
	public function suggest_filters_and_prints_the_matching_posts( int $blog_id, string $post_type, string $search, int $source_id, string $title ): void {
		$post     = \Mockery::mock( 'WP_Post' );
		$post->ID = 42;

		Functions\expect( 'filter_has_var' )->times( 3 )->andReturnTrue();
		Functions\expect( 'filter_input' )->twice()->with( INPUT_POST, Fields::FIELD_BLOG_ID, FILTER_SANITIZE_NUMBER_INT )->andReturn( $blog_id );
		Functions\expect( 'filter_input' )->twice()->with( INPUT_POST, Fields::FIELD_POST_TYPE, FILTER_SANITIZE_FULL_SPECIAL_CHARS )->andReturn( $post_type );
		Functions\expect( 'filter_input' )->twice()->with( INPUT_POST, Fields::FIELD_S, FILTER_SANITIZE_FULL_SPECIAL_CHARS )->andReturn( $search );
		Functions\expect( 'filter_input' )->once()->with( INPUT_POST, Fields::FIELD_SOURCE_ID, FILTER_SANITIZE_NUMBER_INT )->andReturn( $source_id );
		Functions\expect( 'get_post_stati' )->once()->andReturn( array( 'pending', 'draft', 'future' ) );
		Functions\expect( 'get_the_title' )->once()->andReturn( $title );
		Functions\expect( 'get_posts' )->once()->andReturn( array( $post ) );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'current_user_can_for_site' )->justReturn( true );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();
		Functions\expect( 'wp_reset_postdata' )->once();
		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_die' )->once()->andReturnUsing(
			function ( $output ) {
				echo $output;
			}
		);

		$results = array(
			array(
				'value' => 42,
				'label' => $title,
			),
		);

		Filters\expectApplied( 'msls_meta_box_suggest_results' )->once()->with( $results, \Mockery::type( 'array' ) );

		$this->expectOutputString( json_encode( $results ) );

		MetaBox::suggest();
	}

	#[Test]
	public function suggest_without_capability_prints_an_empty_list(): void {
		Functions\expect( 'filter_has_var' )->once()->andReturnTrue();
		Functions\expect( 'filter_input' )->twice()->with( INPUT_POST, Fields::FIELD_BLOG_ID, FILTER_SANITIZE_NUMBER_INT )->andReturn( 3 );
		Functions\expect( 'filter_input' )->once()->with( INPUT_POST, Fields::FIELD_POST_TYPE, FILTER_SANITIZE_FULL_SPECIAL_CHARS )->andReturn( 'post' );
		Functions\expect( 'filter_input' )->once()->with( INPUT_POST, Fields::FIELD_S, FILTER_SANITIZE_FULL_SPECIAL_CHARS )->andReturn( 'secret' );
		Functions\expect( 'filter_input' )->once()->with( INPUT_POST, Fields::FIELD_SOURCE_ID, FILTER_SANITIZE_NUMBER_INT )->andReturn( 0 );
		Functions\expect( 'get_post_stati' )->never();
		Functions\expect( 'current_user_can_for_site' )->once()->with( 3, 'edit_posts' )->andReturn( false );
		Functions\expect( 'get_posts' )->never();
		Functions\expect( 'switch_to_blog' )->once()->with( 3 );
		Functions\expect( 'restore_current_blog' )->once();
		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_die' )->once()->andReturnUsing(
			function ( $output ) {
				echo $output;
			}
		);

		$this->expectOutputString( '[]' );

		MetaBox::suggest();
	}

	#[Test]
	public function get_suggested_fields_skips_unreadable_posts(): void {
		$public     = \Mockery::mock( 'WP_Post' );
		$public->ID = 1;
		$draft      = \Mockery::mock( 'WP_Post' );
		$draft->ID  = 2;

		Functions\expect( 'get_posts' )->once()->andReturn( array( $public, $draft ) );
		Functions\expect( 'current_user_can' )->twice()->andReturnUsing(
			function ( $capability, $post_id ) {
				return 'read_post' === $capability && 1 === $post_id;
			}
		);
		Functions\expect( 'get_the_title' )->once()->with( $public )->andReturn( 'Public' );
		Functions\expect( 'wp_reset_postdata' )->once();

		$json = MetaBox::get_suggested_fields( new Json(), array() );

		$this->assertSame(
			array(
				array(
					'value' => 1,
					'label' => 'Public',
				),
			),
			$json->get()
		);
	}

	#[Test]
	public function get_suggested_fields_without_posts_keeps_the_json(): void {
		Functions\expect( 'wp_reset_postdata' )->once();
		Functions\expect( 'get_posts' )->once()->andReturn( array() );

		$json = \Mockery::mock( Json::class );
		$args = array();

		$this->assertSame( $json, MetaBox::get_suggested_fields( $json, $args ) );
	}

	/**
	 * @return iterable<string, array{int, string, string}>
	 */
	public static function renderOptionProvider(): iterable {
		yield 'selected' => array( 1, 'selected="selected"', '<option value="1" selected="selected">Test</option>' );
		yield 'not selected' => array( 2, '', '<option value="1" >Test</option>' );
	}

	#[Test]
	#[DataProvider( 'renderOptionProvider' )]
	public function render_option_marks_the_current_post_as_selected( int $current, string $selected, string $expected ): void {
		Functions\expect( 'selected' )->once()->andReturn( $selected );
		Functions\expect( 'get_the_title' )->once()->andReturn( 'Test' );

		$this->assertSame( $expected, $this->MetaBoxFactory()->render_option( 1, $current ) );
	}

	#[Test]
	public function render_options_renders_one_option_per_post(): void {
		$post     = \Mockery::mock( 'WP_Post' );
		$post->ID = 42;

		Functions\expect( 'get_posts' )->once()->andReturn( array( $post ) );
		Functions\expect( 'get_post_stati' )->once()->andReturn( array( 'pending', 'draft', 'future' ) );
		Functions\expect( 'selected' )->once()->andReturn( 'selected="selected"' );
		Functions\expect( 'get_the_title' )->once()->andReturn( 'A random title' );

		$test = $this->MetaBoxFactory();

		$this->assertSame( '<option value="42" selected="selected">A random title</option>', $test->render_options( 'post', 42 ) );
	}

	/**
	 * @return iterable<string, array{bool, bool}>
	 */
	public static function addProvider(): iterable {
		yield 'content import and autocomplete on' => array( true, true );
		yield 'content import and autocomplete off' => array( false, false );
	}

	#[Test]
	#[DataProvider( 'addProvider' )]
	public function add_registers_the_meta_boxes_for_each_post_type( $content_import, $autocomplete ) {
		$post_type = \Mockery::mock( \WP_Post_Type::class );
		$post_type->shouldReceive( 'get' )->once()->andReturn( array( 'post', 'page' ) );

		Functions\expect( 'add_meta_box' )->times( $content_import ? 4 : 2 );
		Functions\expect( 'msls_post_type' )->once()->andReturn( $post_type );
		Actions\expectAdded( 'admin_footer' )->times( $content_import ? 1 : 0 );

		$this->expectNotToPerformAssertions();

		$this->MetaBoxFactory(
			array(
				'activate_content_import' => $content_import,
				'activate_autocomplete'   => $autocomplete,
			)
		)->add();
	}

	#[Test]
	public function render_select_for_flat_post_type_renders_a_select_and_create_link(): void {
		global $post;

		$post     = \Mockery::mock( 'WP_Post' );
		$post->ID = 42;

		$post_type = \Mockery::mock( PostType::class );
		$post_type->shouldReceive( 'is_taxonomy' )->once()->andReturnFalse();

		Functions\expect( 'msls_content_types' )->once()->andReturn( $post_type );

		$wp_post_type               = \Mockery::mock( \WP_Post_Type::class );
		$wp_post_type->hierarchical = false;

		Functions\expect( 'get_post_type' )->once()->andReturn( 'page' );
		Functions\expect( 'get_option' )->once()->andReturn( array() );
		Functions\expect( 'get_blog_option' )->once()->andReturn( '' );
		Functions\expect( 'get_post_status' )->once()->andReturn( 'draft' );
		Functions\expect( 'wp_nonce_field' )->once()->andReturn( 'nonce_field' );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();
		Functions\expect( 'add_query_arg' )->times( 3 )->andReturn( 'query_args' );
		Functions\expect( 'get_post_type_object' )->once()->andReturn( $wp_post_type );
		Functions\expect( 'get_post_stati' )->once()->andReturn( array( 'draft', 'public', 'private' ) );
		Functions\expect( 'get_posts' )->once()->andReturn( array() );
		Functions\expect( 'get_current_blog_id' )->times( 3 )->andReturn( 1 );
		Functions\expect( 'get_admin_url' )->twice()->andReturn( 'admin-url-empty' );

		$expected = '<ul><li><label for="msls_input_de_DE" class="msls-icon-wrapper flag"><a title="Create a new translation in the de_DE-blog" href="admin-url-empty"><span class="flag-icon flag-icon-de">de_DE</span></a>&nbsp;</label><select name="msls_input_de_DE"><option value="0"></option></select><a class="msls-create-new" href="admin-url-empty" target="_blank" title="Create a new translation in the de_DE-blog"><span class="dashicons dashicons-plus"></span></a></li></ul>';
		$this->expectOutputString( $expected );

		$this->MetaBoxFactory()->render_select();
	}

	#[Test]
	public function render_select_for_hierarchical_post_type_renders_the_page_dropdown(): void {
		global $post;

		$post     = \Mockery::mock( 'WP_Post' );
		$post->ID = 42;

		$post_type = \Mockery::mock( PostType::class );
		$post_type->shouldReceive( 'is_taxonomy' )->once()->andReturnFalse();

		Functions\expect( 'msls_content_types' )->once()->andReturn( $post_type );

		$wp_post_type               = \Mockery::mock( \WP_Post_Type::class );
		$wp_post_type->hierarchical = true;

		Functions\expect( 'get_post_type' )->once()->andReturn( 'page' );
		Functions\expect( 'get_option' )->once()->andReturn( array( 'de_DE' => 42 ) );
		Functions\expect( 'get_blog_option' )->once()->andReturn( '' );
		Functions\expect( 'get_post_status' )->once()->andReturn( 'draft' );
		Functions\expect( 'wp_nonce_field' )->once()->andReturn( 'nonce_field' );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();
		Functions\expect( 'add_query_arg' )->once()->andReturn( 'query_args' );
		Functions\expect( 'get_post_type_object' )->once()->andReturn( $wp_post_type );
		Functions\expect( 'wp_dropdown_pages' )->once()->andReturn( '<select name="msls_input_region_Code"><option value="0">--some value</option></select>' );
		Functions\expect( 'get_edit_post_link' )->twice()->andReturn( 'edit-post-link' );
		Functions\expect( 'get_current_blog_id' )->once()->andReturn( 1 );

		$expected = '<ul><li><label for="msls_input_de_DE" class="msls-icon-wrapper flag"><a title="Edit the translation in the de_DE-blog" href="edit-post-link"><span class="flag-icon flag-icon-de">de_DE</span></a>&nbsp;</label><select name="msls_input_region_Code"><option value="0">--some value</option></select><a class="msls-edit-link" href="edit-post-link" target="_blank" title="Edit the translation in the de_DE-blog"><span class="dashicons dashicons-external"></span></a></li></ul>';
		$this->expectOutputString( $expected );

		$this->MetaBoxFactory()->render_select();
	}

	/**
	 * The numeric columns are Mockery invocation counts for the WordPress functions the
	 * rendering calls, not domain data.
	 *
	 * @return iterable<string, array{array<string, int>, int, int, int, int, int, string}>
	 */
	public static function renderInputProvider(): iterable {
		yield 'existing translation renders an edit link' => array( array( 'de_DE' => 42 ), 1, 1, 0, 2, 1, '<ul><li class=""><label for="msls_title_" class="msls-icon-wrapper flag"><a title="Edit the translation in the de_DE-blog" href="edit-post-link"><span class="flag-icon flag-icon-de">de_DE</span></a>&nbsp;</label><input type="hidden" id="msls_id_" name="msls_input_de_DE" value="42"/><input class="msls_title" id="msls_title_" name="msls_title_" type="text" value="Test"/><a class="msls-edit-link" href="edit-post-link" target="_blank" title="Edit the translation in the de_DE-blog"><span class="dashicons dashicons-external"></span></a></li></ul><input type="hidden" name="msls_post_type" id="msls_post_type" value="page"/><input type="hidden" name="msls_action" id="msls_action" value="suggest_posts"/><input type="hidden" name="msls_source_id" id="msls_source_id" value="42"/>' );
		yield 'missing translation renders a create link' => array( array( 'en_US' => 17 ), 0, 3, 2, 0, 3, '<ul><li class=""><label for="msls_title_" class="msls-icon-wrapper flag"><a title="Create a new translation in the de_DE-blog" href="admin-url-empty"><span class="flag-icon flag-icon-de">de_DE</span></a>&nbsp;</label><input type="hidden" id="msls_id_" name="msls_input_de_DE" value=""/><input class="msls_title" id="msls_title_" name="msls_title_" type="text" value=""/><a class="msls-create-new" href="admin-url-empty" target="_blank" title="Create a new translation in the de_DE-blog"><span class="dashicons dashicons-plus"></span></a></li></ul><input type="hidden" name="msls_post_type" id="msls_post_type" value="page"/><input type="hidden" name="msls_action" id="msls_action" value="suggest_posts"/><input type="hidden" name="msls_source_id" id="msls_source_id" value="42"/>' );
	}

	#[Test]
	#[DataProvider( 'renderInputProvider' )]
	public function render_input_renders_an_edit_or_create_link( $option, $the_title_times, $current_blog_id_times, $admin_url_times, $edit_post_link_times, $add_query_arg_times, $expected ) {
		global $post;

		$post     = \Mockery::mock( 'WP_Post' );
		$post->ID = 42;

		$post_type = \Mockery::mock( PostType::class );
		$post_type->shouldReceive( 'is_taxonomy' )->once()->andReturnFalse();
		$post_type->shouldReceive( 'get_request' )->never();

		Functions\expect( 'msls_content_types' )->once()->andReturn( $post_type );

		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();
		Functions\expect( 'get_post_type' )->once()->andReturn( 'page' );
		Functions\expect( 'get_option' )->once()->andReturn( $option );
		Functions\expect( 'get_blog_option' )->once()->andReturn( '' );
		Functions\expect( 'get_post_status' )->once()->andReturn( 'draft' );
		Functions\expect( 'wp_nonce_field' )->once()->andReturn( 'nonce_field' );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\expect( 'get_the_title' )->times( $the_title_times )->andReturn( 'Test' );
		Functions\expect( 'get_current_blog_id' )->times( $current_blog_id_times )->andReturn( 1 );
		Functions\expect( 'get_admin_url' )->times( $admin_url_times )->andReturn( 'admin-url-empty' );
		Functions\expect( 'get_edit_post_link' )->times( $edit_post_link_times )->andReturn( 'edit-post-link' );
		Functions\expect( 'add_query_arg' )->times( $add_query_arg_times )->andReturn( 'query_args' );

		$this->expectOutputString( $expected );

		$this->MetaBoxFactory()->render_input();
	}

	#[Test]
	public function render_input_hides_the_title_of_an_unreadable_post(): void {
		global $post;

		$post     = \Mockery::mock( 'WP_Post' );
		$post->ID = 42;

		$post_type = \Mockery::mock( PostType::class );
		$post_type->shouldReceive( 'is_taxonomy' )->andReturnFalse();

		Functions\when( 'msls_content_types' )->justReturn( $post_type );
		Functions\when( 'get_post_type' )->justReturn( 'page' );
		Functions\when( 'get_option' )->justReturn( array( 'de_DE' => 120 ) );
		Functions\when( 'get_admin_url' )->justReturn( 'admin-url' );
		Functions\when( 'add_query_arg' )->justReturn( 'query' );
		Functions\when( 'get_blog_option' )->justReturn( '' );
		Functions\when( 'get_current_blog_id' )->justReturn( 1 );
		Functions\when( 'get_post_status' )->justReturn( 'draft' );
		Functions\when( 'wp_nonce_field' )->justReturn( '' );
		Functions\when( 'get_edit_post_link' )->justReturn( 'edit-post-link' );
		Functions\when( 'switch_to_blog' )->justReturn( true );
		Functions\when( 'restore_current_blog' )->justReturn( true );
		Functions\expect( 'current_user_can' )->once()->with( 'read_post', 120 )->andReturnFalse();
		Functions\expect( 'get_the_title' )->never();

		$this->expectOutputRegex( '/name="msls_input_de_DE" value="120".*type="text" value="#120"/s' );

		$this->MetaBoxFactory()->render_input();
	}

	#[Test]
	public function render_select_without_other_blogs_prints_a_hint(): void {
		$options = \Mockery::mock( Options::class );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get' )->andReturn( array() );

		$test = new MetaBox( $options, $collection );

		$expected = '<p>You should define at least another blog in a different language in order to have some benefit from this plugin!</p>';
		$this->expectOutputString( $expected );

		$test->render_select();
	}

	#[Test]
	public function render_input_without_other_blogs_prints_a_hint(): void {
		$options = \Mockery::mock( Options::class );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get' )->andReturn( array() );

		$test = new MetaBox( $options, $collection );

		$expected = '<p>You should define at least another blog in a different language in order to have some benefit from this plugin!</p>';
		$this->expectOutputString( $expected );

		$test->render_input();
	}

	#[Test]
	public function set_without_request_does_nothing(): void {
		Functions\expect( 'wp_is_post_revision' )->once()->andReturn( false );

		$this->expectNotToPerformAssertions();

		$this->MetaBoxFactory()->set( 13 );
	}

	#[Test]
	public function set_without_edit_right_does_nothing(): void {
		Functions\expect( 'wp_is_post_revision' )->once()->andReturn( false );
		Functions\expect( 'filter_has_var' )->once()->with( INPUT_POST, Fields::FIELD_MSLS_NONCENAME )->andReturnTrue();
		Functions\expect( 'wp_verify_nonce' )->once()->andReturnTrue();
		Functions\expect( 'current_user_can' )->once()->andReturnFalse();

		$this->expectNotToPerformAssertions();
		$this->MetaBoxFactory()->set( 13 );
	}

	#[Test]
	public function set_with_request_updates_the_links(): void {
		Functions\expect( 'wp_is_post_revision' )->once()->andReturn( false );
		Functions\expect( 'filter_has_var' )->once()->with( INPUT_POST, Fields::FIELD_MSLS_NONCENAME )->andReturnTrue();
		Functions\expect( 'wp_verify_nonce' )->once()->andReturnTrue();
		Functions\expect( 'current_user_can' )->once()->andReturnTrue();
		Functions\expect( 'current_user_can_for_site' )->twice()->andReturnTrue();
		Functions\expect( 'get_option' )->atLeast()->once()->andReturn( array() );
		Functions\expect( 'delete_option' )->atLeast()->once();
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();

		$this->expectNotToPerformAssertions();
		$this->MetaBoxFactory()->set( 13 );
	}

	/**
	 * Expects a request asking to link the post 42 in de_DE. The id is only read when nothing is linked yet.
	 */
	private function expect_linked_post_request( bool $reads_id ): void {
		Functions\expect( 'filter_has_var' )->once()->with( INPUT_GET, Fields::FIELD_MSLS_ID )->andReturnTrue();
		Functions\expect( 'filter_has_var' )->once()->with( INPUT_GET, Fields::FIELD_MSLS_LANG )->andReturnTrue();
		Functions\expect( 'filter_input' )->once()->with( INPUT_GET, Fields::FIELD_MSLS_LANG, FILTER_SANITIZE_FULL_SPECIAL_CHARS )->andReturn( 'de_DE' );

		if ( $reads_id ) {
			Functions\expect( 'filter_input' )->once()->with( INPUT_GET, Fields::FIELD_MSLS_ID, FILTER_SANITIZE_NUMBER_INT )->andReturn( 42 );
		}
	}

	#[Test]
	public function maybe_set_linked_post_adds_the_requested_post() {
		$post = \Mockery::mock( 'WP_Post' );

		$this->expect_linked_post_request( true );
		Functions\expect( 'get_post' )->once()->andReturn( $post );
		Functions\expect( 'restore_current_blog' )->once();
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'get_option' )->once()->andReturn( array() );

		$test = $this->MetaBoxFactory();

		$mydata = new Post();
		$mydata = $test->maybe_set_linked_post( $mydata );

		$this->assertSame( 42, $mydata->de_DE );
	}

	#[Test]
	public function maybe_set_linked_post_with_missing_post_adds_nothing() {
		$this->expect_linked_post_request( true );
		Functions\expect( 'get_post' )->once()->andReturn( null );
		Functions\expect( 'restore_current_blog' )->once();
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'get_option' )->once()->andReturn( array() );

		$test = $this->MetaBoxFactory();

		$mydata = new Post();
		$mydata = $test->maybe_set_linked_post( $mydata );

		$this->assertNull( $mydata->de_DE );
	}

	#[Test]
	public function maybe_set_linked_post_without_blog_adds_nothing() {
		$options = \Mockery::mock( Options::class );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_blog_id' )->andReturn( null );

		$test = new MetaBox( $options, $collection );

		$this->expect_linked_post_request( true );
		Functions\expect( 'get_option' )->once()->andReturn( array() );

		$mydata = new Post();
		$mydata = $test->maybe_set_linked_post( $mydata );

		$this->assertNull( $mydata->de_DE );
	}

	#[Test]
	public function maybe_set_linked_post_keeps_an_existing_link() {
		$options = \Mockery::mock( Options::class );

		$collection = \Mockery::mock( Collection::class );

		$test = new MetaBox( $options, $collection );

		$this->expect_linked_post_request( false );
		Functions\expect( 'get_option' )->once()->andReturn( array() );

		$mydata        = new Post();
		$mydata->de_DE = 42;
		$mydata        = $test->maybe_set_linked_post( $mydata );

		$this->assertSame( 42, $mydata->de_DE );
	}
}
