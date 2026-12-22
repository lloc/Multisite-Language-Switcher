<?php declare( strict_types=1 );

namespace lloc\Msls\Options\Query;

use lloc\Msls\Db\SqlCacher;
use lloc\Msls\Db\Query\DatePostsCounterQuery;

/**
 * OptionsQueryDay
 *
 * @package Msls
 */
class Day extends Query {

	/**
	 * @var int
	 */
	protected int $year;

	/**
	 * @var int
	 */
	protected int $monthnum;

	/**
	 * @var int
	 */
	protected int $day;

	public function __construct( SqlCacher $sql_cache ) {
		parent::__construct( $sql_cache );

		$params = self::get_params();

		$this->year     = $params['year'];
		$this->monthnum = $params['monthnum'];
		$this->day      = $params['day'];
	}

	public static function get_params(): array {
		return array(
			'year'     => get_query_var( 'year' ),
			'monthnum' => get_query_var( 'monthnum' ),
			'day'      => get_query_var( 'day' ),
		);
	}

	/**
	 * @return int
	 */
	protected function count_posts(): int {
		return ( new DatePostsCounterQuery( $this->sql_cache ) )( $this->year, $this->monthnum, $this->day );
	}

	/**
	 * Get current link
	 *
	 * @return string
	 */
	public function get_current_link(): string {
		return get_day_link( $this->year, $this->monthnum, $this->day );
	}
}
