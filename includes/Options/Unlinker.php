<?php declare( strict_types=1 );

namespace lloc\Msls\Options;

use lloc\Msls\Blog\Collection;
use lloc\Msls\Options\Post\Post;
use lloc\Msls\Options\Tax\Tax;

/**
 * Removes a deleted post or term from the translations it was linked to
 *
 * The hooks are registered on every request, not only on the admin screens,
 * because posts are deleted from many places: the post list, the editors
 * through the REST API, WP-CLI, and the cron event that empties the trash.
 *
 * Trashing a post does not unlink it. It can still be restored, and the
 * frontend leaves it out of the alternate links while it is not published.
 *
 * @package Msls
 */
final class Unlinker {

	/**
	 * Collection of blog objects, resolved on first use
	 *
	 * @var Collection|null
	 */
	protected ?Collection $collection;

	/**
	 * Builds the unlinker
	 *
	 * Without a collection, the blog collection is built only when an object
	 * is deleted, not on every request that registers the hooks.
	 *
	 * @param Collection|null $collection
	 */
	public function __construct( ?Collection $collection = null ) {
		$this->collection = $collection;
	}

	public static function init(): void {
		$obj = new self();

		add_action( 'before_delete_post', array( $obj, 'delete_post' ) );
		add_action( 'delete_term', array( $obj, 'delete_term' ) );
	}

	/**
	 * @param int $post_id
	 */
	public function delete_post( $post_id ): void {
		if ( false !== wp_is_post_revision( (int) $post_id ) ) {
			return;
		}

		$this->unlink( (int) $post_id, Post::class );
	}

	/**
	 * @param int $term_id
	 */
	public function delete_term( $term_id ): void {
		$this->unlink( (int) $term_id, Tax::class );
	}

	/**
	 * Drops the object from the links of its translations and deletes its own links
	 *
	 * The translations stay linked to each other. No capability is checked:
	 * the object is gone, and the empty-trash cron event runs without a user.
	 *
	 * The object belongs to the blog WordPress is switched to, which is not
	 * always the blog that serves the request, so the language comes from
	 * get_current_blog_id() and not from the current blog of the collection.
	 *
	 * @param int    $object_id
	 * @param string $class_name
	 *
	 * @phpstan-param class-string<Options> $class_name
	 */
	public function unlink( int $object_id, string $class_name ): void {
		$collection = $this->get_collection();
		$blog_id    = get_current_blog_id();

		$current_blog = $collection->get_object( $blog_id );
		if ( is_null( $current_blog ) ) {
			return;
		}

		$options = new $class_name( $object_id );
		$links   = $options->get_arr();
		if ( empty( $links ) ) {
			return;
		}

		$language = $current_blog->get_language();

		foreach ( $collection->get_objects() as $blog ) {
			if ( (int) $blog->userblog_id === $blog_id ) {
				continue;
			}

			$sibling_id = (int) ( $links[ $blog->get_language() ] ?? 0 );
			if ( 0 === $sibling_id ) {
				continue;
			}

			switch_to_blog( $blog->userblog_id );

			$sibling = new $class_name( $sibling_id );
			$arr     = $sibling->get_arr();

			if ( (int) ( $arr[ $language ] ?? 0 ) === $object_id ) {
				unset( $arr[ $language ] );
				$sibling->save( $arr );
			}

			restore_current_blog();
		}

		$options->delete();
	}

	protected function get_collection(): Collection {
		if ( is_null( $this->collection ) ) {
			$this->collection = msls_blog_collection();
		}

		return $this->collection;
	}
}
