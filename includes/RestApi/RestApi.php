<?php declare( strict_types=1 );

namespace lloc\Msls\RestApi;

use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\ContentTypes\PostType;
use lloc\Msls\Db\SqlCacher;
use lloc\Msls\Db\Query\TranslatedPostIdQuery;
use lloc\Msls\Options\Post\Post;
use lloc\Msls\Options\Tax\Tax;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API endpoint for quick-creating translations.
 *
 * @package Msls
 */
class RestApi {

	const NAMESPACE = 'msls/v1';

	const ROUTE = '/create-translation';

	const ROUTE_UNTRANSLATED = '/untranslated-posts';

	const UNTRANSLATED_POSTS_LIMIT = 100;

	const UNTRANSLATED_POST_STATUSES = array( 'publish', 'draft', 'pending', 'future' );

	const LAST_SOURCE_USER_META = 'msls_translation_picker_last_source';

	const TRANSLATIONS_FIELD = 'msls_translations';

	/**
	 * Registers the REST API route.
	 */
	public static function init(): void {
		$obj = new self();

		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $obj, 'create_translation' ),
				'permission_callback' => array( $obj, 'check_permission' ),
				'args'                => self::get_route_args(),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			self::ROUTE_UNTRANSLATED,
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $obj, 'list_untranslated_posts' ),
				'permission_callback' => array( $obj, 'check_list_permission' ),
				'args'                => self::get_list_route_args(),
			)
		);

		register_rest_field(
			PostType::get(),
			self::TRANSLATIONS_FIELD,
			array(
				'get_callback' => array( self::class, 'get_translations' ),
				'schema'       => array(
					'description'          => __( 'Permalinks of the published translations, keyed by locale.', 'multisite-language-switcher' ),
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'   => 'string',
						'format' => 'uri',
					),
					'context'              => array( 'view', 'edit', 'embed' ),
					'readonly'             => true,
				),
			)
		);

		add_filter( 'msls_quick_create_post_data', array( self::class, 'prefix_source_language' ), 10, 4 );
		add_action( 'msls_quick_create_after_insert', array( self::class, 'remember_source_blog' ), 10, 3 );
	}

	/**
	 * Permalinks of the published translations of a post, keyed by locale
	 *
	 * @param array<string, mixed> $post Post data prepared by the REST controller.
	 *
	 * @return \stdClass
	 */
	public static function get_translations( array $post ): \stdClass {
		$options = msls_get_post( (int) ( $post['id'] ?? 0 ) );
		$arr     = array();

		foreach ( msls_blog_collection()->get() as $blog ) {
			$language = $blog->get_language();
			if ( ! $options->has_value( $language ) ) {
				continue;
			}

			switch_to_blog( $blog->userblog_id );
			$url = $options->get_translation_permalink( $language );
			restore_current_blog();

			if ( '' !== $url ) {
				$arr[ $language ] = $url;
			}
		}

		return (object) $arr;
	}

	/**
	 * Remembers the source blog a user last used when creating a
	 * translation, so the picker can pre-select it next time.
	 *
	 * Hooked to msls_quick_create_after_insert so it only records on
	 * successful creates, not on modal-open/cancel.
	 *
	 * @param int      $new_post_id
	 * @param \WP_Post $source_post
	 * @param int      $source_blog_id
	 */
	public static function remember_source_blog( int $new_post_id, \WP_Post $source_post, int $source_blog_id ): void {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return;
		}

		update_user_meta( $user_id, self::LAST_SOURCE_USER_META, $source_blog_id );
	}

	/**
	 * Returns the source blog id the current user last picked, or 0.
	 *
	 * @return int
	 */
	public static function get_last_source_blog_id(): int {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return 0;
		}

		return (int) get_user_meta( $user_id, self::LAST_SOURCE_USER_META, true );
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private static function get_route_args(): array {
		return array(
			'source_post_id' => array(
				'required'          => true,
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			),
			'source_blog_id' => array(
				'required'          => true,
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			),
			'target_blog_id' => array(
				'required'          => true,
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * Argument schema for the GET /untranslated-posts endpoint.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function get_list_route_args(): array {
		return array(
			'source_blog_id' => array(
				'required'          => true,
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			),
			'target_blog_id' => array(
				'required'          => true,
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			),
			'post_type'      => array(
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_key',
			),
			'search'         => array(
				'required'          => false,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			),
		);
	}

	/**
	 * @param \WP_REST_Request $request
	 *
	 * @return bool
	 */
	public function check_permission( \WP_REST_Request $request ): bool {
		$source_blog_id = (int) $request->get_param( 'source_blog_id' );
		$source_post_id = (int) $request->get_param( 'source_post_id' );
		$target_blog_id = (int) $request->get_param( 'target_blog_id' );

		if ( ! self::user_can_read_source( $source_post_id, $source_blog_id, $target_blog_id ) ) {
			return false;
		}

		return self::user_can_create_target( $source_post_id, $source_blog_id, $target_blog_id );
	}

	/**
	 * Evaluates the read capability on the source blog, with filter override.
	 *
	 * @param int $source_post_id
	 * @param int $source_blog_id
	 * @param int $target_blog_id
	 *
	 * @return bool
	 */
	public static function user_can_read_source( int $source_post_id, int $source_blog_id, int $target_blog_id ): bool {
		$default = Blog::current_user_can( $source_blog_id, 'read_post', $source_post_id );

		return self::apply_capability_filter( $default, $source_post_id, $source_blog_id, $target_blog_id, 'read' );
	}

	/**
	 * Evaluates the create capability on the target blog, with filter override.
	 *
	 * @param int $source_post_id
	 * @param int $source_blog_id
	 * @param int $target_blog_id
	 *
	 * @return bool
	 */
	public static function user_can_create_target( int $source_post_id, int $source_blog_id, int $target_blog_id ): bool {
		$default = Blog::current_user_can( $target_blog_id, 'edit_posts' );

		return self::apply_capability_filter( $default, $source_post_id, $source_blog_id, $target_blog_id, 'create' );
	}

	/**
	 * Permission callback for the untranslated-posts listing endpoint.
	 *
	 * Runs the same capability filter as the create endpoint but with no
	 * specific source post id (0) and with a generic 'read' capability
	 * default on the source blog, since no single post is being targeted.
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return bool
	 */
	public function check_list_permission( \WP_REST_Request $request ): bool {
		$source_blog_id = (int) $request->get_param( 'source_blog_id' );
		$target_blog_id = (int) $request->get_param( 'target_blog_id' );

		if ( ! self::user_can_list_source( $source_blog_id, $target_blog_id ) ) {
			return false;
		}

		return self::user_can_create_target( 0, $source_blog_id, $target_blog_id );
	}

	/**
	 * Evaluates the right to list the posts of the source blog, with filter override.
	 *
	 * @param int $source_blog_id
	 * @param int $target_blog_id
	 *
	 * @return bool
	 */
	public static function user_can_list_source( int $source_blog_id, int $target_blog_id ): bool {
		$default = Blog::current_user_can( $source_blog_id, 'read' );

		return self::apply_capability_filter( $default, 0, $source_blog_id, $target_blog_id, 'read' );
	}

	/**
	 * Routes the default capability decision through the
	 * msls_quick_create_capability filter so integrations can override it.
	 *
	 * @param bool   $default_cap    Result of the default capability check.
	 * @param int    $source_post_id Source post id, or 0 for list-style checks.
	 * @param int    $source_blog_id
	 * @param int    $target_blog_id
	 * @param string $context        'read' for source-side checks, 'create' for target-side.
	 *
	 * @return bool
	 */
	private static function apply_capability_filter( bool $default_cap, int $source_post_id, int $source_blog_id, int $target_blog_id, string $context ): bool {
		/**
		 * Filters the result of the Quick Create capability check.
		 *
		 * Lets integrations override the default read/edit checks, for
		 * example to permit a translator without an account on the source
		 * blog to mirror a post into the target blog.
		 *
		 * @param bool   $default_cap    Result of the default capability check.
		 * @param int    $source_post_id Source post ID (0 for list-style checks).
		 * @param int    $source_blog_id Source blog ID.
		 * @param int    $target_blog_id Target blog ID.
		 * @param string $context        'read' when checking the source, 'create' when checking the target.
		 *
		 * @since 3.0.0
		 */
		return (bool) apply_filters(
			'msls_quick_create_capability',
			$default_cap,
			$source_post_id,
			$source_blog_id,
			$target_blog_id,
			$context
		);
	}

	/**
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_translation( \WP_REST_Request $request ) {
		$source_post_id = (int) $request->get_param( 'source_post_id' );
		$source_blog_id = (int) $request->get_param( 'source_blog_id' );
		$target_blog_id = (int) $request->get_param( 'target_blog_id' );

		switch_to_blog( $source_blog_id );
		$source_post = get_post( $source_post_id );
		restore_current_blog();

		if ( ! $source_post instanceof \WP_Post ) {
			return new \WP_Error(
				'msls_source_not_found',
				__( 'Source post not found.', 'multisite-language-switcher' ),
				array( 'status' => 404 )
			);
		}

		$target_lang = Collection::get_blog_language( $target_blog_id );

		$post_data = $this->prepare_post_data( $source_post );
		$post_data = $this->prepare_taxonomies( $source_post, $source_blog_id, $target_blog_id, $target_lang, $post_data );

		/**
		 * Filters the post data before creating the translation.
		 *
		 * @param array    $post_data      The post data for wp_insert_post.
		 * @param \WP_Post $source_post    The source post object.
		 * @param int      $source_blog_id The source blog ID.
		 * @param int      $target_blog_id The target blog ID.
		 *
		 * @since 3.0.0
		 */
		$post_data = apply_filters( 'msls_quick_create_post_data', $post_data, $source_post, $source_blog_id, $target_blog_id );

		switch_to_blog( $target_blog_id );

		if ( ! post_type_exists( $post_data['post_type'] ) ) {
			restore_current_blog();

			return new \WP_Error(
				'msls_target_post_type_not_found',
				__( 'Post type does not exist on the target blog.', 'multisite-language-switcher' ),
				array( 'status' => 400 )
			);
		}

		$new_post_id = wp_insert_post( $post_data, true );

		if ( is_wp_error( $new_post_id ) ) {
			restore_current_blog();

			return $new_post_id;
		}

		$this->assign_taxonomies( $post_data, $new_post_id );

		/**
		 * Fires after the translation post is created on the target blog.
		 *
		 * @param int      $new_post_id    The new post ID.
		 * @param \WP_Post $source_post    The source post object.
		 * @param int      $source_blog_id The source blog ID.
		 * @param int      $target_blog_id The target blog ID.
		 *
		 * @since 3.0.0
		 */
		do_action( 'msls_quick_create_after_insert', $new_post_id, $source_post, $source_blog_id, $target_blog_id );

		$edit_url   = get_edit_post_link( $new_post_id, 'raw' );
		$post_title = get_the_title( $new_post_id );
		restore_current_blog();

		$this->establish_link( $source_post_id, $source_blog_id, $new_post_id, $target_blog_id );

		$response_data = array(
			'post_id'    => $new_post_id,
			'edit_url'   => $edit_url,
			'post_title' => $post_title,
		);

		/**
		 * Filters the REST response data after creating a translation.
		 *
		 * @param array    $response_data  The response data.
		 * @param int      $new_post_id    The new post ID.
		 * @param \WP_Post $source_post    The source post object.
		 * @param int      $source_blog_id The source blog ID.
		 * @param int      $target_blog_id The target blog ID.
		 *
		 * @since 3.0.0
		 */
		$response_data = apply_filters(
			'msls_quick_create_response',
			$response_data,
			$new_post_id,
			$source_post,
			$source_blog_id,
			$target_blog_id
		);

		return new \WP_REST_Response( $response_data, 201 );
	}

	/**
	 * Lists source-blog posts of a given type that have no translation
	 * in the target blog yet.
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_untranslated_posts( \WP_REST_Request $request ) {
		$source_blog_id = (int) $request->get_param( 'source_blog_id' );
		$target_blog_id = (int) $request->get_param( 'target_blog_id' );
		$post_type      = (string) $request->get_param( 'post_type' );
		$search         = (string) $request->get_param( 'search' );

		$target_lang = Collection::get_blog_language( $target_blog_id );

		switch_to_blog( $source_blog_id );

		if ( ! post_type_exists( $post_type ) ) {
			restore_current_blog();

			return new \WP_Error(
				'msls_source_post_type_not_found',
				__( 'Post type does not exist on the source blog.', 'multisite-language-switcher' ),
				array( 'status' => 400 )
			);
		}

		$query_args                     = self::untranslated_query_args( $post_type, $target_lang, $search );
		$query_args['numberposts']      = self::UNTRANSLATED_POSTS_LIMIT;
		$query_args['suppress_filters'] = false;

		$posts = get_posts( $query_args );

		$items = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$items[] = array(
				'id'          => (int) $post->ID,
				'title'       => get_the_title( $post ),
				'post_status' => $post->post_status,
				'date_gmt'    => mysql2date( 'Y-m-d\TH:i:s', $post->post_date_gmt, false ),
				'view_url'    => (string) get_permalink( $post ),
			);
		}

		restore_current_blog();

		/**
		 * Filters the untranslated-posts listing response.
		 *
		 * @param array<int, array<string, mixed>> $items          Listing items.
		 * @param int                              $source_blog_id Source blog ID.
		 * @param int                              $target_blog_id Target blog ID.
		 * @param string                           $post_type      Post type queried.
		 *
		 * @since 3.0.0
		 */
		$items = apply_filters( 'msls_untranslated_posts', $items, $source_blog_id, $target_blog_id, $post_type );

		return new \WP_REST_Response(
			array(
				'items' => $items,
				'total' => count( $items ),
			),
			200
		);
	}

	/**
	 * Query args for the posts of the current blog without a translation in $target_lang
	 *
	 * @param string $post_type
	 * @param string $target_lang
	 * @param string $search
	 *
	 * @return array<string, mixed>
	 */
	public static function untranslated_query_args( string $post_type, string $target_lang, string $search ): array {
		$sql_cache = SqlCacher::create( __CLASS__, array( __METHOD__, (string) get_current_blog_id(), $target_lang ) );

		$args = array(
			'post_type'    => $post_type,
			'post_status'  => self::UNTRANSLATED_POST_STATUSES,
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- callers are capability-checked and bounded; excluded-ID set comes from TranslatedPostIdQuery, not attacker-controlled.
			'post__not_in' => ( new TranslatedPostIdQuery( $sql_cache ) )( $target_lang ),
			'orderby'      => 'date',
			'order'        => 'DESC',
		);

		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		return $args;
	}

	/**
	 * @param \WP_Post $source_post
	 *
	 * @return array<string, mixed>
	 */
	protected function prepare_post_data( \WP_Post $source_post ): array {
		return array(
			'post_type'    => $source_post->post_type,
			'post_status'  => 'draft',
			'post_title'   => $source_post->post_title,
			'post_content' => $source_post->post_content,
		);
	}

	/**
	 * Prefixes post title and content with the source language code.
	 *
	 * Registered as a filter callback on msls_quick_create_post_data.
	 * Can be removed via remove_filter() to disable the prefix.
	 *
	 * @param array<string, mixed> $post_data
	 * @param \WP_Post             $source_post
	 * @param int                  $source_blog_id
	 * @param int                  $target_blog_id
	 *
	 * @return array<string, mixed>
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
	public static function prefix_source_language( array $post_data, \WP_Post $source_post, int $source_blog_id, int $target_blog_id ): array {
		$lang_code = substr( Collection::get_blog_language( $source_blog_id ), 0, 2 );

		$post_data['post_title'] = sprintf(
			/* translators: 1: language code, 2: original post title */
			__( 'From %1$s: %2$s', 'multisite-language-switcher' ),
			$lang_code,
			$post_data['post_title']
		);

		return $post_data;
	}

	/**
	 * @param \WP_Post             $source_post
	 * @param int                  $source_blog_id
	 * @param int                  $target_blog_id
	 * @param string               $target_lang
	 * @param array<string, mixed> $post_data
	 *
	 * @return array<string, mixed>
	 */
	protected function prepare_taxonomies(
		\WP_Post $source_post,
		int $source_blog_id,
		int $target_blog_id,
		string $target_lang,
		array $post_data
	): array {
		switch_to_blog( $source_blog_id );

		$taxonomies = get_object_taxonomies( $source_post->post_type );
		$terms      = $taxonomies ? wp_get_object_terms( $source_post->ID, $taxonomies ) : array();
		$tax_input  = array();

		if ( is_array( $terms ) && $terms ) {
			$names = array();
			foreach ( $terms as $term ) {
				$names[ $term->term_id ] = Tax::PREFIX . Tax::SEPARATOR . $term->term_id;
			}

			wp_prime_option_caches( array_values( $names ) );

			foreach ( $terms as $term ) {
				$linked = (array) get_option( $names[ $term->term_id ], array() );

				if ( ! empty( $linked[ $target_lang ] ) ) {
					$tax_input[ $term->taxonomy ][] = (int) $linked[ $target_lang ];
				}
			}
		}

		restore_current_blog();

		$post_data['_msls_tax_input'] = $tax_input;

		/**
		 * Filters the mapped taxonomy terms before assigning them.
		 *
		 * @param array<string, int[]> $tax_input       Taxonomy => term IDs mapping.
		 * @param \WP_Post             $source_post     The source post object.
		 * @param int                  $source_blog_id  The source blog ID.
		 * @param int                  $target_blog_id  The target blog ID.
		 *
		 * @since 3.0.0
		 */
		$post_data['_msls_tax_input'] = apply_filters(
			'msls_quick_create_tax_input',
			$post_data['_msls_tax_input'],
			$source_post,
			$source_blog_id,
			$target_blog_id
		);

		return $post_data;
	}

	/**
	 * @param array<string, mixed> $post_data
	 * @param int                  $new_post_id
	 */
	protected function assign_taxonomies( array $post_data, int $new_post_id ): void {
		if ( empty( $post_data['_msls_tax_input'] ) ) {
			return;
		}

		foreach ( $post_data['_msls_tax_input'] as $taxonomy => $term_ids ) {
			wp_set_object_terms( $new_post_id, $term_ids, $taxonomy );
		}
	}

	/**
	 * @param int $source_post_id
	 * @param int $source_blog_id
	 * @param int $new_post_id
	 * @param int $target_blog_id
	 */
	protected function establish_link(
		int $source_post_id,
		int $source_blog_id,
		int $new_post_id,
		int $target_blog_id
	): void {
		$collection  = msls_blog_collection();
		$source_lang = Collection::get_blog_language( $source_blog_id );
		$target_lang = Collection::get_blog_language( $target_blog_id );

		// Read existing links from the source post.
		switch_to_blog( $source_blog_id );
		$source_options = new Post( $source_post_id );
		$existing_links = $source_options->get_arr();
		restore_current_blog();

		// Build a complete link map: all existing links + source + target.
		$link_map                 = $existing_links;
		$link_map[ $source_lang ] = $source_post_id;
		$link_map[ $target_lang ] = $new_post_id;

		// Update every blog in the link map.
		foreach ( $link_map as $lang => $post_id ) {
			if ( empty( $post_id ) ) {
				continue;
			}

			$blog_id = $collection->get_blog_id( $lang );

			if ( null === $blog_id ) {
				continue;
			}

			switch_to_blog( $blog_id );

			$options   = new Post( $post_id );
			$save_data = $link_map;
			unset( $save_data[ $lang ] );

			$options->save( $save_data );

			restore_current_blog();
		}
	}
}
