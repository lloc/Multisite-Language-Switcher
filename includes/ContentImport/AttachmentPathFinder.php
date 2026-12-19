<?php

namespace lloc\Msls\ContentImport;

use lloc\Msls\Registry\Instance;

class AttachmentPathFinder extends Instance {

	const LINKED = '_msls_linked';

	/**
	 * Real paths of the source directories whose files must survive, keyed by the attachment being deleted.
	 *
	 * @var array<int, string>
	 */
	protected array $protected_dirs = array();

	/**
	 * Attachments whose row is gone, so the next clean_post_cache is the one after the file deletion.
	 *
	 * @var array<int, true>
	 */
	protected array $row_deleted = array();

	/**
	 * Linked attachments point to the source blog's files, so deleting one must not delete any of them.
	 *
	 * Hooked to delete_attachment, while the attachment's meta still exists.
	 *
	 * @param int $attachment_id
	 */
	public function protect_linked_files( $attachment_id ): void {
		$attachment_id = (int) $attachment_id;
		if ( ! $this->has_import_data( $attachment_id ) ) {
			return;
		}

		$file = get_attached_file( $attachment_id );
		if ( ! is_string( $file ) || '' === $file ) {
			return;
		}

		$dir = realpath( dirname( $file ) );
		if ( false === $dir ) {
			return;
		}

		$this->protected_dirs[ $attachment_id ] = wp_normalize_path( $dir );
	}

	/**
	 * Hooked to deleted_post, which fires after the row is gone and right before the files are deleted.
	 *
	 * @param int $post_id
	 */
	public function mark_row_deleted( $post_id ): void {
		$post_id = (int) $post_id;
		if ( isset( $this->protected_dirs[ $post_id ] ) ) {
			$this->row_deleted[ $post_id ] = true;
		}
	}

	/**
	 * Hooked to wp_delete_file: skips only files in a protected source directory.
	 *
	 * @param mixed $file
	 *
	 * @return mixed
	 */
	public function skip_file_deletion( $file ) {
		if ( empty( $this->protected_dirs ) || ! is_string( $file ) || '' === $file ) {
			return $file;
		}

		$dir = realpath( dirname( $file ) );
		if ( false !== $dir && in_array( wp_normalize_path( $dir ), $this->protected_dirs, true ) ) {
			return '';
		}

		return $file;
	}

	/**
	 * Hooked to clean_post_cache. Core also calls it during the deletion, for example when it
	 * flushes the comment counts, so the protection ends only once the row has been deleted.
	 *
	 * @param int $post_id
	 */
	public function release_linked_files( $post_id ): void {
		$post_id = (int) $post_id;
		if ( empty( $this->row_deleted[ $post_id ] ) ) {
			return;
		}

		unset( $this->protected_dirs[ $post_id ], $this->row_deleted[ $post_id ] );
	}

	/**
	 * @param array<string, array<string, mixed>> $sources
	 * @param mixed                               $size_array
	 * @param string                              $image_src
	 * @param mixed                               $image_meta
	 * @param int                                 $attachment_id
	 *
	 * @return array<string, mixed>
	 */
	public function filter_srcset( array $sources, $size_array, $image_src, $image_meta, $attachment_id ): array {
		$msls_imported = $this->has_import_data( $attachment_id );
		if ( ! $msls_imported ) {
			return $sources;
		}

		$source_post = get_blog_post( $msls_imported['blog'], $msls_imported['post'] );
		if ( is_null( $source_post ) ) {
			return $sources;
		}

		$extension             = '.' . pathinfo( $source_post->guid, PATHINFO_EXTENSION );
		$pattern               = '/(-[\\d]+x[\\d]+)*' . preg_quote( $extension, '/' ) . '$/';
		$src_without_extension = preg_replace( $pattern, '', $image_src );

		foreach ( $sources as $key => &$value ) {
			preg_match( $pattern, $value['url'], $matches );
			$w_and_h      = ! empty( $matches[1] ) ? $matches[1] : '';
			$value['url'] = $src_without_extension . $w_and_h . $extension;
		}

		return $sources;
	}

	/**
	 * @param int $attachment_id
	 * @return array<string, mixed>|false
	 */
	protected function has_import_data( $attachment_id ) {
		if ( $attachment_id < 1 ) {
			return false;
		}

		$msls_imported = get_post_meta( $attachment_id, self::LINKED, true );
		if ( empty( $msls_imported ) ) {
			return false;
		}

		if ( ! (
			is_array( $msls_imported )
			&& array_key_exists( 'blog', $msls_imported )
			&& array_key_exists( 'post', $msls_imported )
		)
		) {
			delete_post_meta( $attachment_id, self::LINKED );

			return false;
		}

		return $msls_imported;
	}

	/**
	 * @param string $url
	 * @param int    $attachment_id
	 * @return string
	 */
	public function filter_attachment_url( $url, $attachment_id ) {
		$msls_imported = $this->has_import_data( $attachment_id );
		if ( ! $msls_imported || $attachment_id < 1 ) {
			return $url;
		}

		$source_post = $this->get_source_post( $attachment_id, $msls_imported );

		if ( false === $source_post ) {
			return $url;
		}

		return $source_post->guid;
	}

	/**
	 * @param positive-int         $attachment_id
	 * @param array<string, mixed> $msls_imported
	 *
	 * @return \WP_Post|false
	 */
	protected function get_source_post( $attachment_id, $msls_imported ) {
		$source_post = get_blog_post( $msls_imported['blog'], $msls_imported['post'] );

		if ( ! $source_post instanceof \WP_Post ) {
			delete_post_meta( $attachment_id, self::LINKED );

			return false;
		}

		return $source_post;
	}
}
