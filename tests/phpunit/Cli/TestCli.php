<?php declare( strict_types=1 );

namespace lloc\MslsTests\Cli;

use Brain\Monkey\Functions;
use lloc\Msls\Cli\Cli;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestCli extends MslsUnitTestCase {

	public static function blogLookups(): iterable {
		yield 'blog found' => array( (object) array( 'userblog_id' => 1 ), 'Blog ID 1 has locale de_DE!' );
		yield 'no blog' => array( null, 'No blog with locale de_DE found!' );
	}

	#[Test]
	#[DataProvider( 'blogLookups' )]
	public function blog_reports_the_blog_of_the_locale( ?object $blog, string $expected ): void {
		Functions\expect( 'msls_blog' )->once()->with( 'de_DE' )->andReturn( $blog );

		$this->expectOutputString( $expected );

		( new Cli() )->blog( array( 'de_DE' ), array() );
	}
}
