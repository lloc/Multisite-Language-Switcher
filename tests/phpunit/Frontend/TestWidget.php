<?php declare( strict_types=1 );

namespace lloc\MslsTests\Frontend;

use Brain\Monkey\Functions;
use lloc\Msls\Frontend\Output;
use lloc\Msls\Frontend\Widget;
use lloc\Msls\Blog\Collection;
use lloc\Msls\Options\Options;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

final class TestWidget extends MslsUnitTestCase {

	#[Test]
	public function init_registers_the_widget(): void {
		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'is_excluded' )->once()->andReturn( false );

		Functions\expect( 'msls_options' )->once()->andReturn( $options );
		Functions\expect( 'register_widget' )->once()->with( Widget::class );

		$this->expectNotToPerformAssertions();

		Widget::init();
	}

	#[Test]
	public function widget_without_translations_prints_the_notice(): void {
		$arr = array(
			'before_widget' => '<div>',
			'after_widget'  => '</div>',
			'before_title'  => '<h3>',
			'after_title'   => '</h3>',
		);

		Functions\expect( 'wp_parse_args' )->once()->andReturn( $arr );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get_filtered' )->once()->andReturn( array() );

		$options = \Mockery::mock( Options::class );

		Functions\expect( 'msls_options' )->once()->andReturn( $options );
		Functions\expect( 'msls_blog_collection' )->once()->andReturn( $collection );
		Functions\expect( 'msls_output' )->once()->andReturn( Output::create() );

		$this->expectOutputString( '<div><h3>Test</h3>No available translations found</div>' );
		( new Widget() )->widget( array(), array( 'title' => 'Test' ) );
	}

	/**
	 * The last column is the Mockery invocation count for wp_strip_all_tags().
	 *
	 * @return iterable<string, array{array<string, string>, array<string, string>, array<string, string>, int}>
	 */
	public static function instanceUpdates(): iterable {
		yield 'no title in either instance' => array( array(), array(), array(), 0 );
		yield 'title added' => array( array( 'title' => 'abc' ), array(), array( 'title' => 'abc' ), 1 );
		yield 'title replaced' => array( array( 'title' => 'xyz' ), array( 'title' => 'abc' ), array( 'title' => 'xyz' ), 1 );
	}

	#[Test]
	#[DataProvider( 'instanceUpdates' )]
	public function update_strips_and_keeps_the_new_title( array $new_instance, array $old_instance, array $expected, int $times ): void {
		Functions\expect( 'wp_strip_all_tags' )->times( $times )->andReturnFirstArg();

		$result = ( new Widget() )->update( $new_instance, $old_instance );
		$this->assertSame( $expected, $result );
	}

	#[Test]
	public function form_prints_the_title_field(): void {
		$expected = '<p><label for="field-id-title">Title:</label> <input class="widefat" id="field-id-title" name="field-name-title" type="text" value="" /></p>';

		$this->expectOutputString( $expected );

		$result = ( new Widget() )->form( array() );
		$this->assertSame( $expected, $result );
	}
}
