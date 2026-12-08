<?php declare( strict_types=1 );

namespace lloc\Msls\Frontend;

use lloc\Msls\Admin\Main;
use lloc\Msls\Frontend\Map\HrefLang;
use lloc\Msls\Link\Link;
use lloc\Msls\Link\LinkInterface;
use lloc\Msls\Options\Options;
use lloc\Msls\Options\OptionsInterface;

/**
 * Output in the frontend
 *
 * @package Msls
 */
class Output extends Main {

	const MSLS_ALTERNATE_LINKS_HOOK = 'msls_output_get_alternate_links';

	const MSLS_ALTERNATE_LINKS_ARR_HOOK = 'msls_output_get_alternate_links_arr';

	const MSLS_ALTERNATE_LINKS_DEFAULT_HOOK = 'msls_output_get_alternate_links_default';

	const MSLS_GET_HOOK = 'msls_output_get';

	const MSLS_NO_TRANSLATION_FOUND_HOOK = 'msls_output_no_translation_found';

	const MSLS_GET_TAGS_HOOK = 'msls_output_get_tags';

	public static function create(): Output {
		return new static( msls_options(), msls_blog_collection() );
	}

	public static function init(): object {
		_deprecated_function( __METHOD__, '2.9.2', 'Output::create' );

		return self::create();
	}

	/**
	 * Holds the format for the output
	 *
	 * @var array<string, string>
	 */
	protected array $tags;

