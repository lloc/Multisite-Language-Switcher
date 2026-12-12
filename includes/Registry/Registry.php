<?php declare( strict_types=1 );

namespace lloc\Msls\Registry;

/**
 * Registry instead of singletons
 *
 * @package Msls
 */
class Registry {

	/**
	 * Generic container
	 *
	 * @var string[]
	 */
	private static $arr = array();

	/**
	 * @deprecated 3.2.0 The registry has only static methods.
	 *
	 * @return Registry
	 */
	public static function instance(): self {
		_deprecated_function( __METHOD__, '3.2.0' );

		return new self();
	}

	/**
	 * Get an object by key
	 *
	 * @param string $key
	 *
	 * @return mixed
	 */
	public static function get_object( $key ) {
		return self::$arr[ $key ] ?? null;
	}

	/**
	 * Set an object
	 *
	 * @param string $key
	 * @param mixed  $instance
	 */
	public static function set_object( string $key, $instance ): void {
		self::$arr[ $key ] = $instance;
	}

	/**
	 * Clear all registered objects (used by tests to prevent state leakage between cases).
	 */
	public static function clear(): void {
		self::$arr = array();
	}
}
