<?php declare( strict_types=1 );

namespace lloc\MslsTests\Frontend;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use lloc\Msls\Frontend\ContentFilter;
use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\Options\Options;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

final class TestContentFilter extends MslsUnitTestCase {

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'get_query_var' )->justReturn( 0 );
		Functions\when( 'get_the_ID' )->justReturn( 42 );
	}

	#[Test]
	public function init_adds_the_content_filter_with_the_priority_of_the_setting(): void {
		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_content_priority' )->once()->andReturn( 20 );

		Functions\expect( 'msls_options' )->once()->andReturn( $options );

		Filters\expectAdded( 'the_content' )->once()->with( \Mockery::type( 'array' ), 20 );

		$this->expectNotToPerformAssertions();
		ContentFilter::init();
	}

	/**
	 * The truth table of the three conditions that keep content_filter() from adding a hint.
	 *
	 * @return iterable<string, array{bool, bool, bool}>
	 */
	public static function contentFilterConditions(): iterable {
		yield 'front page, not singular, filter off' => array( true, false, false );
		yield 'nothing enabled' => array( false, false, false );
		yield 'singular, filter off' => array( false, true, false );
		yield 'filter on, not singular' => array( false, false, true );
		yield 'front page, singular, filter on' => array( true, true, true );
	}

	#[Test]
	#[DataProvider( 'contentFilterConditions' )]
	public function content_filter_outside_singular_posts_or_when_off_keeps_the_content( bool $is_front_page, bool $is_singular, bool $is_content_filter ) {
		Functions\when( 'is_front_page' )->justReturn( $is_front_page );
		Functions\when( 'is_singular' )->justReturn( $is_singular );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'is_content_filter' )->andReturn( $is_content_filter );

		$test = new ContentFilter( $options );

		$this->assertSame( 'Test', $test->content_filter( 'Test' ) );
	}

	#[Test]
	public function content_filter_without_translations_keeps_the_content(): void {
		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_filtered' )->once()->andReturn( array() );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'is_content_filter' )->andReturn( true );
		$options->shouldReceive( 'get_content_position' )->andReturn( 'after' );

		$post              = \Mockery::mock( 'WP_Post' );
		$post->post_status = 'publish';
		$post->post_type   = 'post';

		$post_object                        = \Mockery::mock( 'WP_Post_Type' );
		$post_object->rewrite['with_front'] = true;

		Functions\expect( 'is_front_page' )->once()->andReturn( false );
		Functions\expect( 'is_singular' )->once()->andReturn( true );
		Functions\expect( 'get_queried_object_id' )->once()->andReturn( 42 );
		Functions\expect( 'msls_options' )->once()->andReturn( $options );
		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );

		$test = new ContentFilter( $options );

		$content  = '<p>Test>/p>';
		$expected = '<p>Test>/p>';
		$this->assertSame( $expected, $test->content_filter( $content ) );
	}

	#[Test]
	public function content_filter_lists_all_translations(): void {
		$a = \Mockery::mock( Blog::class );
		$a->shouldReceive( 'get_language' )->once()->andReturn( 'it_IT' );
		$a->shouldReceive( 'get_description' )->once()->andReturn( 'Italiano' );

		$b = \Mockery::mock( Blog::class );
		$b->shouldReceive( 'get_language' )->once()->andReturn( 'de_DE' );
		$b->shouldReceive( 'get_description' )->once()->andReturn( 'Deutsch' );

		$c = \Mockery::mock( Blog::class );
		$c->shouldReceive( 'get_language' )->once()->andReturn( 'fr_FR' );
		$c->shouldReceive( 'get_description' )->once()->andReturn( 'Français' );

		$blogs = array( $a, $b, $c );
		$times = count( $blogs );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_filtered' )->once()->andReturn( $blogs );
		$collection->shouldReceive( 'is_current_blog' )->times( $times )->andReturn( false );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'is_content_filter' )->andReturn( true );
		$options->shouldReceive( 'get_content_position' )->andReturn( 'after' );
		$options->shouldReceive( 'get_flag_url' )->times( $times )->andReturn( 'https://msls.co/wp-content/plugins/msls/flags/de.png' );

		$post              = \Mockery::mock( 'WP_Post' );
		$post->post_status = 'publish';
		$post->post_type   = 'post';

		$post_object                        = \Mockery::mock( 'WP_Post_Type' );
		$post_object->rewrite['with_front'] = true;

		Functions\expect( 'msls_options' )->once()->andReturn( $options );
		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );

		Functions\expect( 'get_post_type_object' )->once()->andReturn( $post_object );
		Functions\expect( 'is_singular' )->once()->andReturn( true );
		Functions\expect( 'is_front_page' )->twice()->andReturn( false );
		Functions\expect( 'is_admin' )->once()->andReturn( false );
		Functions\expect( 'is_search' )->once()->andReturn( false );
		Functions\expect( 'is_404' )->once()->andReturn( false );
		Functions\expect( 'is_category' )->once()->andReturn( false );
		Functions\expect( 'is_tag' )->once()->andReturn( false );
		Functions\expect( 'is_tax' )->once()->andReturn( false );
		Functions\expect( 'is_date' )->once()->andReturn( false );
		Functions\expect( 'is_author' )->once()->andReturn( false );
		Functions\expect( 'is_post_type_archive' )->once()->andReturn( false );
		Functions\expect( 'get_queried_object_id' )->twice()->andReturn( 42 );
		Functions\expect( 'get_option' )->once()->andReturn(
			array(
				'de_DE' => 42,
				'it_IT' => 17,
				'fr_FR' => 23,
			)
		);
		Functions\expect( 'get_post' )->times( $times )->andReturn( $post );
		Functions\expect( 'get_permalink' )->times( $times )->andReturn( 'https://msls.co/de/testpage/' );
		Functions\expect( 'switch_to_blog' )->times( $times );
		Functions\expect( 'restore_current_blog' )->times( $times );

		$test = new ContentFilter( $options );

		$content  = '<p>Test>/p>';
		$expected = '<p>Test>/p><p id="msls">This post is also available in <a href="https://msls.co/de/testpage/" title="Italiano">Italiano</a>, <a href="https://msls.co/de/testpage/" title="Deutsch">Deutsch</a> and <a href="https://msls.co/de/testpage/" title="Français">Français</a>.</p>';
		$this->assertSame( $expected, $test->content_filter( $content ) );
	}

	public static function oneLinkTexts(): iterable {
		yield 'built-in text below' => array( false, 'after' );
		yield 'filtered text below' => array( true, 'after' );
		yield 'built-in text above' => array( false, 'before' );
		yield 'filtered text above' => array( true, 'before' );
	}

	#[Test]
	#[DataProvider( 'oneLinkTexts' )]
	public function content_filter_adds_the_hint_for_one_translation( bool $filtered, string $position ): void {
		$blog = \Mockery::mock( Blog::class );
		$blog->shouldReceive( 'get_language' )->once()->andReturn( 'de_DE' );
		$blog->shouldReceive( 'get_description' )->once()->andReturn( 'Deutsch' );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_filtered' )->once()->andReturn( array( $blog ) );
		$collection->shouldReceive( 'is_current_blog' )->once()->andReturn( false );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'is_content_filter' )->andReturn( true );
		$options->shouldReceive( 'get_content_position' )->andReturn( $position );
		$options->shouldReceive( 'get_flag_url' )->once()->andReturn( 'https://msls.co/wp-content/plugins/msls/flags/de.png' );

		$post              = \Mockery::mock( 'WP_Post' );
		$post->post_status = 'publish';
		$post->post_type   = 'post';

		$post_object                        = \Mockery::mock( 'WP_Post_Type' );
		$post_object->rewrite['with_front'] = true;

		Functions\expect( 'get_post' )->once()->andReturn( $post );
		Functions\expect( 'get_post_type_object' )->once()->andReturn( $post_object );
		Functions\expect( 'is_front_page' )->twice()->andReturn( false );
		Functions\expect( 'is_admin' )->once()->andReturn( false );
		Functions\expect( 'is_search' )->once()->andReturn( false );
		Functions\expect( 'is_404' )->once()->andReturn( false );
		Functions\expect( 'is_category' )->once()->andReturn( false );
		Functions\expect( 'is_tag' )->once()->andReturn( false );
		Functions\expect( 'is_tax' )->once()->andReturn( false );
		Functions\expect( 'is_date' )->once()->andReturn( false );
		Functions\expect( 'is_author' )->once()->andReturn( false );
		Functions\expect( 'is_post_type_archive' )->once()->andReturn( false );
		Functions\expect( 'get_queried_object_id' )->twice()->andReturn( 42 );
		Functions\expect( 'get_option' )->once()->andReturn( array( 'de_DE' => 42 ) );
		Functions\expect( 'is_singular' )->once()->andReturn( true );
		Functions\expect( 'msls_options' )->once()->andReturn( $options );
		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );
		Functions\expect( 'get_permalink' )->once()->andReturn( 'https://msls.co/testpage/' );
		Functions\expect( 'has_filter' )->once()->with( 'msls_filter_string' )->andReturn( $filtered );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();

		$test = new ContentFilter( $options );

		$text = 'This post is also available in <a href="https://msls.co/testpage/" title="Deutsch">Deutsch</a>.';

		if ( $filtered ) {
			Filters\expectApplied( 'msls_filter_string' )->once()->andReturn( $text );
		}

		$hint     = '<p id="msls">' . $text . '</p>';
		$expected = 'before' === $position ? $hint . '<p>Test</p>' : '<p>Test</p>' . $hint;

		$this->assertSame( $expected, $test->content_filter( '<p>Test</p>' ) );
	}

	#[Test]
	public function content_filter_keeps_generated_excerpts_without_the_hint(): void {
		Functions\when( 'is_front_page' )->justReturn( false );
		Functions\when( 'is_singular' )->justReturn( true );
		Functions\when( 'doing_filter' )->alias( fn( $hook ) => 'get_the_excerpt' === $hook );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'is_content_filter' )->andReturn( true );

		$this->assertSame( 'Test', ( new ContentFilter( $options ) )->content_filter( 'Test' ) );
	}

	/**
	 * Columns: the ID of the current post, whether it gets the hint.
	 *
	 * @return iterable<string, array{int|false, bool}>
	 */
	public static function currentPosts(): iterable {
		yield 'requested post' => array( 42, true );
		yield 'other post in a loop' => array( 7, false );
		yield 'no current post' => array( false, true );
	}

	/**
	 * @param int|false $post_id
	 */
	#[Test]
	#[DataProvider( 'currentPosts' )]
	public function content_filter_adds_the_hint_only_to_the_requested_post( $post_id, bool $expected ): void {
		Functions\when( 'is_front_page' )->justReturn( false );
		Functions\when( 'is_singular' )->justReturn( true );
		Functions\when( 'get_the_ID' )->justReturn( $post_id );
		Functions\when( 'get_queried_object_id' )->justReturn( 42 );

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'is_content_filter' )->andReturn( true );
		$options->shouldReceive( 'get_content_position' )->andReturn( 'after' );

		$test = \Mockery::mock( ContentFilter::class, array( $options ) )->makePartial();
		$test->shouldReceive( 'filter_string' )->andReturn( '[hint]' );

		$this->assertSame( $expected ? 'Test[hint]' : 'Test', $test->content_filter( 'Test' ) );
	}
}
