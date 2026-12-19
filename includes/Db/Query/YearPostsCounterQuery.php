<?php declare( strict_types=1 );

namespace lloc\Msls\Db\Query;

class YearPostsCounterQuery extends AbstractQuery {

	public function __invoke( int $year ): int {

		if ( $year <= 0 ) {
			return 0;
		}

		return $this->count_posts_between( ( new \DateTimeImmutable() )->setDate( $year, 1, 1 ), '+1 year' );
	}
}
