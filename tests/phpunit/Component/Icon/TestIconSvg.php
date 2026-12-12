<?php declare( strict_types=1 );

namespace lloc\MslsTests\Component\Icon;

use Brain\Monkey\Functions;
use lloc\Msls\Component\Icon\IconSvg;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

final class TestIconSvg extends MslsUnitTestCase {

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function localeProvider(): iterable {
		yield 'country from locale' => array( 'cs_CZ', 'flag-icon-cz' );
		yield 'esperanto' => array( 'eo', 'flag-icon-eu' );
		yield 'catalan' => array( 'ca', 'flag-icon-es-ca' );
		yield 'unknown locale' => array( 'pinko', 'flag-icon-ko' );
	}

	#[Test]
	#[DataProvider( 'localeProvider' )]
	public function get_maps_the_locale_to_its_flag( string $locale, string $expected ): void {
		Functions\when( 'plugin_dir_path' )->justReturn( dirname( __DIR__, 4 ) . '/' );

		$obj = new IconSvg();

		$this->assertSame( $expected, $obj->get( $locale ) );
	}
}
