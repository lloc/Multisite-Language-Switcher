<?php declare( strict_types=1 );

namespace lloc\Msls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use lloc\Msls\Admin\Admin;
use lloc\Msls\ContentImport\AttachmentPathFinder;
use lloc\Msls\Admin\Bar as AdminBar;
use lloc\Msls\Admin\CustomColumn;
use lloc\Msls\Admin\CustomColumnTaxonomy;
use lloc\Msls\Admin\CustomFilter;
use lloc\Msls\Admin\MetaBox;
use lloc\Msls\Admin\PostListActions;
use lloc\Msls\Admin\PostTag\PostTag;
use lloc\Msls\Admin\TranslationPicker\Page as TranslationPickerPage;
use lloc\Msls\Db\Query\BlogsInNetworkQuery;
use lloc\Msls\Db\Query\CleanupOptionsQuery;
use lloc\Msls\Db\SqlCacher;
use lloc\Msls\Frontend\Block;
use lloc\Msls\Frontend\ContentFilter;
use lloc\Msls\Frontend\ShortCode;
use lloc\Msls\Frontend\Widget;
use lloc\Msls\Options\Options;
use lloc\Msls\Options\Unlinker;
use lloc\Msls\Request\Fields;
use lloc\Msls\RestApi\Request;
use lloc\Msls\RestApi\RestApi;

/**
 * Provides functionalities for general hooks and activation/deactivation
 *
 * @package Msls
 */
class Plugin {

	/**
	 * Injected Options object
	 *
	 * @var Options
	 */
	protected Options $options;

