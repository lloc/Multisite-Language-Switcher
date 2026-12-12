<?php declare( strict_types=1 );

namespace lloc\Msls\Options\Query;

use lloc\Msls\Db\SqlCacher;
use lloc\Msls\Db\Query\YearPostsCounterQuery;

/**
 * OptionsQueryYear
 *
 * @package Msls
 */
class Year extends Query {

	/**
	 * The year for which the posts count is queried.
	 *
	 * @var int
	 */
	protected int $year;

	/**
	 * Constructor.
	 *
	 * @param SqlCacher $sql_cache The SQL Cacher instance.
	 */
	public function __construct( SqlCacher $sql_cache ) {
		parent::__construct( $sql_cache );

		$this->year = self::get_params()['year'];
	}

	/**
	 * Get the parameters for this query.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_params(): array {
		return array(
			'year' => get_query_var( 'year' ),
		);
	}

	/**
	 * @return int
	 */
	protected function count_posts(): int {
		return ( new YearPostsCounterQuery( $this->sql_cache ) )( $this->year );
	}

	/**
	 * Get current link
	 *
	 * @return string
	 */
	public function get_current_link(): string {
		return get_year_link( $this->year );
	}
}
