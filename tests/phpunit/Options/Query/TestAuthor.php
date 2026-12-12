<?php declare( strict_types=1 );

namespace lloc\MslsTests\Options\Query;

use Brain\Monkey\Functions;
use lloc\Msls\Db\SqlCacher;
use lloc\Msls\Options\Query\Author;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

use function Brain\Monkey\Functions;

final class TestAuthor extends MslsUnitTestCase {

	private function OptionsQueryAuthorFactory( int $author_id ): Author {
		Functions\expect( 'get_option' )->once()->andReturn( array() );
		Functions\expect( 'get_queried_object_id' )->once()->andReturn( $author_id );

		$sql_cacher = \Mockery::mock( SqlCacher::class );
		$sql_cacher->shouldReceive( 'prepare' )->andReturn( 'SQL Query String' );
		$sql_cacher->shouldReceive( 'get_var' )->andReturn( random_int( 1, 10 ) );

		return new Author( $sql_cacher );
	}

	public static function authorProvider(): iterable {
		yield 'queried author' => array( 17, true );
		yield 'no author' => array( 0, false );
	}

	#[Test]
	#[DataProvider( 'authorProvider' )]
	public function has_value_depends_on_the_queried_author( int $author_id, bool $expected ): void {
		$this->assertSame( $expected, $this->OptionsQueryAuthorFactory( $author_id )->has_value( 'de_DE' ) );
	}

	#[Test]
	public function get_max_pages_divides_the_counted_posts_by_the_page_size(): void {
		Functions\expect( 'get_option' )->once()->andReturn( array() );
		Functions\expect( 'get_queried_object_id' )->once()->andReturn( 17 );

		$sql_cacher = \Mockery::mock( SqlCacher::class );
		$sql_cacher->shouldReceive( 'prepare' )->andReturn( 'SQL Query String' );
		$sql_cacher->shouldReceive( 'get_var' )->andReturn( 25 );

		$test = new Author( $sql_cacher );

		Functions\expect( 'get_option' )->once()->with( 'posts_per_page', 10 )->andReturn( 10 );

		$this->assertEquals( 3, $test->get_max_pages( 'de_DE', Author::PAGINATION_ARCHIVE ) );
	}

	public static function noPagesProvider(): iterable {
		yield 'archive without posts' => array( 0, Author::PAGINATION_ARCHIVE );
		yield 'post split by nextpage' => array( 17, Author::PAGINATION_SINGLE );
	}

	#[Test]
	#[DataProvider( 'noPagesProvider' )]
	public function get_max_pages_without_archive_pages_gives_zero( int $author_id, string $pagination ): void {
		$this->assertSame( 0, $this->OptionsQueryAuthorFactory( $author_id )->get_max_pages( 'de_DE', $pagination ) );
	}

	#[Test]
	public function current_link_is_the_author_posts_url(): void {
		Functions\expect( 'get_author_posts_url' )->once()->andReturn( 'https://msls.co/queried-author' );

		$this->assertEquals( 'https://msls.co/queried-author', $this->OptionsQueryAuthorFactory( 42 )->get_current_link() );
	}
}
