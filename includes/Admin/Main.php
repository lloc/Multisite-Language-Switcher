<?php declare( strict_types=1 );

namespace lloc\Msls\Admin;

use lloc\Msls\Plugin;
use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\Component\Component;
use lloc\Msls\Data\Json;
use lloc\Msls\Data\LanguageArray;
use lloc\Msls\Options\Options;
use lloc\Msls\Options\Post\Post;
use lloc\Msls\Options\Unlinker;
use lloc\Msls\Request\Fields;
use lloc\Msls\RestApi\Request;

/**
 * Abstraction for the hook classes
 *
 * @package Msls
 */
class Main {

	const MSLS_SAVE_ACTION = 'msls_main_save';

	/**
	 * Instance of options
	 *
	 * @var Options
	 */
	protected $options;

	/**
	 * Collection of blog objects
	 *
	 * @var Collection
	 */
	protected $collection;

	/**
	 * Constructor
	 *
	 * @param Options    $options
	 * @param Collection $collection
	 */
	final public function __construct( Options $options, Collection $collection ) {
		$this->options    = $options;
		$this->collection = $collection;
	}

	/**
	 * @return static
	 */
	public static function create(): Main {
		return new static( msls_options(), msls_blog_collection() );
	}

	/**
	 * Prints a message in the error log if WP_DEBUG is true
	 *
	 * @param mixed $message
	 */
	public function debugger( $message ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG === true ) {
			if ( is_array( $message ) || is_object( $message ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
				$message = print_r( $message, true );
			}

			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'MSLS Debug: ' . $message );
		}
	}

	/**
	 * Get the input array
	 *
	 * @param int $object_id
	 *
	 * @return array<string, int>
	 */
	public function get_input_array( $object_id ): array {
		$arr = array();

		$current_blog = $this->collection->get_current_blog();
		if ( ! is_null( $current_blog ) ) {
			$arr[ $current_blog->get_language() ] = (int) $object_id;
		}

		$input_post = filter_input_array( INPUT_POST );
		if ( ! is_array( $input_post ) ) {
			return $arr;
		}

		$offset = strlen( Component::INPUT_PREFIX );
		foreach ( $input_post as $key => $value ) {
			if ( false === strpos( $key, Component::INPUT_PREFIX ) || empty( $value ) ) {
				continue;
			}

			$arr[ substr( $key, $offset ) ] = intval( $value );
		}

		return $arr;
	}

	/**
	 * Checks if the current input comes from the autosave-functionality
	 *
	 * @param int $post_id
	 *
	 * @return bool
	 */
	public function is_autosave( $post_id ): bool {
		return ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id );
	}

	/**
	 * Checks for the nonce in the INPUT_POST
	 *
	 * @return boolean
	 */
	public function verify_nonce(): bool {
		return Request::has_var( Fields::FIELD_MSLS_NONCENAME ) && wp_verify_nonce( Request::get_var( Fields::FIELD_MSLS_NONCENAME ), Plugin::path() );
	}

	/**
	 * Checks the edit capability for an object on the given blog
	 *
	 * @param int    $blog_id
	 * @param int    $object_id
	 * @param string $class_name
	 *
	 * @phpstan-param class-string<Options> $class_name
	 *
	 * @return bool
	 */
	public function current_user_can_edit( int $blog_id, int $object_id, string $class_name ): bool {
		return Blog::current_user_can( $blog_id, is_a( $class_name, Post::class, true ) ? 'edit_post' : 'edit_term', $object_id );
	}

	/**
	 * Removes a deleted post from the links of its translations
	 *
	 * Kept for code that calls it directly: the plugin itself unlinks
	 * through `Unlinker`, on every deletion.
	 *
	 * @param int $object_id
	 *
	 * @codeCoverageIgnore
	 */
	public function delete( $object_id ): void {
		( new Unlinker( $this->collection ) )->unlink( (int) $object_id, Post::class );
	}

	/**
	 * Runs $fetch on the requested blog and dies with the filtered JSON results
	 *
	 * @param non-empty-string $results_hook Filter for the results, `msls_meta_box_suggest_results` or `msls_post_tag_suggest_results`.
	 * @param string           $type_key     Context key for the requested post type or taxonomy.
	 * @param callable         $fetch        Gets the Json and whether the user may edit posts on that blog.
	 */
	protected static function suggest_response( string $results_hook, string $type_key, callable $fetch ): void {
		$json = new Json();

		if ( Request::has_var( Fields::FIELD_BLOG_ID ) ) {
			$blog_id = (int) Request::get_var( Fields::FIELD_BLOG_ID );

			switch_to_blog( $blog_id );
			$fetch( $json, Blog::current_user_can( $blog_id, 'edit_posts' ) );
			restore_current_blog();
		}

		$context = array(
			'blog_id'   => Request::get_var( Fields::FIELD_BLOG_ID ),
			$type_key   => Request::get_var( Fields::FIELD_POST_TYPE ),
			's'         => Request::get_var( Fields::FIELD_S ),
			'source_id' => Request::get_var( Fields::FIELD_SOURCE_ID ),
		);

		/**
		 * Filters the suggest results before encoding
		 *
		 * @param array<int, array{value: int, label: string}> $results
		 * @param array<string, mixed> $context
		 *
		 * @since 2.12.0
		 */
		$results = (array) apply_filters( $results_hook, $json->get(), $context ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- both callers pass a literal "msls_" hook name.

		wp_die( (string) wp_json_encode( $results ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Sets the element linked in the request when $exists finds it on the origin blog
	 *
	 * @template T of object
	 *
	 * @param T        $mydata
	 * @param callable $exists
	 *
	 * @return T
	 */
	protected function maybe_set_linked( $mydata, callable $exists ) {
		if ( ! Request::isset( array( Fields::FIELD_MSLS_ID, Fields::FIELD_MSLS_LANG ) ) ) {
			return $mydata;
		}

		$origin_lang = (string) Request::get_var( Fields::FIELD_MSLS_LANG );
		if ( isset( $mydata->{$origin_lang} ) ) {
			return $mydata;
		}

		$origin_id      = Request::get_var( Fields::FIELD_MSLS_ID );
		$origin_blog_id = $this->collection->get_blog_id( $origin_lang );
		if ( null === $origin_blog_id ) {
			return $mydata;
		}

		switch_to_blog( $origin_blog_id );
		$found = $exists( $origin_id );
		restore_current_blog();

		if ( $found ) {
			$mydata->{$origin_lang} = $origin_id;
		}

		return $mydata;
	}

	/**
	 * Save
	 *
	 * @param int                   $object_id
	 * @param class-string<Options> $class_name
	 *
	 * @codeCoverageIgnore
	 */
	protected function save( $object_id, $class_name ): void {
		if ( has_action( self::MSLS_SAVE_ACTION ) ) {
			/**
			 * Calls completely customized save-routine
			 *
			 * @param int $object_id
			 * @param string $class_name
			 *
			 * @since 0.9.9
			 */
			do_action( self::MSLS_SAVE_ACTION, $object_id, $class_name ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant value is already prefixed with "msls_".

			return;
		}

		$current_blog = $this->collection->get_current_blog();
		if ( ! $current_blog instanceof Blog ) {
			$this->debugger( 'BlogCollection returns false when calling has_current_blog.' );

			return;
		}

		$options = new $class_name( $object_id );
		$temp    = $options->get_arr();
		$input   = $this->get_input_array( $object_id );

		foreach ( $this->collection->get() as $blog ) {
			$language = $blog->get_language();
			$new_id   = $input[ $language ] ?? 0;
			$old_id   = (int) ( $temp[ $language ] ?? 0 );

			if ( 0 === $new_id || $new_id === $old_id ) {
				continue;
			}

			if ( ! $this->current_user_can_edit( (int) $blog->userblog_id, $new_id, $class_name ) ) {
				unset( $input[ $language ] );

				if ( 0 !== $old_id ) {
					$input[ $language ] = $old_id;
				}
			}
		}

		$language = $current_blog->get_language();
		$msla     = new LanguageArray( $input );

		if ( 0 !== $msla->get_val( $language ) ) {
			$options->save( $msla->get_arr( $language ) );
		} else {
			$options->delete();
		}

		foreach ( $this->collection->get() as $blog ) {
			switch_to_blog( $blog->userblog_id );

			$language = $blog->get_language();
			$larr_id  = $msla->get_val( $language );

			if ( 0 !== $larr_id ) {
				if ( $this->current_user_can_edit( (int) $blog->userblog_id, $larr_id, $class_name ) ) {
					$options = new $class_name( $larr_id );
					$options->save( $msla->get_arr( $language ) );
				}
			} elseif ( isset( $temp[ $language ] ) && $this->current_user_can_edit( (int) $blog->userblog_id, (int) $temp[ $language ], $class_name ) ) {
				$options = new $class_name( $temp[ $language ] );
				$options->delete();
			}

			restore_current_blog();
		}
	}
}
