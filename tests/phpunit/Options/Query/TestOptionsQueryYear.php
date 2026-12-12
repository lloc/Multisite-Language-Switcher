<?php declare( strict_types=1 );

namespace lloc\MslsTests\Options\Query;

use Brain\Monkey\Functions;
use lloc\Msls\Db\SqlCacher;
use lloc\Msls\Options\Query\Year;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

use function Brain\Monkey\Functions;

final class TestOptionsQueryYear extends MslsUnitTestCase {

	private function OptionsQueryYearFactory( int $year ): Year {
		Functions\expect( 'get_option' )->once()->andReturn( array() );
		Functions\expect( 'get_query_var' )->once()->andReturn( $year );

		$sql_cacher = \Mockery::mock( SqlCacher::class );
		$sql_cacher->shouldReceive( 'prepare' )->andReturn( 'SQL Query String' );
		$sql_cacher->shouldReceive( 'get_var' )->andReturn( random_int( 1, 10 ) );

		return new Year( $sql_cacher );
	}

	public static function dateProvider(): iterable {
		yield 'queried date' => array( 1998, true );
		yield 'no date' => array( 0, false );
	}

	#[Test]
	#[DataProvider( 'dateProvider' )]
	public function has_value_depends_on_the_queried_date( int $year, bool $expected ): void {
		$this->assertSame( $expected, $this->OptionsQueryYearFactory( $year )->has_value( 'de_DE' ) );
	}

	#[Test]
	public function current_link_is_the_year_link(): void {
		Functions\expect( 'get_year_link' )->once()->andReturn( 'https://msls.co/queried-year' );

		$test = $this->OptionsQueryYearFactory( 2015 );

		$this->assertEquals( 'https://msls.co/queried-year', $test->get_current_link() );
	}
}
