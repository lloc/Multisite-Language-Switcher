<?php declare( strict_types=1 );

namespace lloc\Msls\Blog;

use lloc\Msls\Admin\Icon;
use lloc\Msls\Frontend\Pagination;
use lloc\Msls\Options\Options;
use lloc\Msls\Options\OptionsInterface;

/**
 * Internal representation of a blog
 *
 * @property int $userblog_id
 * @package Msls
 */
class Blog {

	const MSLS_GET_PERMALINK_HOOK = 'msls_blog_get_permalink';

	const WP_ADMIN_BAR_SHOW_SITE_ICONS_HOOK = 'wp_admin_bar_show_site_icons';

	/**
	 * WordPress generates such an object
	 *
	 * @var \StdClass
	 */
	private $obj;

	/**
	 * Language-code e.g. "de_DE", or "en_US", or "it_IT"
	 *
	 * @var string
	 */
	private string $language = '';

	/**
	 * Description e.g. "Deutsch", or "English", or "Italiano"
	 *
	 * @var string
	 */
	private string $description;

	/**
	 * Constructor
	 *
	 * @param ?\StdClass $obj
	 * @param string     $description
	 */
	public function __construct( $obj, $description ) {
		if ( is_object( $obj ) ) {
			$this->obj      = $obj;
			$this->language = Collection::get_blog_language( $this->obj->userblog_id );
		}

		$this->description = (string) $description;
	}

	/**
	 * Gets a member of the \StdClass-object by name
	 *
	 * The method return <em>null</em> if the requested member does not exists.
	 *
	 * @param string $key
	 *
	 * @return mixed|null
	 */
	final public function __get( $key ) {
		return $this->obj->$key ?? null;
	}

	/**
	 * Gets the description stored in this object
	 *
	 * The method returns the stored language if the description is empty.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return empty( $this->description ) ? $this->get_language() : $this->description;
	}

	/**
	 * Gets a customized title for the blog
	 *
	 * @param string $icon_type
	 *
	 * @return string
	 */
	public function get_title( string $icon_type = 'flag' ): string {
		$icon = ( new Icon( null ) )->set_language( $this->language )->set_icon_type( $icon_type );

		return sprintf(
			'%1$s %2$s',
			$this->obj->blogname,
			'<span class="msls-icon-wrapper flag">' . $icon->get_icon() . '</span>'
		);
	}

	/**
	 * Gets the language stored in this object
	 *
	 * @param string $preset
	 *
	 * @return string
	 */
	public function get_language( $preset = 'en_US' ) {
		return empty( $this->language ) ? $preset : $this->language;
	}

	/**
	 * Gets the alpha2-part of the language-code
	 *
	 * @return string
	 */
	public function get_alpha2() {
		$language = $this->get_language();

		return substr( $language, 0, 2 );
	}

	/**
	 * @param OptionsInterface $options
	 *
	 * @return string|null
	 */
	public function get_url( $options ) {
		if ( msls_blog_collection()->get_current_blog_id() === $this->obj->userblog_id ) {
			return Pagination::create()->get( $options->get_current_link(), $options, $this->get_language() );
		}

		return $this->get_permalink( $options );
	}

	/**
	 * @param OptionsInterface $options
	 *
	 * @return ?string
	 */
	protected function get_permalink( OptionsInterface $options ) {
		$url = null;

		$is_front_page = is_front_page();
		$is_posts_page = ! $is_front_page && is_home();
		$pagination    = Pagination::create();

		switch_to_blog( $this->obj->userblog_id );

		if ( $is_front_page ) {
			$url = apply_filters( self::MSLS_GET_PERMALINK_HOOK, $options->get_permalink( $this->get_language() ), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant value is already prefixed with "msls_".
		} elseif ( $options->has_value( $this->get_language() ) ) {
			$permalink = $this->get_translation_permalink( $options );
			if ( '' !== $permalink ) {
				$url = apply_filters( self::MSLS_GET_PERMALINK_HOOK, $permalink, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant value is already prefixed with "msls_".
			}
		} elseif ( $is_posts_page ) {
			$page_for_posts = (int) get_option( 'page_for_posts' );
			if ( $page_for_posts > 0 ) {
				$url = apply_filters( self::MSLS_GET_PERMALINK_HOOK, (string) get_permalink( $page_for_posts ), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant value is already prefixed with "msls_".
			}
		}

		if ( is_string( $url ) ) {
			$url = $pagination->get( $url, $options, $this->get_language() );
		}

		restore_current_blog();

		return $url;
	}

	/**
	 * Gets the permalink of the linked translation, empty when it is not available
	 *
	 * Custom implementations of OptionsInterface know nothing of
	 * get_translation_permalink(), so they keep the fallback of get_permalink().
	 *
	 * @param OptionsInterface $options
	 *
	 * @return string
	 */
	protected function get_translation_permalink( OptionsInterface $options ): string {
		if ( $options instanceof Options ) {
			return $options->get_translation_permalink( $this->get_language() );
		}

		return $options->get_permalink( $this->get_language() );
	}

	/**
	 * Sort objects helper
	 *
	 * @param string $a
	 * @param string $b
	 *
	 * @return int
	 */
	public static function internal_cmp( $a, $b ) {
		if ( $a === $b ) {
			return 0;
		}

		return ( $a < $b ? ( - 1 ) : 1 );
	}

	/**
	 * Sort objects by language
	 *
	 * @param Blog $a
	 * @param Blog $b
	 *
	 * @return int
	 */
	public static function language( Blog $a, Blog $b ) {
		return self::internal_cmp( $a->get_language(), $b->get_language() );
	}

	/**
	 * Sort objects by description
	 *
	 * @param Blog $a
	 * @param Blog $b
	 *
	 * @return int
	 */
	public static function description( Blog $a, Blog $b ) {
		return self::internal_cmp( $a->get_description(), $b->get_description() );
	}

	/**
	 * Checks a capability of the current user on the given blog
	 *
	 * @param int    $blog_id
	 * @param string $capability
	 * @param mixed  ...$args
	 *
	 * @return bool
	 */
	public static function current_user_can( int $blog_id, string $capability, ...$args ): bool {
		if ( function_exists( 'current_user_can_for_site' ) ) {
			return current_user_can_for_site( $blog_id, $capability, ...$args );
		}

		return current_user_can_for_blog( $blog_id, $capability, ...$args ); // phpcs:ignore WordPress.WP.DeprecatedFunctions.current_user_can_for_blogFound -- fallback for WordPress < 6.7.
	}

	/**
	 * @return string
	 */
	public function get_blavatar(): string {
		$blavatar_html   = '<div class="blavatar"></div>';
		$show_site_icons = apply_filters( self::WP_ADMIN_BAR_SHOW_SITE_ICONS_HOOK, true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- intentionally reuses WordPress core's own "wp_admin_bar_show_site_icons" hook name, not a plugin-specific hook.

		switch_to_blog( $this->obj->userblog_id );

		if ( true === $show_site_icons && has_site_icon( $this->obj->userblog_id ) ) {
			$blavatar_html = sprintf(
				'<img class="blavatar" src="%s" srcset="%s 2x" alt="" width="16" height="16"%s />',
				esc_url( get_site_icon_url( 16 ) ),
				esc_url( get_site_icon_url( 32 ) ),
				( wp_lazy_loading_enabled( 'img', 'site_icon_in_toolbar' ) ? ' loading="lazy"' : '' )
			);
		}

		restore_current_blog();

		return $blavatar_html;
	}
}