	/**
	 * MslsPlugin constructor.
	 *
	 * @param Options $options Options object.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
	}

	/**
	 * @codeCoverageIgnore
	 */
	public static function init(): void {
		$obj = new self( msls_options() );

		register_activation_hook( self::file(), array( __CLASS__, 'activate' ) );

		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			add_action( 'admin_enqueue_scripts', array( $obj, 'custom_enqueue' ) );
			add_action( 'wp_enqueue_scripts', array( $obj, 'custom_enqueue' ) );

			add_action( 'rest_api_init', array( RestApi::class, 'init' ) );
			add_action( 'init', array( AdminBar::class, 'init' ) );
			add_action( 'init', array( Block::class, 'init' ) );
			add_action( 'init', array( ShortCode::class, 'init' ) );
			add_action( 'init', array( ContentFilter::class, 'init' ) );
			add_action( 'init', array( Unlinker::class, 'init' ) );
			add_action( 'widgets_init', array( Widget::class, 'init' ) );
			add_action( 'wp_head', array( __CLASS__, 'print_alternate_links' ) );

			add_filter( 'msls_get_output', 'msls_output' );

			add_action( 'added_option', array( SqlCacher::class, 'invalidate_option' ) );
			add_action( 'updated_option', array( SqlCacher::class, 'invalidate_option' ) );
			add_action( 'deleted_option', array( SqlCacher::class, 'invalidate_option' ) );
			add_action( 'clean_post_cache', array( SqlCacher::class, 'invalidate' ), 10, 0 );

			\lloc\Msls\ContentImport\Service::instance()->register();

			// Linked attachments must not delete the source blog's files, also with the import off.
			add_action( 'delete_attachment', array( AttachmentPathFinder::instance(), 'protect_linked_files' ), 1 );
			add_action( 'deleted_post', array( AttachmentPathFinder::instance(), 'mark_row_deleted' ) );
			add_action( 'clean_post_cache', array( AttachmentPathFinder::instance(), 'release_linked_files' ) );
			add_filter( 'wp_delete_file', array( AttachmentPathFinder::instance(), 'skip_file_deletion' ), PHP_INT_MAX );

			if ( is_admin() ) {
				add_action( 'admin_menu', array( Admin::class, 'init' ) );
				TranslationPickerPage::init();
				add_action( 'load-post.php', array( MetaBox::class, 'init' ) );
				add_action( 'load-post-new.php', array( MetaBox::class, 'init' ) );
				add_action( 'load-edit.php', array( CustomColumn::class, 'init' ) );
				add_action( 'load-edit.php', array( CustomFilter::class, 'init' ) );
				add_action( 'load-edit.php', array( PostListActions::class, 'init' ) );

				add_action( 'load-edit-tags.php', array( CustomColumnTaxonomy::class, 'init' ) );
				add_action( 'load-edit-tags.php', array( PostTag::class, 'init' ) );
				add_action( 'load-term.php', array( PostTag::class, 'init' ) );

				if ( Request::has_var( Fields::FIELD_ACTION ) ) {
					switch ( Request::get_var( Fields::FIELD_ACTION ) ) {
						case 'add-tag':
							add_action( 'admin_init', array( PostTag::class, 'init' ) );
							break;
						case 'inline-save':
							add_action( 'admin_init', array( CustomColumn::class, 'init' ) );
							break;
						case 'inline-save-tax':
							add_action( 'admin_init', array( CustomColumnTaxonomy::class, 'init' ) );
							break;
					}
				}

				add_action( 'wp_ajax_suggest_posts', array( MetaBox::class, 'suggest' ) );
				add_action( 'wp_ajax_suggest_terms', array( PostTag::class, 'suggest' ) );
			}
		} else {
			add_action(
				'admin_notices',
				function () {
					/* translators: %s: URL to the WordPress Codex. */
					$format  = __(
						'The Multisite Language Switcher needs the activation of the multisite-feature for working properly. Please read <a onclick="window.open(this.href); return false;" href="%s">this post</a> if you don\'t know the meaning.',
						'multisite-language-switcher'
					);
					$message = sprintf(
						$format,
						esc_url( 'https://developer.wordpress.org/advanced-administration/multisite/create-network/' )
					);

					self::message_handler( $message );
				}
			);
		}
	}

	public static function print_alternate_links(): void {
		echo msls_output()->get_alternate_links(), PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Loads styles and some js if needed
	 */
	public function custom_enqueue(): void {
		if ( ! is_admin_bar_showing() ) {
			return;
		}

		$ver    = defined( 'MSLS_PLUGIN_VERSION' ) ? constant( 'MSLS_PLUGIN_VERSION' ) : false;
		$folder = defined( 'SCRIPT_DEBUG' ) && constant( 'SCRIPT_DEBUG' ) ? 'src' : 'assets/js';

		wp_enqueue_style( 'msls-styles', self::plugins_url( 'assets/css/msls.css' ), array(), $ver );
		wp_enqueue_style( 'msls-flags', self::plugins_url( 'assets/css-flags/css/flag-icon.min.css' ), array(), $ver );

		if ( $this->options->activate_autocomplete ) {
			wp_enqueue_script( 'msls-autocomplete', self::plugins_url( "$folder/msls.js" ), array( 'jquery-ui-autocomplete' ), $ver, array( 'in_footer' => true ) );
		}

		if ( $this->options->activate_quick_create ) {
			wp_enqueue_script( 'msls-quick-create', self::plugins_url( "$folder/msls-quick-create.js" ), array( 'jquery', 'wp-api-fetch' ), $ver, array( 'in_footer' => true ) );
		}
	}

	/**
	 * Wrapper for plugins_url
	 *
	 * @param string $path
	 *
	 * @return string
	 */
	public static function plugins_url( string $path ): string {
		return plugins_url( $path, self::file() );
	}

	/**
	 * Wrapper for plugin_dir_path
	 *
	 * @param string $path
	 *
	 * @return string
	 */
	public static function plugin_dir_path( string $path ): string {
		return plugin_dir_path( self::file() ) . $path;
	}

	/**
	 * @param string $path
	 *
	 * @return string
	 */
	public static function dirname( string $path ): string {
		return dirname( self::path() ) . $path;
	}

	/**
	 * @return string
	 */
	public static function file(): string {
		return defined( 'MSLS_PLUGIN__FILE__' ) ? constant( 'MSLS_PLUGIN__FILE__' ) : '';
	}

	/**
	 * @return string
	 */
	public static function path(): string {
		return defined( 'MSLS_PLUGIN_PATH' ) ? constant( 'MSLS_PLUGIN_PATH' ) : '';
	}

	/**
	 * Message handler
	 *
	 * Prints a message box to the screen.
	 *
	 * @param string $message
	 * @param string $css_class
	 *
	 * @return boolean
	 */
	public static function message_handler( $message, $css_class = 'error' ) {
		if ( ! empty( $message ) ) {
			echo wp_kses_post(
				sprintf(
					'<div id="msls-warning" class="%s"><p>%s</p></div>',
					esc_attr( $css_class ),
					$message
				)
			);

			return true;
		}

		return false;
	}

	/**
	 * Activate plugin
	 */
	public static function activate(): void {
		register_uninstall_hook( self::file(), array( __CLASS__, 'uninstall' ) );
	}

	/**
	 * Uninstall plugin
	 *
	 * The plugin data in all blogs of the current network will be
	 * deleted after the uninstall procedure.
	 *
	 * @return void
	 */
	public static function uninstall(): void {
		/**
		 * We want to be sure that the user has not deactivated the
		 * multisite because we need to use switch_to_blog and
		 * restore_current_blog
		 */
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			$sql_cache = SqlCacher::create( __CLASS__, __METHOD__ );
			$blog_ids  = ( new BlogsInNetworkQuery( $sql_cache ) )();

			foreach ( $blog_ids as $new_blog_id ) {
				switch_to_blog( $new_blog_id );
				self::cleanup();
				restore_current_blog();
			}
		}

		self::cleanup();
	}

	/**
	 * Cleanup the options
	 *
	 * Removes all values of the current blogs which are stored in the
	 * options-table and returns true if it was successful.
	 *
	 * @return boolean
	 */
	public static function cleanup() {
		if ( delete_option( 'msls' ) ) {
			$sql_cache = SqlCacher::create( __CLASS__, __METHOD__ );
			return ( new CleanupOptionsQuery( $sql_cache ) )();
		}

		return false;
	}
}
