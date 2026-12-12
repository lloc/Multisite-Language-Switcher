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

		$date = ( new \DateTimeImmutable() )->setDate( $year, $monthnum, 1 )->setTime( 0, 0 );

		$query = $this->sql_cache->prepare(
			"SELECT count(ID) FROM {$this->sql_cache->posts} WHERE post_type = 'post' AND post_status = 'publish' AND post_date >= %s AND post_date < %s",
			$date->format( 'Y-m-d H:i:s' ),
			$date->modify( '+1 month' )->format( 'Y-m-d H:i:s' )
		);

		return (int) $this->sql_cache->get_var( $query );
	}
}
