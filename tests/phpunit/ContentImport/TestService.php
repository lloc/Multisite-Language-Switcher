<?php

namespace lloc\MslsTests\ContentImport;

use lloc\Msls\ContentImport\Service;
use lloc\Msls\Options\Options;
use lloc\MslsTests\MslsUnitTestCase;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestService extends MslsUnitTestCase {

	/**
	 * @return iterable<string, array{bool}>
	 */
	public static function contentImportStates(): iterable {
		yield 'content import off' => array( false );
		yield 'content import on' => array( true );
	}

	#[Test]
	#[DataProvider( 'contentImportStates' )]
	public function register_follows_the_content_import_option( bool $active ): void {
		$options = \Mockery::mock( Options::class );

		$options->activate_content_import = $active;

		Functions\expect( 'msls_options' )->once()->andReturn( $options );

		$this->assertSame( $active, ( new Service() )->register() );
	}
}
