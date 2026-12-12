<?php declare( strict_types=1 );

namespace lloc\MslsTests\Admin\PostTag;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use lloc\Msls\Admin\PostTag\PostTag;
use lloc\Msls\Blog\Blog;
use lloc\Msls\Blog\Collection;
use lloc\Msls\ContentTypes\Taxonomy;
use lloc\Msls\Options\Options;
use lloc\Msls\Options\Tax\Tax;
use lloc\Msls\Registry\Registry;
use lloc\Msls\Request\Fields;
use lloc\MslsTests\MslsUnitTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

use function Brain\Monkey\Actions;
use function Brain\Monkey\Filters;
use function Brain\Monkey\Functions;

final class TestPostTag extends MslsUnitTestCase {

	private function MslsPostTagFacory(): PostTag {
		Functions\when( 'get_option' )->justReturn( array( 'de_DE' => 42 ) );
		Functions\expect( 'is_admin' )->andReturn( true );
		Functions\expect( 'get_post_types' )->andReturn( array( 'post', 'page' ) );

		foreach ( array( 'de_DE', 'en_US' ) as $locale ) {
			$blog = \Mockery::mock( Blog::class );
			$blog->shouldReceive( 'get_language' )->andReturn( $locale );

			$blogs[] = $blog;
		}

		$options = \Mockery::mock( Options::class );
		$options->shouldReceive( 'get_icon_type' )->andReturn( 'label' );

		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get' )->andReturn( $blogs );
		$collection->shouldReceive( 'has_current_blog' )->andReturnTrue();
		$collection->shouldReceive( 'get_current_blog' )->andReturn( $blogs[0] );
		$collection->shouldReceive( 'get_blog_id' )->andReturnUsing(
			function ( $language ) {
				return $language === 'de_DE' ? 1 : null;
			}
		);

		return new PostTag( $options, $collection );
	}

	#[Test]
	public function init_with_autocomplete_adds_the_term_form_hooks(): void {
		$options                        = \Mockery::mock( Options::class );
		$options->activate_autocomplete = true;

		$collection = \Mockery::mock( Collection::class );

		$taxonomy = \Mockery::mock( Taxonomy::class );
		$taxonomy->shouldReceive( 'acl_request' )->once()->andReturn( 'post_tag' );

		Functions\expect( 'msls_options' )->atLeast()->once()->andReturn( $options );
		Functions\expect( 'msls_blog_collection' )->atLeast()->once()->andReturn( $collection );
		Functions\expect( 'msls_content_types' )->atLeast()->once()->andReturn( $taxonomy );

		Actions\expectAdded( 'post_tag_edit_form_fields' )->once();
		Actions\expectAdded( 'post_tag_add_form_fields' )->once();
		Actions\expectAdded( 'edited_post_tag' )->once();
		Actions\expectAdded( 'create_post_tag' )->once();

		$this->expectNotToPerformAssertions();
		PostTag::init();
	}

	/**
	 * Verify the static suggest-method
	 */
	#[Test]
	public function suggest_passes_the_result_to_wp_die(): void {
		$term          = \Mockery::mock( \WP_Term::class );
		$term->term_id = 42;
		$term->name    = 'test';

		Functions\expect( 'wp_die' );
		Functions\expect( 'filter_has_var' )->atLeast()->once()->andReturnTrue();
		Functions\expect( 'filter_input' )->atLeast()->once()->andReturn( 'suggest_terms' );
		Functions\expect( 'switch_to_blog' )->atLeast()->once();
		Functions\expect( 'restore_current_blog' )->atLeast()->once();
		Functions\expect( 'get_terms' )->atLeast()->once()->andReturn( array( $term ) );
		Functions\when( 'current_user_can_for_site' )->justReturn( true );

		self::expectOutputString( '' );

		PostTag::suggest();
	}

