<?php declare( strict_types=1 );

namespace lloc\Msls\Options\Query;

use lloc\Msls\Db\SqlCacher;
use lloc\Msls\Db\Query\MonthPostsCounterQuery;

/**
 * OptionsQueryMonth
 *
 * @package Msls
 */
class Month extends Query {

	/**
	 * @var int
	 */
	protected int $year;

	/**
	 * @var int
	 */
	protected int $monthnum;

	public function __construct( SqlCacher $sql_cache ) {
		parent::__construct( $sql_cache );

		$params = self::get_params();

		$this->year     = $params['year'];
		$this->monthnum = $params['monthnum'];
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_params(): array {
		return array(
			'year'     => get_query_var( 'year' ),
			'monthnum' => get_query_var( 'monthnum' ),
		);
	}

	/**
	 * @return int
	 */
	protected function count_posts(): int {
		return ( new MonthPostsCounterQuery( $this->sql_cache ) )( $this->year, $this->monthnum );
	}

	/**
	 * Get current link
	 *
	 * @return string
	 */
	public function get_current_link(): string {
		return get_month_link( $this->year, $this->monthnum );
	}
}
