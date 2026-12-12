<?php declare( strict_types=1 );

namespace lloc\Msls\Options\Query;

use lloc\Msls\Db\SqlCacher;
use lloc\Msls\Options\Options;

/**
 * OptionsQuery
 *
 * @package Msls
 */
class Query extends Options {

	/**
	 * Rewrite with front
	 *
	 * @var bool
	 */
	public ?bool $with_front = true;

	/**
	 * @var SqlCacher
	 */
	protected SqlCacher $sql_cache;

	public function __construct( SqlCacher $sql_cache ) {
		parent::__construct();

		$this->sql_cache = $sql_cache;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_params(): array {
		return array();
	}

	/**
	 * Factory method
	 *
	 * @param int $id This parameter is unused here.
	 *
	 * @return ?Query
	 */
	public static function create( $id = 0 ): ?Query {
		if ( is_day() ) {
			$query_class = Day::class;
		} elseif ( is_month() ) {
			$query_class = Month::class;
		} elseif ( is_year() ) {
			$query_class = Year::class;
		} elseif ( is_author() ) {
			$query_class = Author::class;
		} elseif ( is_post_type_archive() ) {
			$query_class = PostType::class;
		}

		if ( ! isset( $query_class ) ) {
			return null;
		}

		$sql_cache = SqlCacher::create( $query_class, $query_class::get_params() );

		return new $query_class( $sql_cache );
	}

	/**
	 * Check if the array has a non-empty item which has $language as a key
	 *
	 * @param string $language
	 *
	 * @return bool
	 */
	public function has_value( string $language ): bool {
		if ( ! isset( $this->arr[ $language ] ) ) {
			$this->arr[ $language ] = $this->count_posts();
		}

		return (bool) $this->arr[ $language ];
	}

	/**
	 * Number of posts of the queried archive
	 *
	 * @return int
	 */
	protected function count_posts(): int {
		return 0;
	}

	public function get_permalink( string $language ): string {
		return $this->get_translation_permalink( $language );
	}

	/**
	 * Get postlink
	 *
	 * @param string $language
	 *
	 * @return string
	 */
	public function get_postlink( $language ) {
		if ( $this->has_value( $language ) ) {
			$post_link = $this->get_current_link();
			if ( ! empty( $post_link ) ) {
				$post_link = apply_filters_deprecated( 'check_url', array( $post_link, $this ), '2.7.1', Options::MSLS_GET_POSTLINK_HOOK );

				return apply_filters( Options::MSLS_GET_POSTLINK_HOOK, $post_link, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant value is already prefixed with "msls_".
			}
		}

		return '';
	}

	/**
	 * Gets the number of pages this blog has for the current request
	 *
	 * @param string $language
	 * @param string $context
	 *
	 * @return int
	 */
	public function get_max_pages( string $language, string $context = self::PAGINATION_ARCHIVE ): int {
		if ( self::PAGINATION_ARCHIVE !== $context || ! $this->has_value( $language ) ) {
			return 0;
		}

		return self::posts_to_pages( (int) $this->__get( $language ) );
	}
}
