<?php declare( strict_types=1 );

namespace lloc\Msls\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\Component\Component;
use lloc\Msls\Component\Wrapper;
use lloc\Msls\ContentImport\MetaBox as ContentImportMetaBox;
use lloc\Msls\Data\Json;
use lloc\Msls\Options\Post\Post;
use lloc\Msls\Plugin;
use lloc\Msls\Request\Fields;
use lloc\Msls\RestApi\Request;
use WP_Post_Type;

/**
 * Meta box for the edit mode of the (custom) post types
 *
 * @package Msls
 */
final class MetaBox extends Main {

	public static function init(): void {
		$obj = self::create();

		if ( ! $obj->options->is_excluded() ) {
			add_action( 'add_meta_boxes', array( $obj, 'add' ) );
			add_action( 'save_post', array( $obj, 'set' ) );
		}
	}

	/**
	 * Suggest
	 *
	 * Echo a JSON-ified array of posts of the given post-type and
	 * the requested search-term and then die silently
	 */
	public static function suggest(): void {
		self::suggest_response(
			'msls_meta_box_suggest_results',
			'post_type',
			function ( Json $json, bool $can_edit ): void {
				if ( ! $can_edit ) {
					return;
				}

				$args = array(
					'post_status'    => get_post_stati( array( 'internal' => '' ) ),
					'posts_per_page' => 10,
				);

				if ( Request::has_var( Fields::FIELD_POST_TYPE ) ) {
					$args['post_type'] = sanitize_text_field( Request::get_var( Fields::FIELD_POST_TYPE ) );
				}

				if ( Request::has_var( Fields::FIELD_S ) ) {
					$value_s = sanitize_text_field( Request::get_var( Fields::FIELD_S ) );

					/**
					 * If the value is numeric, we assume it is a post ID
					 */
					is_numeric( $value_s ) ? $args['include'] = array( $value_s ) : $args['s'] = $value_s;
				}

				self::get_suggested_fields( $json, $args );
			}
		);
	}

	/**
	 * @param Json                 $json
	 * @param array<string, mixed> $args
	 *
	 * @return Json
	 */
	public static function get_suggested_fields( Json $json, array $args ): Json {
		/**
		 * Overrides the query-args for the 'suggest' fields in the MetaBox
		 *
		 * @param array $args<string, mixed>
		 *
		 * @since 0.9.9
		 */
		$args = (array) apply_filters( 'msls_meta_box_suggest_args', $args );

		foreach ( get_posts( $args ) as $post ) {
			if ( ! $post instanceof \WP_Post || ! current_user_can( 'read_post', $post->ID ) ) {
				continue;
			}

			/**
			 * Manipulates the WP_Post object before using it
			 *
			 * @since 0.9.9
			 */
			$filtered = apply_filters( 'msls_meta_box_suggest_post', $post );
			if ( $filtered instanceof \WP_Post ) {
				$post = $filtered;
			}

			$json->add( $post->ID, get_the_title( $post ) );
		}

		wp_reset_postdata();

		return $json;
	}

	/**
	 * Adds the meta box to the post types
	 */
	public function add(): void {
		foreach ( msls_post_type()->get() as $post_type ) {

			add_meta_box(
				'msls',
				apply_filters(
					'msls_metabox_post_select_title',
					__( 'Multisite Language Switcher', 'multisite-language-switcher' )
				),
				array(
					$this,
					(
					msls_options()->activate_autocomplete ?
						'render_input' :
						'render_select'
					),
				),
				$post_type,
				'side',
				'high'
			);

			if ( msls_options()->activate_content_import ) {
				add_meta_box(
					'msls-content-import',
					apply_filters(
						'msls_metabox_post_import_title',
						__( 'Multisite Language Switcher - Import content', 'multisite-language-switcher' )
					),
					array(
						ContentImportMetaBox::instance(),
						'render',
					),
					$post_type,
					'side',
					'high'
				);
				add_action( 'admin_footer', array( ContentImportMetaBox::instance(), 'print_modal_html' ) );
			}
		}
	}

