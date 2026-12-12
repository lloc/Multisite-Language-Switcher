<?php declare( strict_types=1 );

namespace lloc\MslsTests\Db\Query;

use lloc\Msls\Db\Query\DatePostsCounterQuery;
use lloc\Msls\Db\Query\MonthPostsCounterQuery;
use lloc\Msls\Db\Query\YearPostsCounterQuery;
use lloc\Msls\Db\SqlCacher;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestPostsCounterQueries extends MslsUnitTestCase {

	/**
	 * @return iterable<string, array{class-string, int[], string, string}>
	 */
	public static function dateRanges(): iterable {
		yield 'day' => array( DatePostsCounterQuery::class, array( 2026, 12, 12 ), '2026-12-12 00:00:00', '2026-12-13 00:00:00' );
		yield 'last day of the year' => array( DatePostsCounterQuery::class, array( 2026, 12, 31 ), '2026-12-31 00:00:00', '2027-01-01 00:00:00' );
		yield 'leap day' => array( DatePostsCounterQuery::class, array( 2028, 2, 29 ), '2028-02-29 00:00:00', '2028-03-01 00:00:00' );
		yield 'month' => array( MonthPostsCounterQuery::class, array( 2028, 2 ), '2028-02-01 00:00:00', '2028-03-01 00:00:00' );
		yield 'december' => array( MonthPostsCounterQuery::class, array( 2026, 12 ), '2026-12-01 00:00:00', '2027-01-01 00:00:00' );
		yield 'year' => array( YearPostsCounterQuery::class, array( 2026 ), '2026-01-01 00:00:00', '2027-01-01 00:00:00' );
	}

	/**
	 * @param class-string $query_class
	 * @param int[]        $args
	 */
	#[Test]
	#[DataProvider( 'dateRanges' )]
	public function counter_counts_published_posts_in_the_date_range( string $query_class, array $args, string $from, string $to ): void {
		$sql_cache = \Mockery::mock( SqlCacher::class );
		$sql_cache->shouldReceive( 'prepare' )
			->once()
			->with( \Mockery::pattern( "/post_type = 'post' AND post_status = 'publish' AND post_date >= %s AND post_date < %s/" ), $from, $to )
			->andReturn( 'SQL' );
		$sql_cache->shouldReceive( 'get_var' )->once()->with( 'SQL' )->andReturn( '3' );

		$this->assertSame( 3, ( new $query_class( $sql_cache ) )( ...$args ) );
	}
}
