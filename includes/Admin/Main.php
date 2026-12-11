<?php declare( strict_types=1 );

namespace lloc\Msls\Admin;

use lloc\Msls\Plugin;
use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\Component\Component;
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
