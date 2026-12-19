<?php declare( strict_types=1 );

namespace lloc\Msls\Db\Query;

/**
 * Cleans up options
 *
 * @package Msls
 */
class CleanupOptionsQuery extends AbstractQuery {

	public function __invoke(): bool {
		$sql = $this->sql_cache->prepare(
			"DELETE FROM {$this->sql_cache->options} WHERE option_name LIKE %s",
			$this->sql_cache->esc_like( 'msls_' ) . '%'
		);

		return (bool) $this->sql_cache->query( $sql );
	}
}
