<?php

namespace lloc\Msls\ContentImport;

use lloc\Msls\Registry\Instance;

class AttachmentPathFinder extends Instance {

	const LINKED = '_msls_linked';

	/**
	 * @var array<int, true>
	 */
	protected array $deleting = array();

	/**
	 * Linked attachments point to the source blog's files, so deleting one must not delete any file.
	 *
	 * @param int $attachment_id
	 */
	public function protect_linked_files( $attachment_id ): void {
		if ( $this->has_import_data( (int) $attachment_id ) ) {
			$this->deleting[ (int) $attachment_id ] = true;
			add_filter( 'wp_delete_file', array( $this, 'skip_file_deletion' ), PHP_INT_MAX );
		}
	}

	/**
	 * @param string $file
	 */
	public function skip_file_deletion( $file ): string {
		return '';
	}

	/**
	 * @param int $post_id
	 */
	public function release_linked_files( $post_id ): void {
		unset( $this->deleting[ (int) $post_id ] );
		if ( empty( $this->deleting ) ) {
			remove_filter( 'wp_delete_file', array( $this, 'skip_file_deletion' ), PHP_INT_MAX );
		}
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
