<?php

namespace lloc\MslsTests\ContentImport\Importers;

use lloc\Msls\ContentImport\ImportCoordinates;
use lloc\Msls\ContentImport\Importers\BaseImporter;
use lloc\Msls\ContentImport\Importers\ImportersBaseFactory;
use lloc\Msls\ContentImport\Importers\PostMeta\Duplicating;
use lloc\Msls\ContentImport\Importers\PostMetaImporters;
use lloc\MslsTests\MslsUnitTestCase;
use Mockery\Mock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TestImportersBaseFactory extends MslsUnitTestCase {

	#[Test]
	public function make_on_the_base_factory_throws(): void {
		$coordinates = \Mockery::mock( ImportCoordinates::class );
		$coordinates->shouldReceive( 'get_importer_for' )->andReturn( 'post-fields' );

		$test = \Mockery::mock( ImportersBaseFactory::class )->makePartial();

		$this->expectException( \RuntimeException::class );

		$test->make( $coordinates );
	}

	/**
	 * @return iterable<string, array{?string, class-string}>
	 */
	public static function importerSelections(): iterable {
		yield 'no selection uses the first importer' => array( null, Duplicating::class );
		yield 'known slug' => array( 'duplicating', Duplicating::class );
		yield 'unknown slug' => array( 'unknown', BaseImporter::class );
	}

	#[Test]
	#[DataProvider( 'importerSelections' )]
	public function make_returns_the_importer_for_the_selection( ?string $selection, string $expected ): void {
		$coordinates = \Mockery::mock( ImportCoordinates::class );
		$coordinates->shouldReceive( 'get_importer_for' )->andReturn( $selection );

		$this->assertInstanceOf( $expected, PostMetaImporters::instance()->make( $coordinates ) );
	}

	#[Test]
	public function details_gives_a_description(): void {
		$test = \Mockery::mock( ImportersBaseFactory::class )->makePartial();

		$this->assertNotEmpty( $test->details() );
	}
}
