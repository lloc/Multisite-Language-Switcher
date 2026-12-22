<?php declare( strict_types=1 );

namespace lloc\Msls\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use lloc\Msls\Component\Input\Checkbox;
use lloc\Msls\Component\Input\Group;
use lloc\Msls\Component\Input\Label;
use lloc\Msls\Component\Input\Select;
use lloc\Msls\Component\Input\Text;
use lloc\Msls\Frontend\Output;
use lloc\Msls\Link\Link;
use lloc\Msls\Options\Options;
use lloc\Msls\Plugin;
use lloc\Msls\Registry\Registry;
use WP_Post_Type;

/**
 * Administration of the options
 *
 * @method void activate_autocomplete()
 * @method void activate_quick_create()
 * @method void sort_by_description()
 * @method void exclude_current_blog()
 * @method void only_with_translation()
 * @method void output_current_blog()
 * @method void before_output()
 * @method void after_output()
 * @method void before_item()
 * @method void after_item()
 * @method void content_filter()
 *
 * @package Msls
 */
final class Admin extends Main {

	const MSLS_REGISTER_ACTION = 'msls_admin_register';

	const MSLS_ACTION_PREFIX = 'msls_admin_';

	/**
	 * Slug of the settings page, as handed to the Settings API and to add-ons.
	 *
	 * Deliberately the pre-3.0 class name and not __CLASS__: the restructuring turned the
	 * latter into lloc\Msls\Admin\Admin, which would have silently dropped the sections
	 * and fields of every add-on registering against the name it knows.
	 */
	public const MSLS_SETTINGS_PAGE = 'lloc\\Msls\\MslsAdmin';

	/**
	 * Maximum number of users in the reference user select box
	 *
	 * @var int
	 */
	public const MAX_REFERENCE_USERS = 100;

	/**
	 * @codeCoverageIgnore
	 */
	public static function init(): void {
		$obj = Registry::get_object( __CLASS__ );
		if ( ! $obj ) {
			$obj = self::create();

			Registry::set_object( __CLASS__, $obj );

			/**
			 * Override the capabilities needed for the plugin's settings
			 *
			 * @param string $capability
			 *
			 * @since 2.0
			 */
			$caps = apply_filters( 'msls_admin_caps', 'manage_options' );
			if ( current_user_can( $caps ) ) {
				$title = __( 'Multisite Language Switcher', 'multisite-language-switcher' );
				add_options_page( $title, $title, $caps, $obj->get_menu_slug(), array( $obj, 'render' ) );
				add_filter(
					'option_page_capability_msls',
					function () use ( $caps ) {
						return $caps;
					}
				);

				add_action( 'admin_init', array( $obj, 'register' ) );
				add_action( 'admin_notices', array( $obj, 'has_problems' ) );

				add_filter( 'msls_admin_validate', array( $obj, 'set_blog_language' ) );
			}
		}
	}

	/**
	 * Let's do this simple
	 *
	 * @return non-falsy-string
	 */
	public function get_menu_slug(): string {
		return 'MslsAdmin';
	}

	/**
	 * Gets the link for the switcher-settings in the wp-admin
	 *
	 * @return string
	 */
	public function get_options_page_link(): string {
		return sprintf( '/options-general.php?page=%s', $this->get_menu_slug() );
	}

