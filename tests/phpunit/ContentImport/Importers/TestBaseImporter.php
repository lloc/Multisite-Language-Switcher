<?php

namespace lloc\MslsTests\ContentImport\Importers;

use lloc\Msls\ContentImport\ImportCoordinates;
use lloc\Msls\ContentImport\Importers\BaseImporter;
use lloc\Msls\ContentImport\ImportLogger;
use lloc\Msls\ContentImport\Relations;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TestBaseImporter extends MslsUnitTestCase {

	private function baseImporter(): BaseImporter {
		$import_coordinates = \Mockery::mock( ImportCoordinates::class );

		return new BaseImporter( $import_coordinates );
	}

	#[Test]
	public function import_returns_the_data_unchanged(): void {
		$test = $this->baseImporter();

		$this->assertEquals( array(), $test->import( array() ) );
	}

	#[Test]
	public function set_import_coordinates_accepts_coordinates(): void {
		$import_coordinates = \Mockery::mock( ImportCoordinates::class );

		$this->expectNotToPerformAssertions();

		$test = $this->baseImporter();

		$test->set_import_coordinates( $import_coordinates );
	}

	#[Test]
	public function get_logger_gives_an_import_logger(): void {
		$test = $this->baseImporter();

		$this->assertInstanceOf( ImportLogger::class, $test->get_logger() );
	}
	#[Test]
	public function get_relations_gives_relations(): void {
		$test = $this->baseImporter();

		$this->assertInstanceOf( Relations::class, $test->get_relations() );
	}

	#[Test]
	public function info_gives_an_object(): void {
		$test = $this->baseImporter();

		$this->assertInstanceOf( \stdClass::class, $test->info() );
	}
}
