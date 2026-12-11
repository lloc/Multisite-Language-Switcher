<?php

namespace lloc\MslsTests\ContentImport;

use Brain\Monkey\Actions;
use lloc\Msls\Admin\Main;
use lloc\Msls\ContentImport\ContentImporter;
use lloc\Msls\ContentImport\ImportLogger;
use lloc\Msls\ContentImport\Relations;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TestContentImporter extends MslsUnitTestCase {

	private function contentImporter(): ContentImporter {
		$main = \Mockery::mock( Main::class );
		$main->shouldReceive( 'verify_nonce' )->andReturnTrue();

		return new ContentImporter( $main );
	}

	#[Test]
	public function get_logger_gives_the_logger_set_before(): void {
		$test = $this->contentImporter();

		$test->set_logger( \Mockery::mock( ImportLogger::class ) );

		$this->assertInstanceOf( ImportLogger::class, $test->get_logger() );
	}

	#[Test]
	public function get_relations_gives_the_relations_set_before(): void {
		$test = $this->contentImporter();

		$test->set_relations( \Mockery::mock( Relations::class ) );

		$this->assertInstanceOf( Relations::class, $test->get_relations() );
	}

	#[Test]
	public function handle_import_without_request_returns_empty_data(): void {
		$test = $this->contentImporter();

		$this->assertEquals( array(), $test->handle_import() );
	}

	#[Test]
	public function parse_sources_without_request_gives_null(): void {
		$test = $this->contentImporter();

		$this->assertNull( $test->parse_sources() );
	}

	#[Test]
	public function handle_false_suspends_main_save(): void {
		$this->expectNotToPerformAssertions();

		Actions\expectAdded( 'msls_main_save' )->once();

		$this->contentImporter()->handle( false );
	}

	#[Test]
	public function handle_true_resumes_main_save(): void {
		$this->expectNotToPerformAssertions();

		Actions\expectRemoved( 'msls_main_save' )->once();

		$this->contentImporter()->handle( true );
	}
}
