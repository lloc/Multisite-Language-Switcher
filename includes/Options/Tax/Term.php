<?php declare( strict_types=1 );

namespace lloc\Msls\Options\Tax;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use lloc\Msls\Options\Options;

/**
 * OptionsTaxTerm
 *
 * @package Msls
 */
class Term extends Tax implements OptionsTaxInterface {

	const BASE_OPTION = 'tag_base';

	const BASE_DEFINED = 'tag';

	/**
	 * Rewrite with front
	 *
	 * @var bool
	 */
	public ?bool $with_front = true;

	/**
	 * @var array<class-string, bool>
	 */
	private static array $rewrite_handled = array();

	public function handle_rewrite(): OptionsTaxInterface {
		if ( ! isset( self::$rewrite_handled[ static::class ] ) ) {
			add_filter( Options::MSLS_GET_POSTLINK_HOOK, array( $this, 'check_base' ), 9, 2 );
			self::$rewrite_handled[ static::class ] = true;
		}

		return $this;
	}

	/**
	 * Check and correct URL
	 *
	 * @param mixed $url
	 * @param Term  $options
	 *
	 * @return string
	 */
	public function check_base( $url, $options ) {
		if ( ! is_string( $url ) || empty( $url ) ) {
			return $url;
		}

		$tax_query    = $options->get_tax_query();
		$base_defined = self::get_base_defined( $tax_query );
		$base_option  = self::get_base_option();

		if ( $base_defined !== $base_option ) {
			$search  = '/' . $base_defined . '/';
			$replace = '/' . $base_option . '/';
			$url     = str_replace( $search, $replace, $url );
		}

		return $url;
	}

	protected static function get_base_defined( string $tax_query ): string {
		global $wp_rewrite;

		$permastruct = $wp_rewrite->get_extra_permastruct( $tax_query );
		if ( $permastruct ) {
			$permastruct = explode( '/', $permastruct );
			end( $permastruct );
			$permastruct = prev( $permastruct );
			if ( false !== $permastruct ) {
				return $permastruct;
			}
		}

		return static::BASE_DEFINED;
	}

	public static function get_base_option(): string {
		return get_option( static::BASE_OPTION, static::BASE_DEFINED );
	}
}
