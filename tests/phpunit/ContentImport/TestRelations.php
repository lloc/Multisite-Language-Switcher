<?php

namespace lloc\MslsTests\ContentImport;

use lloc\Msls\ContentImport\ImportCoordinates;
use lloc\Msls\ContentImport\Relations;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;

final class TestRelations extends MslsUnitTestCase {

	#[Test]
	public function get_data_gives_an_array(): void {
		$coordinates = \Mockery::mock( ImportCoordinates::class );
		$test        = new Relations( $coordinates );

		$this->assertIsArray( $test->get_data() );
	}

	#[Test]
	public function create_restores_the_current_blog(): void {
		$this->track_blog_switches();

		$coordinates                 = \Mockery::mock( ImportCoordinates::class );
		$coordinates->source_blog_id = 1;
		$coordinates->dest_blog_id   = 2;

		( new Relations( $coordinates ) )->create();

		$this->assert_blog_switches_balanced();
	}
}
