<?php declare( strict_types=1 );

namespace lloc\MslsTests\Component\Icon;

use Brain\Monkey\Functions;
use lloc\Msls\Component\Icon\IconPng;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

final class TestIconPng extends MslsUnitTestCase {

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function localeProvider(): iterable {
		yield 'country from locale' => array( 'cs_CZ', 'cz.png' );
		yield 'esperanto' => array( 'eo', 'europeanunion.png' );
		yield 'catalan' => array( 'ca', 'catalonia.png' );
		yield 'unknown locale' => array( 'pinko', 'ko.png' );
	}

	#[Test]
	#[DataProvider( 'localeProvider' )]
	public function get_maps_the_locale_to_its_flag( string $locale, string $expected ): void {
		Functions\when( 'plugin_dir_path' )->justReturn( dirname( __DIR__, 4 ) . '/' );

		$obj = new IconPng();

		$this->assertSame( $expected, $obj->get( $locale ) );
	}
}