	/**
	 * Render the classic select-box
	 *
	 * @uses selected
	 */
	public function render_select(): void {
		$this->render_rows(
			function ( Blog $blog, string $language, Icon $icon, string $icon_type, Post $mydata, string $type, string $action ): string {
				$pt_object = get_post_type_object( $type );
				if ( $pt_object instanceof WP_Post_Type && $pt_object->hierarchical ) {
					$args = array(
						'post_type'         => $type,
						'selected'          => $mydata->$language,
						'name'              => Component::INPUT_PREFIX . $language,
						'show_option_none'  => ' ',
						'option_none_value' => 0,
						'sort_column'       => 'menu_order, post_title',
						'echo'              => 0,
					);

					/**
					 * Overrides the args for wp_dropdown_pages when using the HTML select in the MetaBox
					 *
					 * @param array $args
					 *
					 * @since 1.0.5
					 */
					$args = (array) apply_filters( 'msls_meta_box_render_select_hierarchical', $args );

					$selects = wp_dropdown_pages( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 'echo' => 0 returns the markup.
				} else {
					$selects = sprintf(
						'<select name="msls_input_%1$s"><option value="0"></option>%2$s</select>',
						esc_attr( $language ),
						$this->render_options( $type, $mydata->$language )
					);
				}

				return sprintf(
					'<li><label for="msls_input_%1$s" class="msls-icon-wrapper %5$s">%2$s</label>%3$s%4$s</li>',
					esc_attr( $language ),
					$icon,
					$selects,
					$action,
					esc_attr( $icon_type )
				);
			},
			function ( string $rows ): void {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo ( new Wrapper( 'ul', $rows ) )->render();
			}
		);
	}

	/**
	 * @param string $type
	 * @param ?int   $msls_id
	 *
	 * @return string
	 */
	public function render_options( $type, $msls_id ): string {
		$options = array();

		$posts = get_posts(
			array(
				'post_type'              => $type,
				'post_status'            => get_post_stati( array( 'internal' => '' ) ),
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'posts_per_page'         => - 1,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $posts as $post ) {
			$options[] = $this->render_option( $post->ID, intval( $msls_id ) );
		}

		return implode( PHP_EOL, $options );
	}

	/**
	 * @param int $post_id
	 * @param int $msls_id
	 *
	 * @return string
	 */
	public function render_option( int $post_id, ?int $msls_id ): string {
		return wp_kses(
			sprintf(
				'<option value="%d" %s>%s</option>',
				esc_attr( strval( $post_id ) ),
				selected( $post_id, $msls_id, false ),
				get_the_title( $post_id )
			),
			Component::get_allowed_html()
		);
	}

	public function render_input(): void {
		$this->render_rows(
			function ( Blog $blog, string $language, Icon $icon, string $icon_type, Post $mydata, string $type, string $action ): string {
				$value = '';
				$title = '';
				if ( $mydata->has_value( $language ) ) {
					$value = $mydata->$language;
					$title = get_the_title( $value );
				}

				return sprintf(
					'<li class=""><label for="msls_title_%1$s" class="msls-icon-wrapper %7$s">%2$s</label><input type="hidden" id="msls_id_%1$s" name="msls_input_%3$s" value="%4$s"/><input class="msls_title" id="msls_title_%1$s" name="msls_title_%1$s" type="text" value="%5$s"/>%6$s</li>',
					$blog->userblog_id,
					$icon,
					$language,
					$value,
					$title,
					$action,
					esc_attr( $icon_type )
				);
			},
			function ( string $rows, string $type, int $post_id ): void {
				echo wp_kses(
					sprintf(
						'<ul>%s</ul><input type="hidden" name="msls_post_type" id="msls_post_type" value="%s"/><input type="hidden" name="msls_action" id="msls_action" value="suggest_posts"/><input type="hidden" name="msls_source_id" id="msls_source_id" value="%d"/>',
						$rows,
						$type,
						$post_id
					),
					Component::get_allowed_html()
				);
			}
		);
	}

	/**
	 * Renders one row per blog with $row and passes them to $output
	 *
	 * @param callable $row
	 * @param callable $output
	 */
	private function render_rows( callable $row, callable $output ): void {
		$blogs = $this->collection->get();
		if ( ! $blogs ) {
			$message = esc_html__(
				'You should define at least another blog in a different language in order to have some benefit from this plugin!',
				'multisite-language-switcher'
			);

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo ( new Wrapper( 'p', $message ) )->render();

			return;
		}

		global $post;

		$type = get_post_type( $post->ID );
		if ( false === $type ) {
			return;
		}

		$mydata          = new Post( $post->ID );
		$origin_language = Collection::get_blog_language();
		$is_saved        = 'auto-draft' !== get_post_status( $post );

		$this->maybe_set_linked_post( $mydata );

		$temp = $post;
		$rows = '';

		wp_nonce_field( Plugin::path(), 'msls_noncename' );

		foreach ( $blogs as $blog ) {
			switch_to_blog( $blog->userblog_id );

			$language  = $blog->get_language();
			$icon_type = $this->options->get_icon_type();
			$icon      = Icon::create( $type )->set_language( $language )->set_icon_type( $icon_type );

			$linked_post_id = null;
			if ( $mydata->has_value( $language ) ) {
				$linked_post_id = (int) $mydata->$language;
				$icon->set_href( $linked_post_id );
			}

			$action = $is_saved ? $this->get_create_new_link( $type, $language, $post->ID, $origin_language, $linked_post_id ) : '';
			$rows  .= $row( $blog, $language, $icon, $icon_type, $mydata, $type, $action );

			restore_current_blog();
		}

		$output( $rows, $type, $post->ID );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$post = $temp;
	}

	/**
	 * Renders the action element for a language row in the metabox.
	 *
	 * Returns a "+" create button (Quick Create or classic link) when no
	 * translation is linked, or an external-link icon when one exists.
	 *
	 * @param string $type           Post type slug.
	 * @param string $language       Target language code.
	 * @param int    $post_id        Current (source) post ID.
	 * @param string $origin_language Source blog language code.
	 * @param ?int   $linked_post_id Linked translation post ID, or null.
	 *
	 * @return string
	 */
	private function get_create_new_link( string $type, string $language, int $post_id, string $origin_language, ?int $linked_post_id ): string {
		if ( null !== $linked_post_id ) {
			$href = (string) get_edit_post_link( $linked_post_id );

			if ( '' !== $href ) {
				$title = sprintf(
					/* translators: %s: language code */
					__( 'Edit the translation in the %s-blog', 'multisite-language-switcher' ),
					$language
				);

				return sprintf(
					'<a class="msls-edit-link" href="%1$s" target="_blank" title="%2$s"><span class="dashicons dashicons-external"></span></a>',
					esc_url( $href ),
					esc_attr( $title )
				);
			}
		}

		if ( msls_options()->activate_quick_create ) {
			$action_icon = ( new Icon( $type ) )
				->set_language( $language )
				->set_icon_type( 'action' )
				->set_id( $post_id )
				->set_origin_language( $origin_language );

			return $action_icon->get_a();
		}

		$action_icon = ( new Icon( $type ) )
			->set_language( $language )
			->set_icon_type( 'action' )
			->set_id( $post_id )
			->set_origin_language( $origin_language );

		$href = $action_icon->get_edit_new();

		$title = sprintf(
			/* translators: %s: language code */
			__( 'Create a new translation in the %s-blog', 'multisite-language-switcher' ),
			$language
		);

		return sprintf(
			'<a class="msls-create-new" href="%1$s" target="_blank" title="%2$s"><span class="dashicons dashicons-plus"></span></a>',
			esc_url( $href ),
			esc_attr( $title )
		);
	}

	/**
	 * Set
	 *
	 * @param int $post_id
	 */
	public function set( $post_id ): void {
		if ( $this->is_autosave( $post_id ) || ! $this->verify_nonce() ) {
			return;
		}

		$post_type  = Request::get_var( Fields::FIELD_POST_TYPE );
		$capability = 'page' === $post_type ? 'edit_page' : 'edit_post';

		if ( ! current_user_can( $capability, $post_id ) ) {
			return;
		}

		$this->save( $post_id, Post::class );
	}

	/**
	 * Sets the selected element in the data from the `$_GET` superglobal, if any.
	 *
	 * @param Post $mydata
	 *
	 * @return Post
	 */
	public function maybe_set_linked_post( Post $mydata ) {
		return $this->maybe_set_linked(
			$mydata,
			function ( $id ): bool {
				return get_post( $id ) instanceof \WP_Post;
			}
		);
	}
}
