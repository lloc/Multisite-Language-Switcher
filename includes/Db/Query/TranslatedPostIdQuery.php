<?php declare( strict_types=1 );

namespace lloc\Msls\Db\Query;

/**
 * Gets the posts_ids of posts that have been translated to a specific language
 *
 * @package Msls
 */
class TranslatedPostIdQuery extends AbstractQuery {

	/**
	 * @param string $language
	 *
	 * @return int[]
	 */
	public function __invoke( string $language ): array {
		if ( empty( $language ) ) {
			return array();
		}

		$query = $this->sql_cache->prepare(
			"SELECT option_name FROM {$this->sql_cache->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s AND option_value LIKE %s",
			$this->sql_cache->esc_like( 'msls_' ) . '%',
			$this->sql_cache->esc_like( 'msls_term_' ) . '%',
			'%' . $this->sql_cache->esc_like( '"' . $language . '"' ) . '%'
		);

		$post_ids = array();
		foreach ( $this->sql_cache->get_results( $query ) as $post ) {
			$post_ids[] = intval( substr( $post->option_name, 5 ) );
		}

		return $post_ids;
	}
}