	/**
	 * @param ?int $display
	 * @param bool $filter
	 * @param bool $exists
	 *
	 * @return string[]
	 */
	public function get( ?int $display, bool $filter = false, $exists = false ): array {
		$arr = array();

		$blogs = $this->collection->get_filtered( $filter );
		if ( $blogs ) {
			$mydata     = Options::create();
			$link       = Link::create( $display );
			$pagination = Pagination::create();

			foreach ( $blogs as $blog ) {
				$language = $blog->get_language();

				$link->src = $this->options->get_flag_url( $language );
				$link->alt = $language;

				$is_current_blog = $this->collection->is_current_blog( $blog );
				if ( $is_current_blog ) {
					$url       = $pagination->get( $mydata->get_current_link(), $mydata, $language );
					$link->txt = $blog->get_description();
				} else {
					switch_to_blog( $blog->userblog_id );

					if ( $this->is_requirements_not_fulfilled( $mydata, $exists, $language ) ) {
						restore_current_blog();
						continue;
					} else {
						$url       = $pagination->get( $mydata->get_permalink( $language ), $mydata, $language );
						$link->txt = $blog->get_description();
					}

					restore_current_blog();
				}

				if ( empty( $url ) ) {
					continue;
				}

				if ( has_filter( self::MSLS_GET_HOOK ) ) {
					/**
					 * Returns HTML-link for an item of the output-arr
					 *
					 * @param string $url
					 * @param LinkInterface $link
					 * @param bool $is_current_blog
					 *
					 * @since 0.9.8
					 */
					$arr[] = (string) apply_filters( self::MSLS_GET_HOOK, $url, $link, $is_current_blog ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant value is already prefixed with "msls_".
				} else {
					$arr[] = sprintf(
						'<a href="%s" title="%s"%s>%s</a>',
						$url,
						$link->txt,
						$is_current_blog ? ' class="current_language" aria-current="page"' : '',
						$link
					);
				}
			}
		}

		return $arr;
	}

	/**
	 * Get alternate links for the head section
	 *
	 * With several languages an x-default entry is added after the
	 * language links. Which blog it points to is set in the settings
	 * (`x_default`): automatically the main site of the network, else the
	 * first language; a chosen blog; or none at all. When the chosen blog has
	 * no translation of the current page, the automatic choice is used. A
	 * callback on `msls_output_get_alternate_links_default` overrides the
	 * setting: it gets the automatic tag and can change it, or return an
	 * empty string to leave it out.
	 *
	 * Alternate links only make sense with at least two languages. With
	 * fewer, no link is printed, but `msls_output_get_alternate_links_arr`
	 * still runs with an empty array. Each hreflang code is printed once:
	 * when two blogs map to the same code, the first one wins.
	 *
	 * @return string
	 */
	public function get_alternate_links() {
		$blogs     = msls_blog_collection();
		$href_lang = new HrefLang( $blogs );
		$options   = Options::create();
		$format    = '<link rel="alternate" href="%1$s" hreflang="%2$s" />';
		$arr       = array();
		$urls      = array();
		$seen      = array();

		foreach ( $blogs->get_objects() as $blog_id => $blog ) {
			$url = apply_filters( self::MSLS_ALTERNATE_LINKS_HOOK, $blog->get_url( $options ), $blog ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant value is already prefixed with "msls_".
			if ( empty( $url ) ) {
				continue;
			}

			$hreflang = $href_lang->get( $blog->get_language() );
			if ( isset( $seen[ $hreflang ] ) ) {
				continue;
			}

			$seen[ $hreflang ] = true;
			$urls[ $blog_id ]  = (string) $url;
			$arr[]             = sprintf( $format, esc_url( $url ), esc_attr( $hreflang ) );
		}

		if ( count( $arr ) < 2 ) {
			$arr = array();
		}

		$default = '';
		$target  = count( $urls ) > 1 ? $this->get_x_default_url( $urls ) : '';
		if ( '' !== $target ) {
			$default = (string) apply_filters( self::MSLS_ALTERNATE_LINKS_DEFAULT_HOOK, sprintf( $format, esc_url( $target ), 'x-default' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant value is already prefixed with "msls_".
			if ( '' !== $default ) {
				$arr[] = $default;
			}
		}

		$arr = (array) apply_filters( self::MSLS_ALTERNATE_LINKS_ARR_HOOK, $arr ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant value is already prefixed with "msls_".

		return implode( PHP_EOL, $this->remove_own_x_default( $arr, $default ) );
	}

	/**
	 * Drops the x-default entry of MSLS when a callback added its own
	 *
	 * Before MSLS printed x-default for pages with several languages, sites
	 * added it through `msls_output_get_alternate_links_arr`. Their entry wins,
	 * so an update does not leave them with two.
	 *
	 * @param mixed[] $arr Alternate link tags after the filter.
	 * @param string  $own The x-default tag MSLS added, empty if none.
	 *
	 * @return mixed[]
	 */
	protected function remove_own_x_default( array $arr, string $own ): array {
		if ( '' === $own ) {
			return $arr;
		}

		$x_defaults = array_filter(
			$arr,
			function ( $tag ): bool {
				return is_string( $tag ) && 1 === preg_match( '/hreflang\s*=\s*["\']?x-default\b/i', $tag );
			}
		);

		if ( count( $x_defaults ) < 2 ) {
			return $arr;
		}

		$key = array_search( $own, $arr, true );
		if ( false !== $key ) {
			unset( $arr[ $key ] );
		}

		return array_values( $arr );
	}

	/**
	 * Picks the URL for the x-default entry
	 *
	 * @param array<int|string, string> $urls Alternate URLs keyed by blog ID, at least two.
	 *
	 * @return string Empty if x-default is switched off.
	 */
	protected function get_x_default_url( array $urls ): string {
		$setting = $this->has_x_default_filter() ? '' : $this->options->get_x_default();

		if ( Options::X_DEFAULT_NONE === $setting ) {
			return '';
		}

		if ( '' !== $setting && isset( $urls[ (int) $setting ] ) ) {
			return $urls[ (int) $setting ];
		}

		foreach ( $urls as $blog_id => $url ) {
			if ( is_main_site( (int) $blog_id ) ) {
				return $url;
			}
		}

		return (string) reset( $urls );
	}

	/**
	 * Whether code decides the x-default entry
	 *
	 * A callback on `msls_output_get_alternate_links_default` short-circuits
	 * the setting: it receives the automatic tag and its return value is used
	 * as is, also when the setting is "None".
	 *
	 * @return bool
	 */
	public function has_x_default_filter(): bool {
		return false !== has_filter( self::MSLS_ALTERNATE_LINKS_DEFAULT_HOOK );
	}

	/**
	 * Returns a string when the object will be treated like a string
	 *
	 * @return string
	 */
	public function __toString() {
		$arr = $this->get( $this->options->display, false, isset( $this->options->only_with_translation ) );
		if ( empty( $arr ) ) {
			return apply_filters( self::MSLS_NO_TRANSLATION_FOUND_HOOK, '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant value is already prefixed with "msls_".
		}

		$tags = $this->get_tags();

		return $tags['before_output'] . $tags['before_item'] .
				implode( $tags['after_item'] . $tags['before_item'], $arr ) .
				$tags['after_item'] . $tags['after_output'];
	}

	/**
	 * Gets tags for the output
	 *
	 * @return array<string, string>
	 */
	public function get_tags(): array {
		if ( empty( $this->tags ) ) {
			$this->tags = array(
				'before_item'   => $this->options->before_item,
				'after_item'    => $this->options->after_item,
				'before_output' => $this->options->before_output,
				'after_output'  => $this->options->after_output,
			);

			/**
			 * Returns tags array for the output
			 *
			 * @param array $tags
			 *
			 * @since 1.0
			 */
			$this->tags = (array) apply_filters( self::MSLS_GET_TAGS_HOOK, $this->tags ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant value is already prefixed with "msls_".
		}

		return $this->tags;
	}

	/**
	 * Sets tags for the output
	 *
	 * @param string[] $arr
	 *
	 * @return Output
	 */
	public function set_tags( array $arr = array() ): Output {
		$this->tags = wp_parse_args( $this->get_tags(), $arr );

		return $this;
	}

	/**
	 * Returns true if the requirements not fulfilled
	 *
	 * @param ?OptionsInterface $thing
	 * @param boolean           $exists
	 * @param string            $language
	 *
	 * @return boolean
	 */
	public function is_requirements_not_fulfilled( $thing, $exists, $language ) {
		if ( is_null( $thing ) ) {
			return $exists;
		}

		return Options::class !== get_class( $thing ) && ! $thing->has_value( $language ) && $exists;
	}
}
