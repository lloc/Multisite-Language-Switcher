<?php declare( strict_types=1 );

namespace lloc\MslsTests\Frontend\Map;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use lloc\Msls\Frontend\Map\HrefLang;
use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

final class TestHrefLang extends MslsUnitTestCase {

	private function HrefLangFactory(): HrefLang {
		$map = array(
			'de_DE'        => 'de',
			'de_DE_formal' => 'de',
			'fr_FR'        => 'fr',
			'es_ES'        => 'es',
			'cat'          => 'cat',
			'en_US'        => 'en',
			'en_GB'        => 'en',
		);

		foreach ( $map as $locale => $alpha2 ) {
			$blog = \Mockery::mock( Blog::class );
			$blog->shouldReceive( 'get_alpha2' )->andReturn( $alpha2 );
			$blog->shouldReceive( 'get_language' )->andReturn( $locale );

			$blogs[] = $blog;
		}

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_objects' )->andReturn( $blogs );

		return new HrefLang( $collection );
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function hreflangProvider(): iterable {
		yield 'shared language keeps the region' => array( 'de_DE', 'de-DE' );
		yield 'formal variant keeps the region' => array( 'de_DE_formal', 'de-DE' );
		yield 'single French blog' => array( 'fr_FR', 'fr' );
		yield 'single Spanish blog' => array( 'es_ES', 'es' );
		yield 'locale without region' => array( 'cat', 'cat' );
		yield 'British English' => array( 'en_GB', 'en-GB' );
		yield 'American English' => array( 'en_US', 'en-US' );
	}

	#[Test]
	#[DataProvider( 'hreflangProvider' )]
	public function get_adds_the_region_only_for_languages_used_twice( string $locale, string $expected ): void {
		$test = $this->HrefLangFactory();

		$this->assertSame( $expected, $test->get( $locale ) );
	}

	#[Test]
	public function get_with_filter_gives_the_filtered_value(): void {
		Functions\when( 'has_filter' )->justReturn( true );
		Filters\expectApplied( 'msls_head_hreflang' )->once()->with( 'en_US' )->andReturn( 'en-US' );

		$test = $this->HrefLangFactory();

		$this->assertSame( 'en-US', $test->get( 'en_US' ) );
	}
}
