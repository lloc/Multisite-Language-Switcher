<?php declare( strict_types=1 );

namespace lloc\Msls\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use lloc\Msls\Blog\Collection;
use lloc\Msls\Component\Component;
use lloc\Msls\Options\Options;
use lloc\Msls\Options\Post\Post;

/**
 * Handling of existing/not existing translations in the backend listings of
 * various post types
 *
 * @package Msls
 */
class CustomColumn extends Main {

	public static function init(): void {
		static::create()->add_hooks();
	}

	protected function add_hooks(): void {
		if ( $this->options->is_excluded() ) {
			return;
		}

		$post_type = msls_post_type()->get_request();

		if ( ! empty( $post_type ) ) {
			add_filter( "manage_{$post_type}_posts_columns", array( $this, 'th' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'td' ), 10, 2 );
			add_action( 'manage_posts_extra_tablenav', array( $this, 'prime_caches' ) );
		}
	}

	/**
	 * Loads the options of the listed posts and their translations in one query per blog
	 *
	 * @param string $which
	 */
	public function prime_caches( $which ): void {
		global $wp_query;

		if ( 'top' !== $which || ! $wp_query instanceof \WP_Query || empty( $wp_query->posts ) ) {
			return;
		}

		$names = array();
		foreach ( wp_list_pluck( $wp_query->posts, 'ID' ) as $id ) {
			$names[] = Post::PREFIX . Post::SEPARATOR . $id;
		}

		wp_prime_option_caches( $names );

		$targets = array();
		foreach ( $names as $name ) {
			foreach ( (array) get_option( $name, array() ) as $language => $target_id ) {
				$targets[ $language ][] = (int) $target_id;
			}
		}

		foreach ( $this->collection->get() as $blog ) {
			$language = $blog->get_language();
			if ( empty( $targets[ $language ] ) ) {
				continue;
			}

			switch_to_blog( $blog->userblog_id );
			_prime_post_caches( $targets[ $language ], false, false );
			restore_current_blog();
		}
	}

	/**
	 * Table header
	 *
	 * @param string[] $columns
	 *
	 * @return string[]
	 */
	public function th( array $columns ) {
		$blogs = $this->collection->get();
		if ( $blogs ) {
			$html = '';
			foreach ( $blogs as $blog ) {
				$language  = $blog->get_language();
				$icon_type = $this->options->get_icon_type();
				$icon      = ( new Icon() )->set_language( $language )->set_icon_type( $icon_type );

				$html .= '<span class="msls-icon-wrapper ' . esc_attr( $icon_type ) . '">';
				$html .= $icon->get_icon();
				$html .= '</span>';
			}
			$columns['mslscol'] = $html;
		}

		return $columns;
	}

	/**
	 * Table body
	 *
	 * @param string $column_name
	 * @param int    $item_id
	 */
	public function td( $column_name, $item_id ): void {
		if ( 'mslscol' === $column_name ) {
			$blogs           = $this->collection->get();
			$origin_language = Collection::get_blog_language();
			if ( $blogs ) {
				$mydata = Options::create( $item_id );
				foreach ( $blogs as $blog ) {
					switch_to_blog( $blog->userblog_id );

					$language = $blog->get_language();

					$icon = Icon::create();
					$icon->set_language( $language );
					$icon->set_id( $item_id );
					$icon->set_origin_language( $origin_language );

					$icon->set_icon_type( 'action' );

					if ( $mydata->has_value( $language ) ) {
						$icon->set_href( (int) $mydata->$language );
					}

					echo wp_kses(
						sprintf(
							'<span class="msls-icon-wrapper %1$s">%2$s</span>',
							esc_attr( $this->options->get_icon_type() ),
							$icon->get_a()
						),
						Component::get_allowed_html()
					);

					restore_current_blog();
				}
			}
		}
	}
}
