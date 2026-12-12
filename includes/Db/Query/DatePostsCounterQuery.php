<?php declare( strict_types=1 );

namespace lloc\Msls\Db\Query;

/**
 * Gets the number of published posts by a date
 *
 * @package Msls
 */
class DatePostsCounterQuery extends AbstractQuery {

	public function __invoke( int $year, int $monthnum, int $day ): int {
		if ( $year <= 0 || $monthnum <= 0 || $day <= 0 ) {
			return 0;
		}

		return $this->count_posts_between( ( new \DateTimeImmutable() )->setDate( $year, $monthnum, $day ), '+1 day' );
	}
}