	/**
	 * You can use every method of the decorated object
	 *
	 * @param string  $method
	 * @param mixed[] $args
	 *
	 * @return mixed
	 */
	public function __call( string $method, array $args ) {
		$parts = explode( '_', $method, 2 );
		if ( 2 === count( $parts ) && 'rewrite' === $parts[0] ) {
			$this->render_rewrite( $parts[1] );
			return;
		}

		$checkboxes = array(
			'activate_autocomplete'   => __(
				'Activate experimental autocomplete inputs',
				'multisite-language-switcher'
			),
			'activate_content_import' => __(
				'Activate the content import functionality',
				'multisite-language-switcher'
			),
			'activate_quick_create'   => __(
				'Create draft translations with a single click',
				'multisite-language-switcher'
			),
			'sort_by_description'     => __( 'Sort languages by description', 'multisite-language-switcher' ),
			'exclude_current_blog'    => __( 'Exclude this blog from output', 'multisite-language-switcher' ),
			'only_with_translation'   => __( 'Show only links with a translation', 'multisite-language-switcher' ),
			'output_current_blog'     => __( 'Display link to the current language', 'multisite-language-switcher' ),
			'content_filter'          => __( 'Add hint for available translations', 'multisite-language-switcher' ),
		);

		if ( isset( $checkboxes[ $method ] ) ) {
			$value = $this->options->$method;
			if ( is_bool( $value ) ) {
				$value = $value ? '1' : '';
			}

			$group = ( new Group() )
				->add( new Checkbox( $method, $value ) )
				->add( new Label( $method, $checkboxes[ $method ] ) );

			echo $group->render(); // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			$text = new Text( $method, ! empty( $this->options->$method ) ? $this->options->$method : '' );

			echo $text->render(); // // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/**
	 * There is something wrong? Here comes the message...
	 *
	 * @return void
	 */
	public function has_problems(): void {
		$message = '';

		if ( $this->options->is_empty() ) {
			/* translators: %s: URL to the options page */
			$format  = __(
				'Multisite Language Switcher is almost ready. You must <a href="%s">complete the configuration process</a>.',
				'multisite-language-switcher'
			);
			$message = sprintf( $format, esc_url( admin_url( $this->get_options_page_link() ) ) );
		} elseif ( 1 === count( $this->options->get_available_languages() ) ) {
			/* translators: %1$s: URL to a page at WordPress.orgs */
			$format  = __(
				'No language files are currently installed. Learn how to install various languages in WordPress by <a href="%1$s">reading more here</a>.',
				'multisite-language-switcher'
			);
			$message = sprintf(
				$format,
				esc_url( 'https://developer.wordpress.org/advanced-administration/before-install/in-your-language/#Manually_Installing_Language_Files' )
			);
		}

		Plugin::message_handler( $message, 'updated fade' );
	}

	/**
	 * Render the options-page
	 */
	public function render(): void {
		printf(
			'<div class="wrap"><div class="icon32" id="icon-options-general"><br/></div><h1>%s</h1>%s<br class="clear"/><form action="options.php" method="post"><p>%s</p>',
			esc_html__( 'Multisite Language Switcher Options', 'multisite-language-switcher' ),
			$this->subsubsub(), // phpcs:ignore WordPress.Security.EscapeOutput
			esc_html__(
				'To achieve maximum flexibility, you have to configure each blog separately.',
				'multisite-language-switcher'
			)
		);

		settings_fields( 'msls' );
		do_settings_sections( self::MSLS_SETTINGS_PAGE );

		$value = $this->options->is_empty() ? __( 'Configure', 'multisite-language-switcher' ) : __( 'Update', 'multisite-language-switcher' );

		printf(
			'<p class="submit"><input name="Submit" type="submit" class="button button-primary" value="%s" /></p></form></div>',
			esc_html( $value )
		);
	}


	/**
	 * Create a submenu which contains links to all blogs of the current user
	 *
	 * @return string
	 */
	public function subsubsub(): string {
		$icon_type = $this->options->get_icon_type();

		$arr = array();
		foreach ( $this->collection->get_plugin_active_blogs() as $blog ) {
			$admin_url = get_admin_url( $blog->userblog_id, $this->get_options_page_link() );
			$current   = $blog->userblog_id === $this->collection->get_current_blog_id() ? ' class="current"' : '';

			$arr[] = sprintf( '<a href="%1$s"%2$s>%3$s</a>', $admin_url, $current, $blog->get_title( $icon_type ) );
		}

		return empty( $arr ) ? '' : sprintf(
			'<ul class="subsubsub"><li>%s</li></ul>',
			implode( ' | </li><li>', $arr )
		);
	}

	/**
	 * Register the form-elements
	 */
	public function register(): void {
		register_setting( 'msls', 'msls', array( $this, 'validate' ) );

		$sections = array(
			'language_section' => __( 'Language Settings', 'multisite-language-switcher' ),
			'main_section'     => __( 'Main Settings', 'multisite-language-switcher' ),
			'advanced_section' => __( 'Advanced Settings', 'multisite-language-switcher' ),
		);

		global $wp_rewrite;
		if ( $wp_rewrite->using_permalinks() ) {
			$sections['rewrites_section'] = __( 'Rewrites Settings', 'multisite-language-switcher' );
		}

		foreach ( $sections as $id => $title ) {
			add_settings_section( $id, $title, array( $this, $id ), self::MSLS_SETTINGS_PAGE );
		}

		/**
		 * Lets you add your own settings section
		 *
		 * @param string $page
		 *
		 * @since 1.0
		 */
		do_action( self::MSLS_REGISTER_ACTION, self::MSLS_SETTINGS_PAGE ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant value is already prefixed with "msls_".
	}

	/**
	 * Registers the fields in the language_section
	 *
	 * Returns the number of added fields
	 *
	 * @return int
	 */
	public function language_section(): int {
		$map = array( 'blog_language' => __( 'Blog Language', 'multisite-language-switcher' ) );

		return $this->add_settings_fields( $map, 'language_section' );
	}

	/**
	 * Registers the fields in the main_section
	 *
	 * Returns the number of added fields
	 *
	 * @return int
	 */
	public function main_section(): int {
		$map = array(
			'display'               => esc_html__( 'Display', 'multisite-language-switcher' ),
			'admin_display'         => esc_html__( 'Admin Display', 'multisite-language-switcher' ),
			'sort_by_description'   => esc_html__( 'Sort languages', 'multisite-language-switcher' ),
			'output_current_blog'   => esc_html__( 'Current language link', 'multisite-language-switcher' ),
			'only_with_translation' => esc_html__( 'Translation links', 'multisite-language-switcher' ),
			'description'           => esc_html__( 'Description', 'multisite-language-switcher' ),
			'before_output'         => esc_html__( 'Text/HTML before the list', 'multisite-language-switcher' ),
			'after_output'          => esc_html__( 'Text/HTML after the list', 'multisite-language-switcher' ),
			'before_item'           => esc_html__( 'Text/HTML before each item', 'multisite-language-switcher' ),
			'after_item'            => esc_html__( 'Text/HTML after each item', 'multisite-language-switcher' ),
			'content_filter'        => esc_html__( 'Available translations hint', 'multisite-language-switcher' ),
			'content_position'      => esc_html__( 'Hint position', 'multisite-language-switcher' ),
			'content_priority'      => esc_html__( 'Hint priority', 'multisite-language-switcher' ),
		);

		return $this->add_settings_fields( $map, 'main_section' );
	}

	/**
	 * Registers the fields in the advanced_section
	 *
	 * Returns the number of added fields
	 *
	 * @return int
	 */
	public function advanced_section(): int {
		$map = array(
			'activate_autocomplete'   => esc_html__( 'Autocomplete', 'multisite-language-switcher' ),
			'image_url'               => esc_html__( 'Custom URL for flag-images', 'multisite-language-switcher' ),
			'reference_user'          => esc_html__( 'Reference user', 'multisite-language-switcher' ),
			'exclude_current_blog'    => esc_html__( 'Exclude blog', 'multisite-language-switcher' ),
			'activate_content_import' => esc_html__( 'Content import', 'multisite-language-switcher' ),
			'activate_quick_create'   => esc_html__( 'Quick Create', 'multisite-language-switcher' ),
			'x_default'               => esc_html__( 'hreflang x-default', 'multisite-language-switcher' ),
		);

		return $this->add_settings_fields( $map, 'advanced_section' );
	}

	/**
	 * Registers the fields in the rewrites_section
	 *
	 * Returns the number of added fields
	 *
	 * @return int
	 */
	public function rewrites_section(): int {
		$map = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $key => $object ) {
			/* translators: %s: post type label */
			$format = __( '%s Slug', 'multisite-language-switcher' );

			$map[ "rewrite_{$key}" ] = sprintf( $format, $object->label );
		}

		return $this->add_settings_fields( $map, 'rewrites_section' );
	}

	/**
	 * @param array<string, string> $map
	 * @param string                $section
	 *
	 * @return int
	 */
	protected function add_settings_fields( array $map, string $section ): int {
		foreach ( $map as $id => $title ) {
			$callback = array( $this, $id );
			if ( ! is_callable( $callback ) ) {
				continue;
			}
			add_settings_field( $id, $title, $callback, self::MSLS_SETTINGS_PAGE, $section, array( 'label_for' => $id ) );
		}

		/**
		 * Lets you add your own field to the section
		 *
		 * @param string $page
		 * @param string $section
		 *
		 * @since 2.4.4
		 */
		do_action( self::MSLS_ACTION_PREFIX . $section, self::MSLS_SETTINGS_PAGE, $section ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- MSLS_ACTION_PREFIX is already prefixed with "msls_".

		return count( $map );
	}

	/**
	 * Shows the select-form-field 'blog_language'
	 */
	public function blog_language(): void {
		$languages = $this->options->get_available_languages();
		$selected  = get_locale();

        // phpcs:ignore WordPress.Security.EscapeOutput
		echo ( new Select( 'blog_language', $languages, $selected ) )->render();
	}

	/**
	 * Shows the select-form-field 'display'
	 */
	public function display(): void {
        // phpcs:ignore WordPress.Security.EscapeOutput
		echo ( new Select( 'display', Link::get_types_description(), strval( $this->options->display ) ) )->render();
	}

	/**
	 * Shows the select-form-field 'admin_display'
	 */
	public function admin_display(): void {
		$select = new Select(
			'admin_display',
			array(
				Icon::TYPE_FLAG  => __( 'Flag', 'multisite-language-switcher' ),
				Icon::TYPE_LABEL => __( 'Label', 'multisite-language-switcher' ),
			),
			$this->options->get_icon_type()
		);

		echo $select->render(); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * Shows the select-form-field 'reference_user'
	 */
	public function reference_user(): void {
		$max_users = (int) apply_filters( 'msls_max_reference_users_count', self::MAX_REFERENCE_USERS );
		if ( $max_users < 1 ) {
			$max_users = self::MAX_REFERENCE_USERS;
		}

		/**
		 * Ask for one user more than we show: the extra row is proof that the list is
		 * truncated, and it costs a lot less than counting every user of the blog.
		 */
		$users_collection = $this->collection->get_users( array( 'ID', 'user_nicename' ), $max_users + 1 );

		$is_limited = count( $users_collection ) > $max_users;
		if ( $is_limited ) {
			$users_collection = array_slice( $users_collection, 0, $max_users );
		}

		$reference_users = (array) apply_filters(
			'msls_reference_users',
			wp_list_pluck( $users_collection, 'user_nicename', 'ID' )
		);

        // phpcs:ignore WordPress.Security.EscapeOutput
		echo ( new Select( 'reference_user', $reference_users, strval( $this->options->reference_user ) ) )->render();

		if ( $is_limited ) {
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: %d: maximum number of users in the reference user dropdown */
						_n(
							'The user list has been limited to %d user.',
							'The user list has been limited to %d users.',
							$max_users,
							'multisite-language-switcher'
						),
						$max_users
					)
				)
			);
		}
	}

	/**
	 * The description for the current blog
	 *
	 * The language will be used ff there is no description.
	 */
	public function description(): void {
        // phpcs:ignore WordPress.Security.EscapeOutput
		echo ( new Text( 'description', $this->options->description, 40 ) )->render();
	}

	/**
	 * Shows the select-form-field 'content_position'
	 *
	 * The translation hint goes above or below the content.
	 */
	public function content_position(): void {
		$arr = array(
			Options::CONTENT_POSITION_AFTER  => __( 'Below the content', 'multisite-language-switcher' ),
			Options::CONTENT_POSITION_BEFORE => __( 'Above the content', 'multisite-language-switcher' ),
		);

        // phpcs:ignore WordPress.Security.EscapeOutput
		echo ( new Select( 'content_position', $arr, $this->options->get_content_position() ) )->render();
	}

	/**
	 * Shows the select-form-field 'content_priority'
	 *
	 * The priority of the translation hint on the_content decides the order
	 * among the plugins that add something to the content. With a
	 * lower number the hint is added earlier and ends up closer to the content.
	 */
	public function content_priority(): void {
		$temp = array_merge( range( 1, 10 ), array( 20, 50, 100 ) );
		$arr  = array_combine( $temp, $temp );

        // phpcs:ignore WordPress.Security.EscapeOutput
		echo ( new Select( 'content_priority', $arr, strval( $this->options->get_content_priority() ) ) )->render();

		printf(
			'<p class="description">%s</p>',
			esc_html__( 'Order among plugins that add something to the content: the lower the number, the closer the hint is to the content.', 'multisite-language-switcher' )
		);
	}

	/**
	 * Shows the select-form-field 'x_default'
	 *
	 * Where the hreflang x-default entry points: automatically to the main
	 * site, to a blog of the network, or nowhere.
	 */
	public function x_default(): void {
		$arr = array( '' => __( 'Automatic (main site)', 'multisite-language-switcher' ) );
		foreach ( $this->collection->get_objects() as $blog_id => $blog ) {
			$arr[ (string) $blog_id ] = $blog->get_description();
		}
		$arr[ Options::X_DEFAULT_NONE ] = __( 'None', 'multisite-language-switcher' );

        // phpcs:ignore WordPress.Security.EscapeOutput
		echo ( new Select( 'x_default', $arr, $this->options->get_x_default() ) )->render();

		$description = has_filter( Output::MSLS_ALTERNATE_LINKS_DEFAULT_HOOK )
			? __( 'A filter on msls_output_get_alternate_links_default sets the x-default entry, so this setting has no effect.', 'multisite-language-switcher' )
			: __( 'Version for visitors whose language has no translation. Use the same setting on every site of the network.', 'multisite-language-switcher' );

		printf( '<p class="description">%s</p>', esc_html( $description ) );
	}

	/**
	 * Rewrites slugs for registered post types
	 *
	 * @param mixed $key
	 */
	public function render_rewrite( $key ): void {
		$pt_object = get_post_type_object( $key );
		$rewrite   = $pt_object instanceof WP_Post_Type ? $pt_object->rewrite : null;
		$value     = is_array( $rewrite ) ? ( $rewrite['slug'] ?? '' ) : '';

        // phpcs:ignore WordPress.Security.EscapeOutput
		echo ( new Text( "rewrite_{$key}", $value, 30, true ) )->render();
	}

	/**
	 * Validates input before saving it
	 *
	 * @param array<string, mixed> $arr Values of the submitted form.
	 *
	 * @return array<string, mixed>
	 */
	public function validate( array $arr ) {
		/**
		 * Returns custom filtered input array
		 *
		 * @param array $arr
		 *
		 * @since 1.0
		 */
		$arr = (array) apply_filters( 'msls_admin_validate', $arr );

		$arr['display'] = intval( $arr['display'] ?? 0 );
		if ( isset( $arr['x_default'] ) ) {
			$x_default        = is_scalar( $arr['x_default'] ) ? (string) $arr['x_default'] : '';
			$arr['x_default'] = ( Options::X_DEFAULT_NONE === $x_default || ctype_digit( $x_default ) ) ? $x_default : '';
		}
		if ( isset( $arr['image_url'] ) ) {
			$arr['image_url'] = rtrim( esc_attr( $arr['image_url'] ), '/' );
		}

		return $arr;
	}

	/**
	 * Filter which sets the global blog language
	 *
	 * @param string[] $arr
	 *
	 * @return string[]
	 */
	public function set_blog_language( array $arr ) {
		if ( isset( $arr['blog_language'] ) ) {
			$blog_language = ( 'en_US' === $arr['blog_language'] ) ? '' : $arr['blog_language'];
			update_option( 'WPLANG', $blog_language );
			unset( $arr['blog_language'] );
		}

		return $arr;
	}
}
