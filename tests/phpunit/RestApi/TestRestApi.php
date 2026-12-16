<?php declare( strict_types=1 );

namespace lloc\MslsTests\RestApi;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\Options\Post\Post;
use lloc\Msls\RestApi\RestApi;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TestRestApi extends MslsUnitTestCase {

	protected function setUp(): void {
		parent::setUp();

		if ( ! class_exists( \WP_REST_Server::class ) ) {
			// phpcs:ignore
			eval( 'class WP_REST_Server { const CREATABLE = "POST"; const READABLE = "GET"; }' );
		}

		if ( ! class_exists( \WP_REST_Response::class ) ) {
			// phpcs:ignore
			eval( 'class WP_REST_Response { protected $data; protected $status; public function __construct( $data = null, $status = 200 ) { $this->data = $data; $this->status = $status; } public function get_data() { return $this->data; } public function get_status() { return $this->status; } }' );
		}

		if ( ! class_exists( \WP_Error::class ) ) {
			// phpcs:ignore
			eval( 'class WP_Error { protected $code; protected $message; protected $data; public function __construct( $code = "", $message = "", $data = "" ) { $this->code = $code; $this->message = $message; $this->data = $data; } public function get_error_code() { return $this->code; } }' );
		}
	}

	#[Test]
	public function check_permission_with_read_and_edit_rights_grants_access(): void {
		$request = \Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_param' )->with( 'source_blog_id' )->andReturn( 1 );
		$request->shouldReceive( 'get_param' )->with( 'source_post_id' )->andReturn( 10 );
		$request->shouldReceive( 'get_param' )->with( 'target_blog_id' )->andReturn( 2 );

		Functions\expect( 'current_user_can_for_site' )->once()->with( 1, 'read_post', 10 )->andReturn( true );
		Functions\expect( 'current_user_can_for_site' )->once()->with( 2, 'edit_posts' )->andReturn( true );

		$api = new RestApi();
		$this->assertTrue( $api->check_permission( $request ) );
	}

	#[Test]
	public function check_permission_without_read_right_on_source_denies_access(): void {
		$request = \Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_param' )->with( 'source_blog_id' )->andReturn( 1 );
		$request->shouldReceive( 'get_param' )->with( 'source_post_id' )->andReturn( 10 );
		$request->shouldReceive( 'get_param' )->with( 'target_blog_id' )->andReturn( 2 );

		Functions\expect( 'current_user_can_for_site' )->once()->with( 1, 'read_post', 10 )->andReturn( false );

		$api = new RestApi();
		$this->assertFalse( $api->check_permission( $request ) );
	}

	#[Test]
	public function capability_filter_can_grant_access_without_read_right(): void {
		$request = \Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_param' )->with( 'source_blog_id' )->andReturn( 1 );
		$request->shouldReceive( 'get_param' )->with( 'source_post_id' )->andReturn( 10 );
		$request->shouldReceive( 'get_param' )->with( 'target_blog_id' )->andReturn( 2 );

		Functions\expect( 'current_user_can_for_site' )->once()->with( 1, 'read_post', 10 )->andReturn( false );
		Functions\expect( 'current_user_can_for_site' )->once()->with( 2, 'edit_posts' )->andReturn( true );

		Filters\expectApplied( 'msls_quick_create_capability' )
			->with( false, 10, 1, 2, 'read' )
			->andReturn( true );
		Filters\expectApplied( 'msls_quick_create_capability' )
			->with( true, 10, 1, 2, 'create' )
			->andReturn( true );

		$api = new RestApi();
		$this->assertTrue( $api->check_permission( $request ) );
	}

	#[Test]
	public function capability_filter_can_deny_access_with_default_rights(): void {
		$request = \Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_param' )->with( 'source_blog_id' )->andReturn( 1 );
		$request->shouldReceive( 'get_param' )->with( 'source_post_id' )->andReturn( 10 );
		$request->shouldReceive( 'get_param' )->with( 'target_blog_id' )->andReturn( 2 );

		Functions\expect( 'current_user_can_for_site' )->once()->with( 1, 'read_post', 10 )->andReturn( true );

		Filters\expectApplied( 'msls_quick_create_capability' )
			->with( true, 10, 1, 2, 'read' )
			->andReturn( false );

		$api = new RestApi();
		$this->assertFalse( $api->check_permission( $request ) );
	}

	#[Test]
	public function check_permission_without_edit_right_on_target_denies_access(): void {
		$request = \Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_param' )->with( 'source_blog_id' )->andReturn( 1 );
		$request->shouldReceive( 'get_param' )->with( 'source_post_id' )->andReturn( 10 );
		$request->shouldReceive( 'get_param' )->with( 'target_blog_id' )->andReturn( 2 );

		Functions\expect( 'current_user_can_for_site' )->once()->with( 1, 'read_post', 10 )->andReturn( true );
		Functions\expect( 'current_user_can_for_site' )->once()->with( 2, 'edit_posts' )->andReturn( false );

		$api = new RestApi();
		$this->assertFalse( $api->check_permission( $request ) );
	}

	#[Test]
	public function create_translation_with_missing_source_gives_error(): void {
		$request = \Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_param' )->with( 'source_post_id' )->andReturn( 999 );
		$request->shouldReceive( 'get_param' )->with( 'source_blog_id' )->andReturn( 1 );
		$request->shouldReceive( 'get_param' )->with( 'target_blog_id' )->andReturn( 2 );

		Functions\expect( 'switch_to_blog' )->once()->with( 1 );
		Functions\expect( 'get_post' )->once()->with( 999 )->andReturn( null );
		Functions\expect( 'restore_current_blog' )->once();

		$api    = new RestApi();
		$result = $api->create_translation( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	#[Test]
	public function create_translation_inserts_and_links_the_draft(): void {
		$source_post               = \Mockery::mock( \WP_Post::class );
		$source_post->ID           = 10;
		$source_post->post_title   = 'Hello World';
		$source_post->post_content = 'Some content';
		$source_post->post_type    = 'post';

		$request = \Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_param' )->with( 'source_post_id' )->andReturn( 10 );
		$request->shouldReceive( 'get_param' )->with( 'source_blog_id' )->andReturn( 1 );
		$request->shouldReceive( 'get_param' )->with( 'target_blog_id' )->andReturn( 2 );

		Functions\expect( 'switch_to_blog' )->times( 5 );
		Functions\expect( 'restore_current_blog' )->times( 5 );
		Functions\expect( 'get_post' )->once()->with( 10 )->andReturn( $source_post );

		Functions\expect( 'get_object_taxonomies' )->once()->with( 'post' )->andReturn( array() );
		Functions\expect( 'post_type_exists' )->once()->with( 'post' )->andReturn( true );
		Functions\expect( 'wp_insert_post' )->once()->andReturn( 42 );
		Functions\expect( 'get_edit_post_link' )->once()->with( 42, 'raw' )->andReturn( 'https://example.tld/wp-admin/post.php?post=42&action=edit' );
		Functions\expect( 'get_the_title' )->once()->with( 42 )->andReturn( 'Test Title' );

		Functions\expect( 'get_option' )->andReturn( array() );
		Functions\expect( 'add_option' )->andReturn( true );
		Functions\expect( 'delete_option' )->andReturn( true );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_blog_id' )->andReturn( 1, 2 );

		Functions\expect( 'msls_blog_collection' )->andReturn( $collection );
		Functions\expect( 'get_blog_option' )->andReturn( 'en_US' );

		Functions\expect( 'apply_filters' )->andReturnUsing(
			function ( $hook, $value ) {
				return $value;
			}
		);

		Functions\expect( 'do_action' )->andReturnNull();

		$api    = new RestApi();
		$result = $api->create_translation( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertEquals( 201, $result->get_status() );

		$data = $result->get_data();
		$this->assertEquals( 42, $data['post_id'] );
		$this->assertEquals( 'https://example.tld/wp-admin/post.php?post=42&action=edit', $data['edit_url'] );
		$this->assertEquals( 'Test Title', $data['post_title'] );
	}

	#[Test]
	public function prefix_source_language_prepends_the_source_language_to_the_title(): void {
		Functions\expect( 'get_blog_option' )->once()->andReturn( 'de_DE' );

		$source_post               = \Mockery::mock( \WP_Post::class );
		$source_post->post_title   = 'Hallo Welt';
		$source_post->post_content = 'Inhalt';

		$post_data = array(
			'post_title'   => 'Hallo Welt',
			'post_content' => 'Inhalt',
		);

		$result = RestApi::prefix_source_language( $post_data, $source_post, 1, 2 );

		$this->assertEquals( 'From de: Hallo Welt', $result['post_title'] );
		$this->assertEquals( 'Inhalt', $result['post_content'] );
	}

	#[Test]
	public function prefix_source_language_is_a_removable_static_callback(): void {
		$this->assertTrue(
			method_exists( RestApi::class, 'prefix_source_language' ),
			'prefix_source_language must be a public static method for use with remove_filter'
		);

		$reflection = new \ReflectionMethod( RestApi::class, 'prefix_source_language' );
		$this->assertTrue( $reflection->isPublic() );
		$this->assertTrue( $reflection->isStatic() );
	}

	#[Test]
	public function check_list_permission_without_read_right_on_source_denies_access(): void {
		$request = \Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_param' )->with( 'source_blog_id' )->andReturn( 1 );
		$request->shouldReceive( 'get_param' )->with( 'target_blog_id' )->andReturn( 2 );

		Functions\expect( 'current_user_can_for_site' )->once()->with( 1, 'read' )->andReturn( false );

		Filters\expectApplied( 'msls_quick_create_capability' )
			->with( false, 0, 1, 2, 'read' )
			->andReturn( false );

		$api = new RestApi();
		$this->assertFalse( $api->check_list_permission( $request ) );
	}

	#[Test]
	public function check_list_permission_filter_can_grant_access(): void {
		$request = \Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_param' )->with( 'source_blog_id' )->andReturn( 1 );
		$request->shouldReceive( 'get_param' )->with( 'target_blog_id' )->andReturn( 2 );

		Functions\expect( 'current_user_can_for_site' )->once()->with( 1, 'read' )->andReturn( false );
		Functions\expect( 'current_user_can_for_site' )->once()->with( 2, 'edit_posts' )->andReturn( true );

		Filters\expectApplied( 'msls_quick_create_capability' )
			->with( false, 0, 1, 2, 'read' )
			->andReturn( true );
		Filters\expectApplied( 'msls_quick_create_capability' )
			->with( true, 0, 1, 2, 'create' )
			->andReturn( true );

		$api = new RestApi();
		$this->assertTrue( $api->check_list_permission( $request ) );
	}

	#[Test]
	public function list_untranslated_posts_gives_the_matching_items(): void {
		global $wpdb;
		$wpdb          = \Mockery::mock( \WPDB::class );
		$wpdb->options = 'wp_options';
		$wpdb->shouldReceive( 'prepare' )->andReturn( '' );
		$wpdb->shouldReceive( 'esc_like' )->andReturnArg( 0 );
		$wpdb->shouldReceive( 'get_results' )->andReturn( array() );

		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'wp_cache_set' )->justReturn( true );
		Functions\when( 'get_current_blog_id' )->justReturn( 2 );

		$request = \Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_param' )->with( 'source_blog_id' )->andReturn( 1 );
		$request->shouldReceive( 'get_param' )->with( 'target_blog_id' )->andReturn( 2 );
		$request->shouldReceive( 'get_param' )->with( 'post_type' )->andReturn( 'post' );
		$request->shouldReceive( 'get_param' )->with( 'search' )->andReturn( '' );

		Functions\expect( 'get_blog_option' )->once()->andReturn( 'de_DE' );
		Functions\expect( 'switch_to_blog' )->once()->with( 1 );
		Functions\expect( 'post_type_exists' )->once()->with( 'post' )->andReturn( true );
		Functions\expect( 'restore_current_blog' )->once();

		$post                = \Mockery::mock( \WP_Post::class );
		$post->ID            = 42;
		$post->post_status   = 'publish';
		$post->post_date_gmt = '2026-04-20 12:00:00';

		Functions\expect( 'get_posts' )->once()->andReturn( array( $post ) );
		Functions\expect( 'get_the_title' )->once()->with( $post )->andReturn( 'Original Title' );
		Functions\expect( 'mysql2date' )->once()->with( 'Y-m-d\TH:i:s', '2026-04-20 12:00:00', false )->andReturn( '2026-04-20T12:00:00' );
		Functions\expect( 'get_permalink' )->once()->with( $post )->andReturn( 'https://example.tld/?p=42' );

		$api    = new RestApi();
		$result = $api->list_untranslated_posts( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertEquals( 200, $result->get_status() );

		$data = $result->get_data();
		$this->assertEquals( 1, $data['total'] );
		$this->assertEquals( 42, $data['items'][0]['id'] );
		$this->assertEquals( 'Original Title', $data['items'][0]['title'] );
		$this->assertEquals( 'publish', $data['items'][0]['post_status'] );
		$this->assertEquals( '2026-04-20T12:00:00', $data['items'][0]['date_gmt'] );
		$this->assertEquals( 'https://example.tld/?p=42', $data['items'][0]['view_url'] );
	}

	#[Test]
	public function remember_source_blog_stores_it_for_the_user(): void {
		Functions\expect( 'get_current_user_id' )->once()->andReturn( 7 );
		Functions\expect( 'update_user_meta' )
			->once()
			->with( 7, RestApi::LAST_SOURCE_USER_META, 3 );

		RestApi::remember_source_blog( 42, \Mockery::mock( \WP_Post::class ), 3 );

		$this->assertTrue( true );
	}

	#[Test]
	public function remember_source_blog_skips_guests(): void {
		Functions\expect( 'get_current_user_id' )->once()->andReturn( 0 );
		Functions\expect( 'update_user_meta' )->never();

		RestApi::remember_source_blog( 42, \Mockery::mock( \WP_Post::class ), 3 );

		$this->assertTrue( true );
	}

	#[Test]
	public function last_source_blog_id_comes_from_the_user_meta(): void {
		Functions\expect( 'get_current_user_id' )->once()->andReturn( 7 );
		Functions\expect( 'get_user_meta' )
			->once()
			->with( 7, RestApi::LAST_SOURCE_USER_META, true )
			->andReturn( '5' );

		$this->assertSame( 5, RestApi::get_last_source_blog_id() );
	}

	#[Test]
	public function list_untranslated_posts_with_unknown_post_type_gives_error(): void {
		$request = \Mockery::mock( \WP_REST_Request::class );
		$request->shouldReceive( 'get_param' )->with( 'source_blog_id' )->andReturn( 1 );
		$request->shouldReceive( 'get_param' )->with( 'target_blog_id' )->andReturn( 2 );
		$request->shouldReceive( 'get_param' )->with( 'post_type' )->andReturn( 'nonsense' );
		$request->shouldReceive( 'get_param' )->with( 'search' )->andReturn( '' );

		Functions\expect( 'get_blog_option' )->once()->andReturn( 'de_DE' );
		Functions\expect( 'switch_to_blog' )->once()->with( 1 );
		Functions\expect( 'post_type_exists' )->once()->with( 'nonsense' )->andReturn( false );
		Functions\expect( 'restore_current_blog' )->once();

		$api    = new RestApi();
		$result = $api->list_untranslated_posts( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	#[Test]
	public function prepare_taxonomies_maps_linked_terms_per_taxonomy(): void {
		$source_post            = \Mockery::mock( \WP_Post::class );
		$source_post->ID        = 10;
		$source_post->post_type = 'post';

		$terms = array();
		foreach ( array(
			3 => 'category',
			4 => 'post_tag',
			5 => 'post_tag',
		) as $term_id => $taxonomy ) {
			$terms[] = (object) array(
				'term_id'  => $term_id,
				'taxonomy' => $taxonomy,
			);
		}

		Functions\expect( 'switch_to_blog' )->once()->with( 1 );
		Functions\expect( 'restore_current_blog' )->once();
		Functions\expect( 'get_object_taxonomies' )->once()->with( 'post' )->andReturn( array( 'category', 'post_tag' ) );
		Functions\expect( 'wp_get_object_terms' )->once()->with( 10, array( 'category', 'post_tag' ) )->andReturn( $terms );
		Functions\expect( 'wp_prime_option_caches' )->once()->with( array( 'msls_term_3', 'msls_term_4', 'msls_term_5' ) );
		Functions\expect( 'get_option' )->times( 3 )->andReturn( array( 'de_DE' => 13 ), array( 'de_DE' => 14 ), array( 'it_IT' => 15 ) );

		$method = new \ReflectionMethod( RestApi::class, 'prepare_taxonomies' );
		$result = $method->invoke( new RestApi(), $source_post, 1, 2, 'de_DE', array() );

		$this->assertSame(
			array(
				'category' => array( 13 ),
				'post_tag' => array( 14 ),
			),
			$result['_msls_tax_input']
		);
	}

	#[Test]
	public function get_translations_returns_only_published_linked_translations(): void {
		$blogs = array();
		foreach ( array(
			2 => 'de_DE',
			3 => 'fr_FR',
			4 => 'it_IT',
		) as $blog_id => $language ) {
			$blog = \Mockery::mock( Blog::class );
			$blog->shouldReceive( 'get_language' )->andReturn( $language );
			$blog->userblog_id = $blog_id;
			$blogs[ $blog_id ] = $blog;
		}

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get' )->andReturn( $blogs );
		Functions\expect( 'msls_blog_collection' )->andReturn( $collection );

		$options = \Mockery::mock( Post::class );
		$options->shouldReceive( 'has_value' )->with( 'de_DE' )->andReturn( true );
		$options->shouldReceive( 'has_value' )->with( 'fr_FR' )->andReturn( true );
		$options->shouldReceive( 'has_value' )->with( 'it_IT' )->andReturn( false );
		$options->shouldReceive( 'get_translation_permalink' )->with( 'de_DE' )->andReturn( 'https://example.tld/de/hallo-welt/' );
		$options->shouldReceive( 'get_translation_permalink' )->with( 'fr_FR' )->andReturn( '' );
		Functions\expect( 'msls_get_post' )->once()->with( 42 )->andReturn( $options );

		Functions\expect( 'switch_to_blog' )->twice();
		Functions\expect( 'restore_current_blog' )->twice();

		$result = RestApi::get_translations( array( 'id' => 42 ) );

		$this->assertEquals( (object) array( 'de_DE' => 'https://example.tld/de/hallo-welt/' ), $result );
	}
}