	#[Test]
	public function suggest_filters_and_prints_the_matching_terms(): void {
		$term          = \Mockery::mock( \WP_Term::class );
		$term->term_id = 42;
		$term->name    = 'Test Term';

		Functions\expect( 'filter_has_var' )->atLeast()->once()->andReturnTrue();
		Functions\expect( 'filter_input' )->twice()->with( INPUT_POST, Fields::FIELD_BLOG_ID, FILTER_SANITIZE_NUMBER_INT )->andReturn( 2 );
		Functions\expect( 'filter_input' )->twice()->with( INPUT_POST, Fields::FIELD_POST_TYPE, FILTER_SANITIZE_FULL_SPECIAL_CHARS )->andReturn( 'post_tag' );
		Functions\expect( 'filter_input' )->twice()->with( INPUT_POST, Fields::FIELD_S, FILTER_SANITIZE_FULL_SPECIAL_CHARS )->andReturn( 'test' );
		Functions\expect( 'filter_input' )->once()->with( INPUT_POST, Fields::FIELD_SOURCE_ID, FILTER_SANITIZE_NUMBER_INT )->andReturn( 99 );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();
		Functions\expect( 'get_terms' )->once()->andReturn( array( $term ) );
		Functions\when( 'current_user_can_for_site' )->justReturn( true );
		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_die' )->once()->andReturnUsing(
			function ( $output ) {
				echo $output;
			}
		);

		Filters\expectApplied( 'msls_post_tag_suggest_results' )->once()->with(
			array(
				array(
					'value' => 42,
					'label' => 'Test Term',
				),
			),
			\Mockery::type( 'array' )
		);

		$this->expectOutputString( '[{"value":42,"label":"Test Term"}]' );

