<?php declare( strict_types=1 );

namespace lloc\MslsTests\Query;

use lloc\Msls\Db\SqlCacher;
use lloc\Msls\Db\Query\TranslatedPostIdQuery;
use lloc\MslsTests\MslsUnitTestCase;

final class TestTranslatedPostsQuery extends MslsUnitTestCase {

	public function test_invoke_empty_string(): void {
		$sql_cache = \Mockery::mock( SqlCacher::class );

		$this->assertEquals( array(), ( new TranslatedPostIdQuery( $sql_cache ) )( '' ) );
	}

	public function test_invoke_with_string(): void {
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

		$this->assertEquals( array( '123', '42', '17' ), ( new TranslatedPostIdQuery( $sql_cache ) )( 'de_DE' ) );
	}
}
