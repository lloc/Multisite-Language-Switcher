<?php declare( strict_types=1 );

namespace lloc\Msls\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use lloc\Msls\Options\Options;

class ContentFilter {

	/**
	 * The options instance.
	 *
	 * @var Options
	 */
	protected Options $options;

	public function __construct( Options $options ) {
		$this->options = $options;
	}

	public static function init(): void {
		$options = msls_options();
		$obj     = new self( $options );

		add_filter( 'the_content', array( $obj, 'content_filter' ), $options->get_content_priority() );
	}

	/**
	 * Adds the translation hint above or below the content
	 *
	 * @param string $content
	 *
	 * @return string
	 */
	public function content_filter( string $content ) {
		if ( is_front_page() || ! is_singular() || ! $this->options->is_content_filter() || ! $this->is_main_content() ) {
			return $content;
		}

		$hint = $this->filter_string();

		return Options::CONTENT_POSITION_BEFORE === $this->options->get_content_position() ? $hint . $content : $content . $hint;
	}

	/**
	 * Checks if `the_content` runs for the content of the requested post
	 *
	 * Generated excerpts run through `the_content` as well, and so do other
	 * posts on the page, for example in a Query Loop. The hint links to the
	 * translations of the requested post, so it does not belong there.
	 *
	 * @return bool
	 */
	protected function is_main_content(): bool {
		if ( doing_filter( 'get_the_excerpt' ) ) {
			return false;
		}

		$post_id = (int) get_the_ID();

		return 0 === $post_id || get_queried_object_id() === $post_id;
	}

	/**
	 * Create filter-string for msls_content_filter()
	 *
	 * @param string $pref
	 * @param string $post
	 *
	 * @return string
	 */
	public function filter_string( $pref = '<p id="msls">', $post = '</p>' ) {
		$links_arr = Output::create()->get( 1, true, true );
		$links_str = $this->format_available_languages( $links_arr );

		/* translators: %s: list of languages */
		$format = __( 'This post is also available in %s.', 'multisite-language-switcher' );

		if ( has_filter( 'msls_filter_string' ) ) {
			/**
			 * Overrides the string for the output of the translation hint
			 *
			 * @param string $output
			 * @param array $links
			 *
			 * @since 1.0
			 */
			$output = apply_filters( 'msls_filter_string', $format, $links_arr );
		} elseif ( $links_str ) {
			$output = sprintf( $format, $links_str );
		}

		return ! empty( $output ) ? $pref . $output . $post : '';
	}

	/**
	 * @param string[] $links
	 * @return string|null
	 */
	public function format_available_languages( array $links ): ?string {
		if ( empty( $links ) ) {
			return null;
		}

		if ( 1 === count( $links ) ) {
			return $links[0];
		}

		$last = array_pop( $links );

		/* translators: %1$s: list of languages separated by a comma, %2$s: last language */
		$format = __( '%1$s and %2$s', 'multisite-language-switcher' );

		return sprintf( $format, implode( ', ', $links ), $last );
	}
}