		PostTag::suggest();
	}

	#[Test]
	public function suggest_without_capability_prints_an_empty_list(): void {
		Functions\expect( 'filter_has_var' )->atLeast()->once()->andReturnTrue();
		Functions\expect( 'filter_input' )->atLeast()->once()->andReturn( 3 );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'restore_current_blog' )->once();
		Functions\expect( 'current_user_can_for_site' )->once()->with( 3, 'edit_posts' )->andReturn( false );
		Functions\expect( 'get_terms' )->never();
		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_die' )->once()->andReturnUsing(
			function ( $output ) {
				echo $output;
			}
		);

		$this->expectOutputString( '[]' );

		PostTag::suggest();
	}

	#[Test]
	public function edit_input_prints_the_fields_only_once(): void {
		$taxonomy = \Mockery::mock( Taxonomy::class );
		$taxonomy->shouldReceive( 'is_taxonomy' )->atLeast()->once()->andReturn( true );
		$taxonomy->shouldReceive( 'get_request' )->atLeast()->once()->andReturn( 'post' );
		$taxonomy->shouldReceive( 'acl_request' )->atLeast()->once()->andReturn( 'taxonomy' );
		$taxonomy->shouldReceive( 'get_post_type' )->andReturn( '' );

		Registry::set_object( Taxonomy::class, $taxonomy );

		$term       = \Mockery::mock( \WP_Term::class );
		$term->name = 'test-term-name';

		Functions\expect( 'msls_content_types' )->atLeast()->once()->andReturn( $taxonomy );
		Functions\expect( 'get_queried_object_id' )->atLeast()->once()->andReturn( 42 );
		Functions\expect( 'is_woocommerce' )->atLeast()->once()->andReturn( false );
		Functions\expect( 'switch_to_blog' )->atLeast()->once();
		Functions\expect( 'restore_current_blog' )->atLeast()->once();
		Functions\expect( 'add_query_arg' )->atLeast()->once()->andReturn( 'added_query_arg' );
		Functions\expect( 'get_current_blog_id' )->atLeast()->once()->andReturn( 23 );
		Functions\expect( 'get_admin_url' )->atLeast()->once()->andReturn( '/wp-admin/edit-tags.php' );
		Functions\expect( 'get_term' )->atLeast()->once()->andReturn( $term );
		Functions\expect( 'get_edit_term_link' )->atLeast()->once()->andReturn( 'edit_term_link' );

		$output = '<tr>
			<th colspan="2">
			<strong>Multisite Language Switcher</strong>
			<input type="hidden" name="msls_post_type" id="msls_post_type" value="post"/>
			<input type="hidden" name="msls_action" id="msls_action" value="suggest_terms"/>
			<input type="hidden" name="msls_source_id" id="msls_source_id" value="0"/>
			</th>
			</tr><tr class="form-field">
			<th scope="row">
			<label for="msls_title_0"><a title="Edit the translation in the de_DE-blog" href="edit_term_link"><span class="language-badge de_DE"><span>de</span><span>DE</span></span></a>&nbsp;</label>
			</th>
			<td>
			<input type="hidden" id="msls_id_0" name="msls_input_de_DE" value="42"/>
			<input class="msls_title" id="msls_title_0" name="msls_title_0" type="text" value="test-term-name"/>
			</td>
			</tr><tr class="form-field">
			<th scope="row">
			<label for="msls_title_0"><a title="Create a new translation in the en_US-blog" href="/wp-admin/edit-tags.php"><span class="language-badge en_US"><span>en</span><span>US</span></span></a>&nbsp;</label>
			</th>
			<td>
			<input type="hidden" id="msls_id_0" name="msls_input_en_US" value=""/>
			<input class="msls_title" id="msls_title_0" name="msls_title_0" type="text" value=""/>
			</td>
			</tr>';

		$test = $this->MslsPostTagFacory();

		$this->expectOutputString( $output );
		$test->edit_input( $term, 'test' );

		// second call should not output anything
		$test->edit_input( $term, 'test' );
	}

	#[Test]
	public function add_input_prints_the_fields_only_once(): void {
		$taxonomy = \Mockery::mock( Taxonomy::class );
		$taxonomy->shouldReceive( 'is_taxonomy' )->atLeast()->once()->andReturnTrue();
		$taxonomy->shouldReceive( 'get_request' )->atLeast()->once()->andReturn( 'post' );
		$taxonomy->shouldReceive( 'acl_request' )->atLeast()->once()->andReturn( 'taxonomy' );
		$taxonomy->shouldReceive( 'get_post_type' )->andReturn( '' );

		Registry::set_object( Taxonomy::class, $taxonomy );

		Functions\expect( 'msls_content_types' )->atLeast()->once()->andReturn( $taxonomy );
		Functions\expect( 'get_queried_object_id' )->atLeast()->once()->andReturn( 42 );
		Functions\expect( 'is_woocommerce' )->atLeast()->once()->andReturn( false );
		Functions\expect( 'switch_to_blog' )->atLeast()->once();
		Functions\expect( 'restore_current_blog' )->atLeast()->once();
		Functions\expect( 'add_query_arg' )->atLeast()->once()->andReturn( 'added_query_arg' );
		Functions\expect( 'get_current_blog_id' )->atLeast()->once()->andReturn( 23 );
		Functions\expect( 'get_admin_url' )->atLeast()->once()->andReturn( '/wp-admin/edit-tags.php' );
		Functions\expect( 'get_term' )->atLeast()->once()->andReturnNull();

		Actions\expectDone( PostTag::MSLS_ADD_INPUT_ACTION );

		$output = '<div class="form-field"><h3>Multisite Language Switcher</h3>
			<input type="hidden" name="msls_post_type" id="msls_post_type" value="post"/>
			<input type="hidden" name="msls_action" id="msls_action" value="suggest_terms"/>
			<input type="hidden" name="msls_source_id" id="msls_source_id" value="0"/><label for="msls_title_0"><a title="Create a new translation in the de_DE-blog" href="/wp-admin/edit-tags.php"><span class="language-badge de_DE"><span>de</span><span>DE</span></span></a>&nbsp;</label>
			<input type="hidden" id="msls_id_0" name="msls_input_de_DE" value=""/>
			<input class="msls_title" id="msls_title_0" name="msls_title_0" type="text" value=""/><label for="msls_title_0"><a title="Create a new translation in the en_US-blog" href="/wp-admin/edit-tags.php"><span class="language-badge en_US"><span>en</span><span>US</span></span></a>&nbsp;</label>
			<input type="hidden" id="msls_id_0" name="msls_input_en_US" value=""/>
			<input class="msls_title" id="msls_title_0" name="msls_title_0" type="text" value=""/></div>';

		$this->expectOutputString( $output );

		$test = $this->MslsPostTagFacory();
		$test->add_input( 'test' );

		// second call should not output anything
		$test->add_input( 'test' );
	}

	#[Test]
	public function the_input_without_blogs_prints_nothing(): void {
		$options    = \Mockery::mock( Options::class );
		$collection = \Mockery::mock( Collection::class );
		$collection->shouldReceive( 'get' )->andReturn( array() );

		$value = ( new PostTag( $options, $collection ) )->the_input( null, '', '' );

		$this->assertFalse( $value );
	}

	#[Test]
	public function set_updates_the_links_on_each_blog() {
		$taxonomy = \Mockery::mock( Taxonomy::class );
		$taxonomy->shouldReceive( 'acl_request' )->once()->andReturn( 'post_tag' );

		Functions\expect( 'msls_content_types' )->once()->andReturn( $taxonomy );
		Functions\expect( 'current_user_can_for_site' )->once()->andReturnTrue();
		Functions\expect( 'delete_option' )->twice();
		Functions\expect( 'switch_to_blog' )->twice();
		Functions\expect( 'restore_current_blog' )->twice();

		$this->expectNotToPerformAssertions();
		$this->MslsPostTagFacory()->set( 42 );
	}

	public static function unchangedLinkProvider(): iterable {
		yield 'origin language already linked' => array( array( 'de_DE' ) );
		yield 'origin language without blog' => array( array( 'fr_FR', 13 ) );
	}

	/**
	 * @param array<int, string|int> $inputs
	 */
	#[Test]
	#[DataProvider( 'unchangedLinkProvider' )]
	public function maybe_set_linked_term_without_usable_origin_keeps_the_links( array $inputs ): void {
		$mydata        = \Mockery::mock( Tax::class );
		$mydata->de_DE = 42;

		Functions\expect( 'filter_has_var' )->twice()->andReturnTrue();
		Functions\expect( 'filter_input' )->times( count( $inputs ) )->andReturn( ...$inputs );

		$result = $this->MslsPostTagFacory()->maybe_set_linked_term( $mydata );

		$this->assertSame( $mydata, $result );
		$this->assertSame( 42, $result->de_DE );
	}

	#[Test]
	public function maybe_set_linked_term_with_missing_origin_term_keeps_the_links(): void {
		$mydata = \Mockery::mock( Tax::class );
		$mydata->shouldReceive( 'get_base_option' )->andReturn( 'term' );
		$mydata->en_US = 42;

		Functions\expect( 'filter_has_var' )->twice()->andReturnTrue();
		Functions\expect( 'filter_input' )->twice()->andReturn( 'de_DE', 13 );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'get_term' )->once()->andReturn( (object) array() );
		Functions\expect( 'restore_current_blog' )->once();

		$test   = $this->MslsPostTagFacory();
		$result = $test->maybe_set_linked_term( $mydata );

		$this->assertSame( $mydata, $result );
	}

	#[Test]
	public function maybe_set_linked_term_adds_the_origin_term(): void {
		$mydata = \Mockery::mock( Tax::class );
		$mydata->shouldReceive( 'get_base_option' )->andReturn( 'term' );
		$mydata->en_US = 42;

		$term        = \Mockery::mock( \WP_Term::class );
		$term->en_US = 42;

		Functions\expect( 'filter_has_var' )->twice()->andReturnTrue();
		Functions\expect( 'filter_input' )->twice()->andReturn( 'de_DE', 13 );
		Functions\expect( 'switch_to_blog' )->once();
		Functions\expect( 'get_term' )->once()->andReturn( $term );
		Functions\expect( 'restore_current_blog' )->once();

		$test   = $this->MslsPostTagFacory();
		$result = $test->maybe_set_linked_term( $mydata );

		$expected = array( $term->en_US, 13 );
		$actual   = array( $result->en_US, $result->de_DE );

		$this->assertSame( $expected, $actual );
	}
}
