<?php declare( strict_types=1 );

namespace lloc\Msls\Db\Query;

use lloc\Msls\Db\SqlCacher;

/**
 * AbstractQuery
 *
 * @package Msls
 */
abstract class AbstractQuery {

	/**
	 * The SQL Cacher instance.
	 *
	 * @var SqlCacher
	 */
	protected SqlCacher $sql_cache;

	/**
	 * Constructor.
	 *
	 * @param SqlCacher $sql_cache The SQL Cacher instance.
	 */
	public function __construct( SqlCacher $sql_cache ) {
		$this->sql_cache = $sql_cache;
	}

	/**
	 * Counts the published posts from midnight of $from up to $from plus $step
	 *
	 * @param \DateTimeImmutable $from
	 * @param string             $step
	 *
	 * @return int
	 */
	protected function count_posts_between( \DateTimeImmutable $from, string $step ): int {
		$from  = $from->setTime( 0, 0 );
		$query = $this->sql_cache->prepare(
			"SELECT count(ID) FROM {$this->sql_cache->posts} WHERE post_type = 'post' AND post_status = 'publish' AND post_date >= %s AND post_date < %s",
			$from->format( 'Y-m-d H:i:s' ),
			$from->modify( $step )->format( 'Y-m-d H:i:s' )
		);

		return (int) $this->sql_cache->get_var( $query );
	}
}
