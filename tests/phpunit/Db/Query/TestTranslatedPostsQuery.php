<?php declare( strict_types=1 );

namespace lloc\MslsTests\Query;

use lloc\Msls\Db\SqlCacher;
use lloc\Msls\Db\Query\TranslatedPostIdQuery;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TestTranslatedPostsQuery extends MslsUnitTestCase {

	#[Test]
	public function invoke_without_language_gives_empty_array(): void {
		$sql_cache = \Mockery::mock( SqlCacher::class );

		$this->assertSame( array(), ( new TranslatedPostIdQuery( $sql_cache ) )( '' ) );
	}

	#[Test]
	public function invoke_gives_the_post_ids_linked_to_the_language(): void {
		$result = array(
			(object) array(
				'option_id'   => 1,
				'option_name' => 'msls_123',
			),
			(object) array(
				'option_id'   => 2,
				'option_name' => 'msls_42',
			),
			(object) array(
				'option_id'   => 3,
				'option_name' => 'msls_17',
			),
		);

		$sql_cache = \Mockery::mock( SqlCacher::class );
		$sql_cache->shouldReceive( 'esc_like' )->andReturnArg( 0 );
		$sql_cache->shouldReceive( 'prepare' )->once()->with( \Mockery::any(), 'msls_%', 'msls_term_%', '%"de_DE"%' );
		$sql_cache->shouldReceive( 'get_results' )->once()->andReturn( $result );

		$this->assertSame( array( 123, 42, 17 ), ( new TranslatedPostIdQuery( $sql_cache ) )( 'de_DE' ) );
	}
}
