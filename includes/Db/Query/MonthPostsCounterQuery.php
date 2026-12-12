<?php declare( strict_types=1 );

namespace lloc\Msls\Db\Query;

/**
 * Gets the number of published posts by a month
 *
 * @package Msls
 */
class MonthPostsCounterQuery extends AbstractQuery {

	public function __invoke( int $year, int $monthnum ): int {
		if ( $year <= 0 || $monthnum <= 0 ) {
			return 0;
		}

		return $this->count_posts_between( ( new \DateTimeImmutable() )->setDate( $year, $monthnum, 1 ), '+1 month' );
	}
}
