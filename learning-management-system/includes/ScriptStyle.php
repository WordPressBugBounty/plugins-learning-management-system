<?php

/**
 * Manages scripts and styles.
 *
 * @package Masteriyo
 *
 * @since 1.0.0
 */

namespace Masteriyo;

use Masteriyo\Account\SidebarLinkRegistry;
use Masteriyo\Constants;
use Masteriyo\PostType\PostType;
use Masteriyo\Query\CourseCategoryQuery;

defined( 'ABSPATH' ) || exit;

/**
 * Manages scripts and styles.
 *
 * @class Masteriyo\ScriptStyle
 */

class ScriptStyle {

	/**
	 * Scripts.
	 *
	 * @since 1.0.0
	 *
	 * @var array
	 */
	public static $scripts = array();

	/**
	 * Styles.
	 *
	 * @since 1.0.0
	 *
	 * @var array
	 */
	public static $styles = array();

	/**
	 * Localized scripts.
	 *
	 * @since 1.0.0
	 *
	 * @var array
	 */
	public static $localized_scripts = array();

	/**
	 * Initialization.
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		self::init_hooks();
		self::init_scripts();
		self::init_styles();
	}

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function init_hooks() {
		add_action( 'init', array( __CLASS__, 'after_wp_init' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'load_editor_styles' ), 9999 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_jquery_block_ui' ), PHP_INT_MAX - 10 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'load_public_scripts_styles' ), PHP_INT_MAX - 10 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'load_admin_scripts_styles' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'load_public_localized_scripts' ), PHP_INT_MAX - 9 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'load_admin_localized_scripts' ) );

		// Remove third party styles from learn page.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'remove_styles_from_learn_page' ), PHP_INT_MAX );
		// Remove third party styles from account page.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'remove_styles_from_account_page' ), PHP_INT_MAX );

		// Remove third party scripts from masteriyo admin page.
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'remove_scripts_from_admin_page' ), 9999 );

		// Register the _masteriyo_has_content meta key so it is typed, sanitized,
		// and discoverable via WP core APIs (REST schema, meta query, etc.).
		add_action( 'init', array( __CLASS__, 'register_masteriyo_has_content_meta' ) );

		// Persist whether a post contains Masteriyo content at save time.
		// This drives the zero-cost Tier-2 check in masteriyo_is_masteriyo_public_page().
		add_action( 'save_post', array( __CLASS__, 'mark_page_masteriyo_content' ), 10, 2 );

		// Elementor saves documents via its own AJAX (not save_post), so update the
		// _masteriyo_has_content meta explicitly after each Elementor document save.
		add_action( 'elementor/document/after_save', array( __CLASS__, 'mark_elementor_document_content' ), 10, 2 );

		// Beaver Builder saves layouts via its own AJAX and fires this action.
		// save_post also fires for Beaver, but this makes the dependency explicit.
		add_action( 'fl_builder_after_save_layout', array( __CLASS__, 'mark_beaver_layout_content' ), 10, 3 );

		// JIT late-enqueue catch-all for FSE and Widgets
		add_filter( 'render_block', array( __CLASS__, 'late_enqueue_for_blocks' ), 10, 2 );
		add_filter( 'pre_do_shortcode_tag', array( __CLASS__, 'late_enqueue_for_shortcodes' ), 10, 2 );

		// The login form needs its submit handler wherever it renders, not only on the account page (#879).
		add_action( 'masteriyo_before_login_form_content', array( __CLASS__, 'enqueue_login_form_script' ) );
	}


	/**
	 * load editor styles for blocks
	 *
	 * @since 1.12.1 [Free]
	 */
	public static function load_editor_styles() {
		$public_style = self::get_styles( 'public' )['public'] ?? null;
		if ( ! $public_style ) {
			return;
		}
		self::enqueue_style(
			'public',
			$public_style['src'],
			$public_style['deps'] ?? array(),
			$public_style['version'] ?? false,
			$public_style['media'] ?? 'all',
			$public_style['has_rtl']
		);

		self::load_custom_inline_styles();
	}

	/**
	 * Register the _masteriyo_has_content post meta key with WordPress core.
	 *
	 * Typed registration ensures the value is sanitized to '0'/'1' by core,
	 * makes the key discoverable via WP_Meta_Query and REST schema introspection,
	 * and prevents arbitrary values being stored through the meta update path.
	 *
	 * @return void
	 */
	public static function register_masteriyo_has_content_meta() {
		// Registered without 'object_subtype' intentionally: Masteriyo shortcodes
		// and blocks can appear on any post type (pages, posts, WooCommerce products,
		// third-party CPTs), so the meta key and its sanitize callback must apply
		// globally. Scoping to a single subtype would leave other post types
		// unprotected and bypass the sanitizer on update_post_meta() calls.
		register_meta(
			'post',
			'_masteriyo_has_content',
			array(
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_has_content_meta' ),
				'auth_callback'     => '__return_false',
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sanitize callback for the _masteriyo_has_content post meta.
	 *
	 * Named method (not a closure) so it is introspectable via get_registered_meta_keys()
	 * and removable by other code via remove_filter().
	 *
	 * @param mixed $value Raw meta value.
	 *
	 * @return string '1' if truthy, '0' otherwise.
	 */
	public static function sanitize_has_content_meta( $value ) {
		return '1' === (string) $value ? '1' : '0';
	}

	/**
	 * Persist whether a post contains Masteriyo content at save time.
	 *
	 * Stores '_masteriyo_has_content' post meta ('1' or '0') so that the frontend
	 * enqueue check (masteriyo_is_masteriyo_public_page) can be a zero-cost
	 * object-cache hit instead of scanning post_content on every page load.
	 *
	 * Skips autosaves and revisions — they don't affect the published page.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 *
	 * @return void
	 */
	public static function mark_page_masteriyo_content( $post_id, \WP_Post $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$has = \masteriyo_post_has_masteriyo_content( $post );
		update_post_meta( $post_id, '_masteriyo_has_content', $has ? '1' : '0' );
	}

	/**
	 * Update _masteriyo_has_content after an Elementor document is saved.
	 *
	 * Elementor saves documents via its own AJAX (elementor/document/after_save),
	 * which does not always trigger save_post, so we update the meta flag explicitly.
	 *
	 * @param \Elementor\Core\Base\Document $document The saved document.
	 * @param array                         $data     The data that was saved.
	 *
	 * @return void
	 */
	public static function mark_elementor_document_content( $document, $data ) {
		$post_id = $document->get_main_id();
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}
		$has = \masteriyo_post_has_masteriyo_content( $post );
		update_post_meta( $post_id, '_masteriyo_has_content', $has ? '1' : '0' );
	}

	/**
	 * Update _masteriyo_has_content after a Beaver Builder layout is saved.
	 *
	 * Beaver Builder saves layouts via its own AJAX and fires fl_builder_after_save_layout.
	 * save_post also fires, but this hook makes the dependency on Beaver's save explicit.
	 *
	 * @param int   $post_id The post ID of the saved layout.
	 * @param bool  $publish Whether the layout was published.
	 * @param array $data    The layout node data.
	 *
	 * @return void
	 */
	public static function mark_beaver_layout_content( $post_id, $publish, $data ) {
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}
		$has = \masteriyo_post_has_masteriyo_content( $post );
		update_post_meta( $post_id, '_masteriyo_has_content', $has ? '1' : '0' );
	}

	/**
	 * Late enqueue assets if Masteriyo blocks render in FSE or Widget contexts.
	 *
	 * @param string $block_content The block content about to be printed.
	 * @param array  $block         The parsed block structure.
	 *
	 * @return string The unmodified block content.
	 */
	public static function late_enqueue_for_blocks( $block_content, $block ) {
		if ( isset( $block['blockName'] ) && 0 === strpos( $block['blockName'], 'masteriyo/' ) ) {
			self::force_enqueue_public_assets();
			// Self-unhook: once assets are enqueued there is no reason to run on
			// every subsequent block render — remove both catch-all filters.
			remove_filter( 'render_block', array( __CLASS__, 'late_enqueue_for_blocks' ), 10 );
			remove_filter( 'pre_do_shortcode_tag', array( __CLASS__, 'late_enqueue_for_shortcodes' ), 10 );
		}
		return $block_content;
	}

	/**
	 * Late enqueue assets if Masteriyo shortcodes process out of typical bounds.
	 *
	 * @param false|string $return Shortcode output.
	 * @param string       $tag    The shortcode tag name.
	 *
	 * @return false|string The unmodified shortcode return output.
	 */
	public static function late_enqueue_for_shortcodes( $return, $tag ) {
		if ( 0 === strpos( $tag, 'masteriyo_' ) ) {
			self::force_enqueue_public_assets();
			// Self-unhook: once assets are enqueued remove both catch-all filters.
			remove_filter( 'render_block', array( __CLASS__, 'late_enqueue_for_blocks' ), 10 );
			remove_filter( 'pre_do_shortcode_tag', array( __CLASS__, 'late_enqueue_for_shortcodes' ), 10 );
		}
		return $return;
	}

	/**
	 * Dynamically force loads the main public stylesheets.
	 *
	 * Used as a fallback during edge-case rendering cycles (like FSE template parts)
	 * to ensure styles are injected into the markup before the document body closes.
	 *
	 * @return void
	 */
	public static function force_enqueue_public_assets() {
		static $forced = false;
		if ( $forced ) {
			return;
		}
		$forced = true;

		$public_style = self::get_styles( 'public' )['public'] ?? null;
		if ( ! $public_style ) {
			return;
		}

		self::enqueue_style(
			'public',
			$public_style['src'],
			$public_style['deps'] ?? array(),
			$public_style['version'] ?? false,
			$public_style['media'] ?? 'all',
			$public_style['has_rtl']
		);
		self::load_custom_inline_styles();

		// render_block and pre_do_shortcode_tag fire during the_content(), which is
		// after wp_head() has already printed the <head>. A wp_enqueue_style() call
		// at this point queues the style but never outputs the <link> tag. Print to
		// wp_footer instead so the stylesheet still reaches the browser.
		// NOTE: This intentionally causes a brief FOUC (flash of unstyled content)
		// because the stylesheet arrives at </body> rather than in <head>. This is
		// an accepted tradeoff for the late-detect fallback path. The normal path
		// (Tiers 0-2 in masteriyo_is_masteriyo_public_page) enqueues in <head> and
		// has no FOUC. Sites that regularly hit this path should re-save their pages
		// so the _masteriyo_has_content meta is populated (Tier 2 fast-path).
		if ( did_action( 'wp_head' ) ) {
			add_action(
				'wp_footer',
				static function () {
					wp_print_styles( 'masteriyo-public' );
				},
				0
			);
		}
	}

	/**
	 * Enqueue the login form script when the form itself renders.
	 *
	 * The head-time enqueue is gated on masteriyo_is_account_page(), which cannot see a
	 * form rendered from a post, a synced pattern or a builder template. Without the
	 * script the form posts natively to the current URL and the page only reloads.
	 *
	 * @return void
	 */
	public static function enqueue_login_form_script() {
		if ( wp_script_is( 'masteriyo-login-form', 'enqueued' ) ) {
			return;
		}

		$script = self::get_scripts( 'public' )['login-form'] ?? null;

		if ( ! $script ) {
			return;
		}

		self::enqueue_script( 'login-form', $script['src'], $script['deps'], $script['version'] );

		// Localization at wp_enqueue_scripts was dropped because the handle was not registered yet.
		$localized = self::$localized_scripts['login-form'] ?? self::get_login_form_localized_script();

		if ( ! empty( $localized['name'] ) && is_array( $localized['data'] ?? null ) ) {
			\wp_localize_script( 'masteriyo-login-form', $localized['name'], $localized['data'] );
		}
	}

	/**
	 * Localized data for the login form script.
	 *
	 * @return array
	 */
	private static function get_login_form_localized_script() {
		return array(
			'name' => '_MASTERIYO_',
			'data' => array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'masteriyo_login_nonce' ),
				'labels'   => array(
					'sign_in'    => __( 'Sign In', 'learning-management-system' ),
					'signing_in' => __( 'Signing In...', 'learning-management-system' ),
				),
			),
		);
	}

	/**
	 * Initialization after WordPress is initialized.
	 *
	 * @since 1.3.0
	 */
	public static function after_wp_init() {
		self::register_block_scripts_and_styles();
		self::localize_block_scripts();
	}

	/**
	 * Get application version.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private static function get_version() {
		return Constants::get( 'MASTERIYO_VERSION' );
	}

	/**
	 * Get asset name suffix.
	 *
	 * @since 1.0.0
	 * @deprecated 1.5.35
	 *
	 * @return array
	 */
	public static function get_asset_suffix() {
		$version = Constants::get( 'MASTERIYO_VERSION' );

		if ( Constants::is_true( 'SCRIPT_DEBUG' ) ) {
			return ".{$version}";
		}
		return ".{$version}.min";
	}

	/**
	 * Get asset dependencies.
	 *
	 * @since 1.4.1
	 *
	 * @param string $asset_name
	 *
	 * @return array
	 */
	public static function get_asset_deps( $asset_name ) {
		$asset_filepath = Constants::get( 'MASTERIYO_PLUGIN_DIR' ) . "/assets/js/build/{$asset_name}.asset.php";

		if ( ! file_exists( $asset_filepath ) || ! is_readable( $asset_filepath ) ) {
			return array();
		}
		$asset = (array) require $asset_filepath;

		return masteriyo_array_get( $asset, 'dependencies', array() );
	}

	/**
	 * Initialize the scripts.`
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private static function init_scripts() {
		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

		$account_src                = self::get_asset_url( '/assets/js/build/masteriyo-account.js' );
		$backend_src                = self::get_asset_url( '/assets/js/build/masteriyo-backend.js' );
		$learn_src                  = self::get_asset_url( '/assets/js/build/masteriyo-interactive.js' );
		$single_course_src          = self::get_asset_url( '/assets/js/build/single-course' . $suffix . '.js' );
		$courses_src                = self::get_asset_url( '/assets/js/build/courses' . $suffix . '.js' );
		$admin_src                  = self::get_asset_url( '/assets/js/build/admin' . $suffix . '.js' );
		$login_form_src             = self::get_asset_url( '/assets/js/build/login-form' . $suffix . '.js' );
		$checkout_src               = self::get_asset_url( '/assets/js/build/checkout' . $suffix . '.js' );
		$ask_review_src             = self::get_asset_url( '/assets/js/build/ask-review' . $suffix . '.js' );
		$jquery_block_ui_src        = self::get_asset_url( '/assets/js/build/jquery-block-ui' . $suffix . '.js' );
		$ask_usage_tracking_src     = self::get_asset_url( '/assets/js/build/usage-tracking' . $suffix . '.js' );
		$deactivation_feedback_src  = self::get_asset_url( '/assets/js/build/deactivation-feedback' . $suffix . '.js' );
		$courses_src                = self::get_asset_url( '/assets/js/build/courses' . $suffix . '.js' );
		$swiper_src                 = plugins_url( 'libs/swiper/swiper-bundle.min.js', Constants::get( 'MASTERIYO_PLUGIN_FILE' ) );
		$categories_slider_src      = self::get_asset_url( '/assets/js/build/categories-slider' . $suffix . '.js' );
		$custom_field_src           = self::get_asset_url( '/assets/js/build/masteriyo-builder-custom-fields' . $suffix . '.js' );
		$language_hash_preserve_src = self::get_asset_url( '/assets/js/build/masteriyo-language-hash-preserver' . $suffix . '.js' );

		if ( masteriyo_is_development() ) {
			$account_src                = 'http://localhost:3000/dist/account.js';
			$backend_src                = 'http://localhost:3000/dist/backend.js';
			$learn_src                  = 'http://localhost:3000/dist/interactive.js';
			$single_course_src          = self::get_asset_url( '/assets/js/frontend/single-course.js' );
			$courses_src                = self::get_asset_url( '/assets/js/frontend/courses.js' );
			$admin_src                  = self::get_asset_url( '/assets/js/admin/admin.js' );
			$courses_src                = self::get_asset_url( '/assets/js/frontend/courses.js' );
			$login_form_src             = self::get_asset_url( '/assets/js/frontend/login-form.js' );
			$checkout_src               = self::get_asset_url( '/assets/js/frontend/checkout.js' );
			$ask_review_src             = self::get_asset_url( '/assets/js/frontend/ask-review.js' );
			$jquery_block_ui_src        = self::get_asset_url( '/assets/js/frontend/jquery-block-ui.js' );
			$ask_usage_tracking_src     = self::get_asset_url( '/assets/js/frontend/usage-tracking.js' );
			$deactivation_feedback_src  = self::get_asset_url( '/assets/js/admin/deactivation-feedback.js' );
			$categories_slider_src      = self::get_asset_url( '/assets/js/frontend/categories-slider.js' );
			$custom_field_src           = self::get_asset_url( '/assets/js/admin/masteriyo-builder-custom-fields.js' );
			$language_hash_preserve_src = self::get_asset_url( '/assets/js/admin/masteriyo-language-hash-preserver.js' );
		}

		$student_preview_banner_src = self::get_asset_url( '/assets/js/frontend/student-preview-banner.js' );

		/**
		 * Filters the scripts.
		 *
		 * @since 1.0.0
		 *
		 * @param array $scripts List of scripts.
		 */
		self::$scripts = apply_filters(
			'masteriyo_enqueue_scripts',
			array(
				'dependencies'                      => array(
					'src'      => self::get_asset_url( '/assets/js/build/masteriyo-dependencies.js' ),
					'context'  => array( 'admin', 'public' ),
					'callback' => function () {
						return masteriyo_is_production() && ( masteriyo_is_admin_page() || ( ! is_admin() && ( masteriyo_is_learn_page() || ( is_user_logged_in() && masteriyo_is_account_page() ) ) ) );
					},
				),
				// The prebuilt PDFDraft designer — an initial chunk of the backend
				// entry (the pdfdraftDesigner cache group in webpack.config.prod.js),
				// so it must load whenever the backend app does. The learn page needs
				// no enqueue: the interactive app loads the same file on demand
				// through the webpack runtime.
				'pdfdraft-designer'                 => array(
					'src'      => self::get_asset_url( '/assets/js/build/masteriyo-pdfdraft-designer.js' ),
					'deps'     => array_merge( self::get_asset_deps( 'masteriyo-pdfdraft-designer' ), array( 'lodash' ) ),
					'context'  => 'admin',
					'callback' => function () {
						return masteriyo_is_production() && masteriyo_is_admin_page();
					},
				),
				'blocks'                            => array(
					'src'           => self::get_asset_url( '/assets/js/build/blocks.js' ),
					'context'       => 'blocks',
					'deps'          => array_merge( self::get_asset_deps( 'blocks' ), array( 'jquery', 'wp-dom-ready', 'wp-hooks', 'wp-keyboard-shortcuts' ) ),
					'register_only' => true,
				),
				'admin'                             => array(
					'src'      => $admin_src,
					'deps'     => array( 'jquery' ),
					'context'  => 'admin',
					'callback' => 'masteriyo_is_admin_page',
				),
				'masteriyo-custom'                  => array(
					'src'      => $custom_field_src,
					'deps'     => array( 'jquery' ),
					'context'  => array( 'admin', 'public' ),
					'type'     => 'module',
					'callback' => function () {
						// Guard front-end checks with ! is_admin() so they don't fire on the page being edited in wp-admin.
						// masteriyo_is_single_course_page() is deliberately wider than free 2.3.2, which admits only the
						// archive and the learn page: assets/js/frontend/single-course.js reads window.customFieldRegistry
						// on the single course page and, when it is absent, polls for it every 100ms with no timeout.
						return ( ( ! is_admin() && ( masteriyo_is_courses_page() || masteriyo_is_single_course_page() || masteriyo_is_learn_page() ) ) || ( isset( $_GET['page'] ) && 'masteriyo' === $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					},
				),
				'backend'                           => array(
					'src'      => $backend_src,
					'deps'     => array_merge( self::get_asset_deps( 'masteriyo-backend' ), array( 'wp-core-data', 'wp-components', 'wp-element', 'editor', 'wp-editor', 'wp-rich-text', 'wp-format-library' ) ),
					'context'  => 'admin',
					'callback' => 'masteriyo_is_admin_page',
				),
				'masteriyo-language-hash-preserver' => array(
					'src'      => $language_hash_preserve_src,
					'deps'     => array( 'jquery' ),
					'context'  => array( 'admin', 'public' ),
					'type'     => 'module',
					'callback' => function () {
						$is_masteriyo =
							( ! is_admin() && (
								( function_exists( 'masteriyo_is_courses_page' ) && masteriyo_is_courses_page() ) ||
								( function_exists( 'masteriyo_is_learn_page' ) && masteriyo_is_learn_page() ) ||
								( function_exists( 'masteriyo_is_account_page' ) && masteriyo_is_account_page() )
							) ) ||
							( isset( $_GET['page'] ) && 'trp-edit-translation=true' === $_GET['page'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

						$is_translatepress_active = defined( 'TRP_PLUGIN_VERSION' );

						return $is_masteriyo && $is_translatepress_active;
					},
				),
				// Always registered (register_only) so any script that lists masteriyo-jquery-block-ui
				// as a dep doesn't trigger WP 6.9.1's dependency validation notice. Enqueued
				// conditionally by enqueue_jquery_block_ui() via a separate wp_enqueue_scripts hook.
				'jquery-block-ui'                   => array(
					'src'           => $jquery_block_ui_src,
					'version'       => self::get_version(),
					'context'       => 'public',
					'register_only' => true,
				),
				'single-course'                     => array(
					'src'      => $single_course_src,
					'deps'     => array( 'jquery' ),
					'context'  => 'public',
					'callback' => function () {
						return masteriyo_is_single_course_page() || isset( $_GET['masteriyo-load-single-course-js'] ) || is_masteriyo_block(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					},
				),
				'student-preview-banner'            => array(
					'src'      => $student_preview_banner_src,
					'deps'     => array(),
					'context'  => 'public',
					'callback' => static function () {
						return masteriyo_validate_preview_originator_cookie() !== null;
					},
				),
				'courses'                           => array(
					'src'      => $courses_src,
					'deps'     => array( 'jquery', 'masteriyo-jquery-block-ui' ),
					'context'  => 'public',
					'callback' => function () {
						return masteriyo_is_courses_page() || isset( $_GET['masteriyo-load-courses-js'] ) || ScriptStyle::current_page_has_elementor_course_list_widget() || ScriptStyle::current_page_has_divi_course_list_module(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					},
				),
				'account'                           => array(
					'src'      => $account_src,
					'deps'     => array_merge( self::get_asset_deps( 'masteriyo-backend' ), array( 'wp-core-data', 'wp-components', 'wp-element' ) ),
					'version'  => self::get_version(),
					'context'  => 'public',
					'callback' => function () {
						return is_user_logged_in() && masteriyo_is_account_page();
					},
				),
				'login-form'                        => array(
					'src'      => $login_form_src,
					'deps'     => array( 'jquery' ),
					'version'  => self::get_version(),
					'context'  => 'public',
					'callback' => function() {
						return masteriyo_is_load_login_form_assets() ||
						( ! is_user_logged_in() && masteriyo_get_setting( 'single_course.display.course_visibility' ) );
					},
				),
				'checkout'                          => array(
					'src'      => $checkout_src,
					'deps'     => array( 'jquery', 'masteriyo-jquery-block-ui' ),
					'version'  => self::get_version(),
					'context'  => 'public',
					'callback' => 'masteriyo_is_checkout_page',
				),
				'ask-review'                        => array(
					'src'      => $ask_review_src,
					'deps'     => array( 'jquery' ),
					'version'  => self::get_version(),
					'context'  => 'admin',
					'callback' => 'masteriyo_is_show_review_notice',
				),
				'learn'                             => array(
					'src'      => $learn_src,
					'deps'     => array_merge( self::get_asset_deps( 'masteriyo-interactive' ), array( 'wp-media-utils', 'wp-core-data', 'wp-components', 'wp-element', 'wp-editor', 'wp-rich-text', 'wp-format-library' ) ),
					'version'  => self::get_version(),
					'context'  => 'public',
					'callback' => 'masteriyo_is_learn_page',
				),

				'ask-usage-tracking'                => array(
					'src'      => $ask_usage_tracking_src,
					'deps'     => array( 'jquery' ),
					'version'  => self::get_version(),
					'context'  => 'admin',
					'callback' => function () {
						return masteriyo_show_usage_tracking_notice();
					},
				),
				'swiper'                            => array(
					'src'      => $swiper_src,
					'deps'     => array( 'jquery' ),
					'version'  => self::get_version(),
					'context'  => 'public',
					'callback' => function () {
						return masteriyo_is_slider_enabled();
					},
				),
				'categories-slider'                 => array(
					'src'      => $categories_slider_src,
					'deps'     => array( 'jquery' ),
					'version'  => self::get_version(),
					'context'  => 'public',
					'callback' => function () {
						return masteriyo_is_categories_slider_enabled();
					},
				),
				'masteriyo-single-course'           => array(
					'src'      => $single_course_src,
					'deps'     => array( 'jquery' ),
					'context'  => 'public',
					'callback' => function () {
						return masteriyo_is_single_page_contains_block();
					},
				),
				'masteriyo-ask-review'              => array(
					'src'      => $ask_review_src,
					'deps'     => array( 'jquery' ),
					'version'  => self::get_version(),
					'context'  => 'public',
					'callback' => function () {
						return masteriyo_is_single_page_contains_block();
					},
				),
				'masteriyo-courses'                 => array(
					'src'      => $courses_src,
					'deps'     => array( 'jquery' ),
					'context'  => 'public',
					'callback' => function () {
							return masteriyo_is_single_page_contains_block();
					},
				),
			)
		);
	}

	/**
	 * Initialize the styles.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private static function init_styles() {
		/**
		 * Filters the styles.
		 *
		 * @since 1.0.0
		 *
		 * @param array $styles List of styles.
		 */
		self::$styles = apply_filters(
			'masteriyo_enqueue_styles',
			array(
				'public'                 => array(
					'src'      => self::get_asset_url( '/assets/css/public.css' ),
					'has_rtl'  => false,
					'context'  => 'public',
					'callback' => 'masteriyo_is_masteriyo_public_page',
				),
				// The course player's self-hosted mono (IBM Plex Mono).
				'learn-fonts'            => array(
					'src'      => self::get_asset_url( '/assets/css/learn-fonts.css' ),
					'has_rtl'  => false,
					'context'  => 'public',
					'callback' => 'masteriyo_is_learn_page',
				),
				'dependencies'           => array(
					'src'      => self::get_asset_url( '/assets/js/build/masteriyo-dependencies.css' ),
					'has_rtl'  => false,
					'context'  => array( 'admin', 'public' ),
					'callback' => function () {
						return masteriyo_is_production() && ( masteriyo_is_admin_page() || ( ! is_admin() && ( ( is_user_logged_in() && masteriyo_is_account_page() ) || masteriyo_is_learn_page() ) ) );
					},
				),
				'block'                  => array(
					'src'      => self::get_asset_url( '/assets/css/block.css' ),
					'has_rtl'  => false,
					'context'  => 'admin',
					'callback' => function () {
						$screen = get_current_screen();

						return $screen && ( $screen->is_block_editor() || 'customize' === $screen->id );
					},
				),
				'review-notice'          => array(
					'src'      => self::get_asset_url( '/assets/css/review-notice.css' ),
					'has_rtl'  => false,
					'context'  => 'admin',
					'callback' => 'masteriyo_is_show_review_notice',
				),
				'allow-usage-notice'     => array(
					'src'      => self::get_asset_url( '/assets/css/allow-usage-notice.css' ),
					'has_rtl'  => false,
					'context'  => 'admin',
					'callback' => function () {
						return masteriyo_show_usage_tracking_notice();
					},
				),
				'deactivation-feedback'  => array(
					'src'      => self::get_asset_url( '/assets/css/deactivation-feedback.css' ),
					'has_rtl'  => false,
					'context'  => 'admin',
					'callback' => function () {
						$screen = get_current_screen();

						return $screen && in_array( $screen->id, array( 'plugins', 'plugins-network' ), true );
					},
				),
				'swiper'                 => array(
					'src'      => plugins_url( 'libs/swiper/swiper-bundle.min.css', Constants::get( 'MASTERIYO_PLUGIN_FILE' ) ),
					'has_rtl'  => false,
					'context'  => 'public',
					'callback' => function () {
						return masteriyo_is_slider_enabled();
					},
				),
				'student-preview-banner' => array(
					'src'      => self::get_asset_url( '/assets/css/student-preview-banner.css' ),
					'has_rtl'  => false,
					'context'  => 'public',
					'callback' => static function () {
						return masteriyo_validate_preview_originator_cookie() !== null;
					},
				),
			)
		);
	}

	/**
	 * Get styles according to context.
	 *
	 * @since 1.0.0
	 *
	 * @param string $context Style/Script context (admin, public  none, etc.)
	 *
	 * @return array
	 */
	public static function get_styles( $context ) {
		// Set default values.
		$styles = array_map(
			function ( $style ) {
				return array_replace_recursive( self::get_default_style_options(), $style );
			},
			self::$styles
		);

		// Filter according to admin or public static context.
		$styles = array_filter(
			$styles,
			function ( $style ) use ( $context ) {
				return in_array( $context, (array) $style['context'], true );
			}
		);

		return $styles;
	}

	/**
	 * Get scripts.
	 *
	 * @since 1.0.0
	 *
	 * @param string $context Script context. (admin, public,static  none).
	 *
	 * @return array
	 */
	public static function get_scripts( $context ) {
		// Set default values.
		$scripts = array_map(
			function ( $script ) {
				return array_replace_recursive( self::get_default_script_options(), $script );
			},
			self::$scripts
		);

		// Filter according to admin or public static context.
		$scripts = array_filter(
			$scripts,
			function ( $script ) use ( $context ) {
				return in_array( $context, (array) $script['context'], true );
			}
		);

		return $scripts;
	}

	/**
	 * Default script options.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function get_default_script_options() {
		/**
		 * Filters the default options for a script.
		 *
		 * @since 1.0.0
		 *
		 * @param array $options The default options.
		 */
		return apply_filters(
			'masteriyo_get_default_script_options',
			array(
				'src'           => '',
				'deps'          => array( 'jquery' ),
				'version'       => self::get_version(),
				'context'       => 'none',
				'in_footer'     => true,
				'register_only' => false,
				'callback'      => '',
				'type'          => '',
			)
		);
	}

	/**
	 * Default style options.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function get_default_style_options() {
		/**
		 * Filters the default options for a style.
		 *
		 * @since 1.0.0
		 *
		 * @param array $options The default options.
		 */
		return apply_filters(
			'masteriyo_get_default_style_options',
			array(
				'src'           => '',
				'deps'          => array(),
				'version'       => self::get_version(),
				'media'         => 'all',
				'has_rtl'       => false,
				'context'       => array( 'none' ),
				'in_footer'     => true,
				'register_only' => false,
				'callback'      => '',
			)
		);
	}

	/**
	 * Return asset URL.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path Assets path.
	 *
	 * @return string
	 */
	private static function get_asset_url( $path ) {
		/**
		 * Filters asset URL.
		 *
		 * @since 1.0.0
		 *
		 * @param string $url The asset URL.
		 * @param string $path The relative path to the plugin directory.
		 */
		return apply_filters( 'masteriyo_get_asset_url', plugins_url( $path, Constants::get( 'MASTERIYO_PLUGIN_FILE' ) ), $path );
	}

	/**
	 * Whether the current page has a masteriyo-course-list Elementor widget (memoized).
	 *
	 * Reads _elementor_data post meta and searches for the masteriyo-course-list
	 * widget name so the courses script is only enqueued on pages that need it.
	 *
	 * @return bool
	 */
	public static function current_page_has_elementor_course_list_widget() {
		static $has_widget = null;

		if ( null !== $has_widget ) {
			return $has_widget;
		}

		$has_widget = false;
		$post_id    = get_queried_object_id();

		if ( ! $post_id ) {
			return $has_widget;
		}

		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );

		if ( empty( $elementor_data ) ) {
			return $has_widget;
		}

		$data = is_array( $elementor_data ) ? $elementor_data : json_decode( $elementor_data, true );

		if ( ! is_array( $data ) ) {
			return $has_widget;
		}

		$has_widget = self::elementor_elements_contain_widget( $data, 'masteriyo-course-list' );

		return $has_widget;
	}

	/**
	 * Whether the current page has a Masteriyo Course List Divi module (memoized per post) — covers the Divi 4 shortcode and the native Divi 5 block, both just a scan of the queried post's content.
	 *
	 * @return bool
	 */
	public static function current_page_has_divi_course_list_module(): bool {
		// Keyed by post: a bare memoized boolean would carry one post's answer over to another.
		static $has_module = array();

		$post_id = get_queried_object_id();

		if ( ! $post_id ) {
			return false;
		}

		if ( isset( $has_module[ $post_id ] ) ) {
			return $has_module[ $post_id ];
		}

		$content = get_post_field( 'post_content', $post_id );

		$has_module[ $post_id ] = is_string( $content ) && ( has_shortcode( $content, 'masteriyo_course_list' ) || has_block( 'masteriyo/course-list', $content ) );

		return $has_module[ $post_id ];
	}

	/**
	 * Recursively check whether any element in Elementor data uses the given widget type.
	 *
	 * @param array  $elements    Decoded Elementor elements array.
	 * @param string $widget_type Widget type slug to search for.
	 * @return bool
	 */
	private static function elementor_elements_contain_widget( array $elements, string $widget_type ): bool {
		foreach ( $elements as $element ) {
			if ( isset( $element['widgetType'] ) && $widget_type === $element['widgetType'] ) {
				return true;
			}
			if ( ! empty( $element['elements'] ) && self::elementor_elements_contain_widget( $element['elements'], $widget_type ) ) {
				return true;
			}
		}
		return false;
	}


	/**
	 * Register a script for use.
	 *
	 * @since 1.0.0
	 *
	 * @uses   wp_register_script()
	 * @param  string   $handle    Name of the script. Should be unique.
	 * @param  string   $path      Full URL of the script, or path of the script relative to the WordPress root directory.
	 * @param  string[] $deps      An array of registered script handles this script depends on.
	 * @param  string   $version   String specifying script version number, if it has one, which is added to the URL as a query string for cache busting purposes. If version is set to false, a version number is automatically added equal to current installed WordPress version. If set to null, no version is added.
	 * @param  boolean  $in_footer Whether to enqueue the script before </body> instead of in the <head>. Default 'false'.
	 */
	private static function register_script( $handle, $path, $deps = array( 'jquery' ), $version = '', $in_footer = true ) {
		wp_register_script( "masteriyo-{$handle}", $path, $deps, $version, $in_footer );
	}

	/**
	 * Register and enqueue a script for use.
	 *
	 * @since 1.0.0
	 *
	 * @uses   wp_enqueue_script()
	 * @param  string   $handle    Name of the script. Should be unique.
	 * @param  string   $path      Full URL of the script, or path of the script relative to the WordPress root directory.
	 * @param  string[] $deps      An array of registered script handles this script depends on.
	 * @param  string   $version   String specifying script version number, if it has one, which is added to the URL as a query string for cache busting purposes. If version is set to false, a version number is automatically added equal to current installed WordPress version. If set to null, no version is added.
	 * @param  boolean  $in_footer Whether to enqueue the script before </body> instead of in the <head>. Default 'false'.
	 */
	private static function enqueue_script( $handle, $path = '', $deps = array( 'jquery' ), $version = '', $in_footer = true ) {
		if ( ! in_array( $handle, self::$scripts, true ) && $path ) {
			wp_register_script( "masteriyo-{$handle}", $path, $deps, $version, $in_footer );
		}
		wp_enqueue_script( "masteriyo-{$handle}" );
	}

	/**
	 * Register a style for use.
	 *
	 *
	 * @since 1.0.0
	 *
	 * @uses   wp_register_style()
	 * @param  string   $handle  Name of the stylesheet. Should be unique.
	 * @param  string   $path    Full URL of the stylesheet, or path of the stylesheet relative to the WordPress root directory.
	 * @param  string[] $deps    An array of registered stylesheet handles this stylesheet depends on.
	 * @param  string   $version String specifying stylesheet version number, if it has one, which is added to the URL as a query string for cache busting purposes. If version is set to false, a version number is automatically added equal to current installed WordPress version. If set to null, no version is added.
	 * @param  string   $media   The media for which this stylesheet has been defined. Accepts media types like 'all', 'print' and 'screen', or media queries like '( orientation: portrait )' and '( max-width: 640px )'.
	 * @param  boolean  $has_rtl If has RTL version to load too.
	 */
	private static function register_style( $handle, $path, $deps = array(), $version = '', $media = 'all', $has_rtl = false ) {
		if ( ! isset( self::$styles[ $handle ] ) ) {
			self::$styles[ $handle ] = array(
				'src'     => $path,
				'deps'    => $deps,
				'version' => $version,
				'media'   => $media,
				'has_rtl' => $has_rtl,
			);
		}
		wp_register_style( "masteriyo-{$handle}", $path, $deps, $version, $media );

		if ( $has_rtl ) {
			wp_style_add_data( "masteriyo-{$handle}", 'rtl', 'replace' );
		}
	}

	/**
	 * Register and enqueue a styles for use.
	 *
	 * @since 1.0.0
	 *
	 * @uses   wp_enqueue_style()
	 * @param  string   $handle  Name of the stylesheet. Should be unique.
	 * @param  string   $path    Full URL of the stylesheet, or path of the stylesheet relative to the WordPress root directory.
	 * @param  string[] $deps    An array of registered stylesheet handles this stylesheet depends on.
	 * @param  string   $version String specifying stylesheet version number, if it has one, which is added to the URL as a query string for cache busting purposes. If version is set to false, a version number is automatically added equal to current installed WordPress version. If set to null, no version is added.
	 * @param  string   $media   The media for which this stylesheet has been defined. Accepts media types like 'all', 'print' and 'screen', or media queries like '( orientation: portrait )' and '( max-width: 640px )'.
	 * @param  boolean  $has_rtl If has RTL version to load too.
	 */
	private static function enqueue_style( $handle, $path = '', $deps = array(), $version = '', $media = 'all', $has_rtl = false ) {
		if ( ! in_array( $handle, self::$styles, true ) && $path ) {
			self::register_style( $handle, $path, $deps, $version, $media, $has_rtl );
		}
		wp_enqueue_style( "masteriyo-{$handle}" );
	}

	/**
	 * Conditionally enqueue jquery-block-ui.
	 *
	 * The handle is always registered via register_only so dependent scripts (courses,
	 * checkout) never trigger WP 6.9.1 dep-validation notices. This method handles
	 * the conditional enqueue separately.
	 */
	public static function enqueue_jquery_block_ui() {
		$should_enqueue = masteriyo_is_checkout_page() ||
			is_post_type_archive( PostType::COURSE ) ||
			masteriyo_is_courses_page() ||
			( function_exists( 'masteriyo_is_valid_public_profile_plain_slug' ) && masteriyo_is_valid_public_profile_plain_slug() ) ||
			self::current_page_has_elementor_course_list_widget() ||
			self::current_page_has_divi_course_list_module();

		if ( $should_enqueue ) {
			wp_enqueue_script( 'masteriyo-jquery-block-ui' );
		}
	}

	/**
	 * Load public static scripts and styles.
	 *
	 * @since 1.0.0
	 */
	public static function load_public_scripts_styles() {
		$scripts = self::get_scripts( 'public' );
		$styles  = self::get_styles( 'public' );

		foreach ( $scripts as $handle => $script ) {
			if ( true === (bool) $script['register_only'] ) {
				self::register_script( $handle, $script['src'], $script['deps'], $script['version'] );
				continue;
			}

			if ( empty( $script['callback'] ) ) {
				self::enqueue_script( $handle, $script['src'], $script['deps'], $script['version'] );
			} elseif ( is_callable( $script['callback'] ) && call_user_func_array( $script['callback'], array() ) ) {
				self::enqueue_script( $handle, $script['src'], $script['deps'], $script['version'] );
			}
		}

		foreach ( $styles as $handle => $style ) {
			if ( true === (bool) $style['register_only'] ) {
				self::register_style( $handle, $style['src'], $style['deps'], $style['version'], $style['media'], $style['has_rtl'] );
				continue;
			}

			if ( empty( $style['callback'] ) ) {
				self::enqueue_style( $handle, $style['src'], $style['deps'], $style['version'], $style['media'], $style['has_rtl'] );
			} elseif ( is_callable( $style['callback'] ) && call_user_func_array( $style['callback'], array() ) ) {
				self::enqueue_style( $handle, $style['src'], $style['deps'], $style['version'], $style['media'], $style['has_rtl'] );
			}
			if ( isset( $style['type'] ) && 'module' === $style['type'] ) {
				add_filter(
					'script_loader_tag',
					function ( $tag, $tag_handle ) use ( $handle ) {
						if ( $tag_handle === $handle ) {
							return str_replace( 'src', 'type="module" src', $tag );
						}
						return $tag;
					},
					10,
					2
				);
			}
		}

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'masteriyo-learn', 'learning-management-system', Constants::get( 'MASTERIYO_LANGUAGES' ) );
			wp_set_script_translations( 'masteriyo-account', 'learning-management-system', Constants::get( 'MASTERIYO_LANGUAGES' ) );
		}

		self::load_custom_inline_styles();
		self::load_block_styles();

		// Load dashicons in frontend.
		wp_enqueue_style( 'dashicons' );
	}

	/**
	 * Load inline custom colors.
	 *
	 * @since 1.0.4
	 */
	public static function load_custom_inline_styles() {
		$primary_color = masteriyo_get_setting( 'general.styling.primary_color' );

		$button_color = masteriyo_get_setting( 'general.styling.button_color' );

		$button_hover_color = masteriyo_get_setting( 'general.styling.button_hover_color' );

		// Bail early if the primary color is not set.
		if ( empty( trim( $primary_color ) ) ) {
			return;
		}

		$primary_light = masteriyo_color_luminance( $primary_color, 0.3 );
		$primary_dark  = masteriyo_color_luminance( $primary_color, -0.05 );
		$primary_ink = masteriyo_color_luminance( $primary_color, -0.8 );

		// --masteriyo-color-btn-blue-hover is read by the theme-compatibility stylesheets
		// (astra, divi, hello-elementor, twentytwenty*) AND by the core course-list and
		// single-course pages; none of them ever reads --masteriyo-button-primary-hover.
		// Deriving it from the button colour when one is set is what makes the button
		// colour setting reach any of them at all. strval() rather than a ?? '' at the
		// assignment: null is not the only non-string trim() would reject.
		$btn_blue_hover = trim( strval( $button_color ) )
			? masteriyo_color_luminance( $button_color, 0.3 )
			: $primary_light;

		$custom_css = "
			:root {
				--masteriyo-color-primary: $primary_color;
				--masteriyo-color-primary-light: $primary_light;
				--masteriyo-color-primary-dark: $primary_dark;
				--masteriyo-color-primary-ink: $primary_ink;
				--masteriyo-color-btn-blue-hover: $btn_blue_hover;
				--masteriyo-button-primary: $button_color;
				--masteriyo-button-primary-hover: $button_hover_color;
			}
		";
		wp_add_inline_style( 'masteriyo-public', $custom_css );

		// Fixes adminbar issue on learn page. @see https://wordpress.org/support/topic/course-lesson-page-mobile-responsiveness/
		$custom_css = '
			@media screen and (max-width: 600px){
				.masteriyo-interactive-page #wpadminbar {
					position: fixed;
				}
			}
		';
		wp_add_inline_style( 'admin-bar', $custom_css );

		// Fixes adminbar issue on user account page.
		$custom_css = '
			@media screen and (max-width: 600px){
				.masteriyo-account-page #wpadminbar {
					position: fixed;
				}
			}
		';
		wp_add_inline_style( 'admin-bar', $custom_css );
	}

	/**
	 * Load custom inline styles on admin page.
	 *
	 * @since 1.5.0
	 *
	 * @return void
	 */
	public static function load_custom_admin_inline_styles() {
		if ( ! current_user_can( 'manage_masteriyo_settings' ) ) {
			return;
		}

		$custom_css = '
				#toplevel_page_masteriyo ul.wp-submenu li:last-child a {
						color: #27e527 !important;
				}';

		wp_add_inline_style( 'masteriyo-dependencies', $custom_css );
	}

	/**
	 * Load block styles.
	 *
	 * @since 1.3.0
	 */
	public static function load_block_styles() {
		$post_id = get_the_ID();

		if ( empty( $post_id ) ) {
			return;
		}

		wp_add_inline_style( 'masteriyo-public', masteriyo_get_setting( 'general.widgets_css' ) );

		$css = get_post_meta( $post_id, '_masteriyo_css', true );

		if ( empty( $css ) ) {
			return;
		}
		$css = wp_strip_all_tags( $css );
		$css = sanitize_textarea_field( $css );
		wp_add_inline_style( 'masteriyo-public', $css );
	}

	/**
	 * Register block scripts and styles.
	 *
	 * @since 1.3.0
	 */
	public static function register_block_scripts_and_styles() {
		global $pagenow;

		if ( ( is_admin() && 'widgets.php' === $pagenow ) ) {
			return;
		}

		$scripts = self::get_scripts( 'blocks' );
		$styles  = self::get_styles( 'blocks' );

		foreach ( $scripts as $handle => $script ) {
			if ( true === (bool) $script['register_only'] ) {
				self::register_script( $handle, $script['src'], $script['deps'], $script['version'] );
				continue;
			}

			if ( empty( $script['callback'] ) ) {
				self::enqueue_script( $handle, $script['src'], $script['deps'], $script['version'] );
			} elseif ( is_callable( $script['callback'] ) && call_user_func_array( $script['callback'], array() ) ) {
				self::enqueue_script( $handle, $script['src'], $script['deps'], $script['version'] );
			}
		}

		foreach ( $styles as $handle => $style ) {
			if ( true === (bool) $style['register_only'] ) {
				self::register_style( $handle, $style['src'], $style['deps'], $style['version'], $style['media'], $style['has_rtl'] );
				continue;
			}

			if ( empty( $style['callback'] ) ) {
				self::enqueue_style( $handle, $style['src'], $style['deps'], $style['version'], $style['media'], $style['has_rtl'] );
			} elseif ( is_callable( $style['callback'] ) && call_user_func_array( $style['callback'], array() ) ) {
				self::enqueue_style( $handle, $style['src'], $style['deps'], $style['version'], $style['media'], $style['has_rtl'] );
			}
		}

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'masteriyo-blocks', 'learning-management-system', Constants::get( 'MASTERIYO_LANGUAGES' ) );
		}
	}

	/**
	 * Localize block scripts.
	 *
	 * @since 1.3.0
	 */
	public static function localize_block_scripts() {
		global $pagenow;
		$args       = array(
			'order'   => 'ASC',
			'orderby' => 'name',
			'number'  => '',
		);
		$query      = new CourseCategoryQuery( $args );
		$categories = $query->get_categories();

		/**
		 * Filters the localized gutenberg block scripts.
		 *
		 * @since 1.3.0
		 *
		 * @param array $scripts The localized scripts.
		 */
		self::$localized_scripts = apply_filters(
			'masteriyo_localized_block_scripts',
			array(
				'blocks' => array(
					'name' => '_MASTERIYO_BLOCKS_DATA_',
					'data' => array(
						'categories'      => array_map(
							function ( $category ) {
								return $category->get_data();
							},
							$categories
						),
						'isWidgetsEditor' => 'widgets.php' === $pagenow ? 'yes' : 'no',
						'isCustomizer'    => 'customize.php' === $pagenow ? 'yes' : 'no',
					),
				),
			)
		);

		foreach ( self::$localized_scripts as $handle => $script ) {
			if (
			! is_array( $script )
			|| empty( $script['name'] )
			|| ! isset( $script['data'] )
			|| ! is_array( $script['data'] )
			) {
				continue;
			}
			\wp_localize_script( "masteriyo-{$handle}", $script['name'], $script['data'] );
		}
	}

	/**
	 * Load public static scripts and styles.
	 *
	 * @since 1.0.0
	 */
	public static function load_admin_scripts_styles() {
		$scripts = self::get_scripts( 'admin' );
		$styles  = self::get_styles( 'admin' );

		global $post;

		if ( masteriyo_is_admin_page() ) {
			wp_enqueue_style( 'wp-edit-post' );
			wp_enqueue_style( 'wp-format-library' );
			wp_tinymce_inline_scripts();

			/*
			 * The standalone editor's canvas renders inline, so it is styled by
			 * whatever is enqueued here — there is no iframe for WordPress to
			 * inject editor assets into. Firing the hook is what puts the
			 * theme's editor styles and the plugin's own block styles on the
			 * page; `classic-theme-styles` is core's, not on that hook.
			 *
			 * Contributors routinely guard the hook on
			 * get_current_screen()->is_block_editor, which is false here. Claim
			 * it only while the hook runs: left set, admin-header.php derives
			 * body classes from it and would restyle the whole dashboard.
			 */
			wp_enqueue_style( 'classic-theme-styles' );

			$screen           = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$was_block_editor = $screen ? $screen->is_block_editor() : null;

			if ( $screen ) {
				$screen->is_block_editor( true );
			}

			do_action( 'enqueue_block_editor_assets' );

			if ( $screen ) {
				$screen->is_block_editor( (bool) $was_block_editor );
			}

			wp_add_inline_style( 'wp-edit-post', 'html.wp-toolbar { background-color: #F7FAFC; }' );

			if ( isset( $post ) ) {
				wp_add_inline_script(
					'wp-blocks',
					sprintf( 'wp.blocks.setCategories( %s );', wp_json_encode( get_block_categories( $post ) ) ),
					'after'
				);
			}
		}

		foreach ( $scripts as $handle => $script ) {
			if ( true === (bool) $script['register_only'] ) {
				self::register_script( $handle, $script['src'], $script['deps'], $script['version'] );
				continue;
			}

			if ( empty( $script['callback'] ) || ( is_callable( $script['callback'] ) && call_user_func( $script['callback'] ) ) ) {
				self::enqueue_script( $handle, $script['src'], $script['deps'], $script['version'] );
			}
		}

		foreach ( $styles as $handle => $style ) {
			if ( true === (bool) $style['register_only'] ) {
				self::register_style( $handle, $style['src'], $style['deps'], $style['version'], $style['media'], $style['has_rtl'] );
				continue;
			}

			if ( empty( $style['callback'] ) || ( is_callable( $style['callback'] ) && call_user_func( $style['callback'] ) ) ) {
				self::enqueue_style( $handle, $style['src'], $style['deps'], $style['version'], $style['media'], $style['has_rtl'] );
			}
		}

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'masteriyo-admin', 'learning-management-system', Constants::get( 'MASTERIYO_LANGUAGES' ) );
			wp_set_script_translations( 'masteriyo-backend', 'learning-management-system', Constants::get( 'MASTERIYO_LANGUAGES' ) );
		}
	}

	/**
	 * Load admin localized scripts.
	 *
	 * @since 1.0.0
	 */
	public static function load_admin_localized_scripts() {
		$courses_page = get_post( masteriyo_get_page_id( 'courses' ) );
		$courses_slug = ! is_null( $courses_page ) ? $courses_page->post_name : '';

		$account_page = get_post( masteriyo_get_page_id( 'account' ) );
		$account_slug = ! is_null( $account_page ) ? $account_page->post_name : '';

		$checkout_page = get_post( masteriyo_get_page_id( 'checkout' ) );
		$checkout_slug = ! is_null( $checkout_page ) ? $checkout_page->post_name : '';

		$user                 = masteriyo_get_current_user();
		$allowed_plugin_slugs = array(
			'everest-forms/everest-forms.php',
			'blockart-blocks/blockart.php',
			'user-registration/user-registration.php',
			'magazine-blocks/magazine-blocks.php',
			'h5p/h5p.php',
		);

		$installed_plugin_slugs = array_keys( get_plugins() );
		$installed_theme_slugs  = array_keys( wp_get_themes() );
		$current_theme          = get_stylesheet();
		$openai_models          = masteriyo_openai_models();

		/**
		 * Filters the localized admin scripts.
		 *
		 * @since 1.0.0
		 *
		 * @param array $scripts The localized scripts.
		 */
		self::$localized_scripts = apply_filters(
			'masteriyo_localized_admin_scripts',
			array(
				'backend'               => array(
					'name' => '_MASTERIYO_',
					'data' => array(
						'version'                      => masteriyo_get_version(),
						'adminUrl'                     => get_admin_url(),
						'rootApiUrl'                   => esc_url_raw( untrailingslashit( rest_url() ) ),
						'current_user_id'              => get_current_user_id(),
						'nonce'                        => wp_create_nonce( 'wp_rest' ),
						'review_notice_nonce'          => wp_create_nonce( 'masteriyo_review_notice_nonce' ),
						'allow_usage_notice_nonce'     => wp_create_nonce( 'masteriyo_allow_usage_notice_nonce' ),
						'ajax_url'                     => admin_url( 'admin-ajax.php' ),
						'home_url'                     => home_url(),
						'pageSlugs'                    => array(
							'courses'  => $courses_slug,
							'account'  => $account_slug,
							'checkout' => $checkout_slug,
						),
						'permalinkStructure'           => get_option( 'permalink_structure' ),
						'currency'                     => array(
							'code'               => masteriyo_get_currency(),
							'symbol'             => html_entity_decode( masteriyo_get_currency_symbol( masteriyo_get_currency() ) ),
							'position'           => masteriyo_get_setting( 'payments.currency.currency_position' ),
							'thousandsSeparator' => masteriyo_get_price_thousand_separator(),
						),
						'currencies'                   => masteriyo_get_currencies_array(),
						'allPages'                     => masteriyo_get_all_pages(),
						'imageSizes'                   => get_intermediate_image_sizes(),
						'countries'                    => masteriyo_get_countries(),
						'states'                       => masteriyo_get_states(),
						'show_review_notice'           => masteriyo_bool_to_string( masteriyo_is_show_review_notice() ),
						'show_allow_usage_notice'      => masteriyo_bool_to_string( masteriyo_show_usage_tracking_notice() ),
						'navMenuNotice'                => array(
							'show'         => masteriyo_bool_to_string( current_user_can( 'edit_theme_options' ) && ! get_user_meta( get_current_user_id(), \Masteriyo\NavMenu\NavMenu::DISMISS_META_KEY, true ) && ! \Masteriyo\NavMenu\NavMenu::has_used_menus() ),
							'menusUrl'     => ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() )
								? admin_url( 'site-editor.php?path=/navigation' )
								: admin_url( 'nav-menus.php#masteriyo-nav-link' ),
							'isBlockTheme' => masteriyo_bool_to_string( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ),
						),
						'total_posts'                  => count_user_posts( get_current_user_id() ),
						'settings'                     => masteriyo_get_setting( 'general' ),
						'current_user'                 => $user ? masteriyo_array_except( $user->get_data(), array( 'password' ) ) : null,
						'canDeleteCourseCategories'    => masteriyo_bool_to_string( current_user_can( 'delete_course_categories' ) ),
						'isOpenAIKeyFound'             => masteriyo_bool_to_string( masteriyo_ai()->is_configured() ),
						'isOpenAIEnabled'              => masteriyo_bool_to_string( masteriyo_get_setting( 'advance.openai.enable' ) ? true : false ),
						'isAIGradingFeedbackEnabled'   => masteriyo_bool_to_string( masteriyo_get_setting( 'advance.openai.grading_feedback' ) ? true : false ),
						'openAIDefaultModel'           => masteriyo_openai_default_model(),
						'openAIModels'                 => array_map(
							function ( $id, $entry ) {
								return array(
									'id'      => $id,
									'label'   => isset( $entry['label'] ) ? $entry['label'] : $id,
									'efforts' => isset( $entry['efforts'] ) ? array_values( (array) $entry['efforts'] ) : array(),
								);
							},
							array_keys( $openai_models ),
							array_values( $openai_models )
						),
						'singleCourseTemplates'        => array(),
						'courseArchiveTemplates'       => array(),
						'onBoardingPageUrl'            => admin_url( 'index.php?page=masteriyo-onboard' ),
						'isCurrentUserAdmin'           => masteriyo_bool_to_string( masteriyo_is_current_user_admin() ),
						'isCurrentUserInstructor'      => masteriyo_bool_to_string( masteriyo_current_user_has_instructor_role() ),
						'canManageEnrollments'         => masteriyo_bool_to_string( current_user_can( 'manage_masteriyo_enrollments' ) ),
						'canManageSettings'            => masteriyo_bool_to_string( current_user_can( 'manage_options' ) || current_user_can( 'manage_masteriyo_settings' ) ),
						// The Analytics dashboard's default card selection reads this to avoid leading with revenue on a site with no evidence of selling.
						'isCommerceEnabled'            => masteriyo_bool_to_string( masteriyo_commerce_enabled() ),
						'editorStyles'                 => function_exists( 'get_block_editor_theme_styles' ) && masteriyo_is_admin_page() ? get_block_editor_theme_styles() : (object) array(),
						'editorSettings'               => function_exists( 'get_block_editor_settings' ) && masteriyo_is_admin_page() ? get_block_editor_settings( array(), new \WP_Block_Editor_Context() ) : (object) array(),
						'defaultEditor'                => masteriyo_get_setting( 'advance.editor.default_editor' ),
						'courseOverviewEditor'         => masteriyo_get_course_overview_editor(),
						'dashboard'                    => array(
							'plugins' => array_reduce(
								$allowed_plugin_slugs,
								function ( $acc, $curr ) use ( $installed_plugin_slugs ) {
									if ( in_array( $curr, $installed_plugin_slugs, true ) ) {

										if ( is_plugin_active( $curr ) ) {
											$acc[ $curr ] = 'active';
										} else {
											$acc[ $curr ] = 'inactive';
										}
									} else {
										$acc[ $curr ] = 'not-installed';
									}
									return $acc;
								},
								array()
							),
							'themes'  => array(
								'elearning'        => strpos( $current_theme, 'elearning' ) !== false ? 'active' : (
								in_array( 'elearning', $installed_theme_slugs, true ) ? 'inactive' : 'not-installed'
								),
								'online-education' => strpos( $current_theme, 'online-education' ) !== false ? 'active' : (
								in_array( 'online-education', $installed_theme_slugs, true ) ? 'inactive' : 'not-installed'
								),
							),

						),
						'isEnableUserActivityTracking' => masteriyo_bool_to_string( masteriyo_get_setting( 'advance.tracking.enable_user_activity_tracking' ) ),
						'serverSyncIntervalDuration'   => absint( masteriyo_get_setting( 'advance.tracking.server_sync_interval_duration' ) ),
						'idleTimeThreshold'            => absint( masteriyo_get_setting( 'advance.tracking.idle_time_threshold' ) ),
						'logo'                         => plugins_url( 'assets/img/logo.png', MASTERIYO_PLUGIN_FILE ),
						'maxUploadSize'                => size_format( wp_max_upload_size() ),
						'buildUrl'                     => plugins_url( 'assets/js/build/', MASTERIYO_PLUGIN_FILE ),
						'add_new_single_course_page_template_url' => admin_url( 'edit.php?post_type=elementor_library&tabs_group&elementor_library_type=masteriyo-single-course-page' ),
						'add_new_course_archive_page_template_url' => admin_url( 'edit.php?post_type=elementor_library&tabs_group&elementor_library_type=masteriyo-course-archive-page' ),
						'stripe_nonce'                 => wp_create_nonce( 'masteriyo_stripe_nonce' ),
						// Only the Masteriyo SPA reads this, but this callback runs on every
						// wp-admin screen — and get_hide_home_page() now walks the HomeGuide
						// facts (several uncached queries). Do not pay that on Dashboard.
						'hideHomePage'                 => masteriyo_is_admin_page() ? masteriyo_bool_to_string( get_hide_home_page() ) : 'no',
					),
				),

				'ask-review'            => array(
					'name' => '_MASTERIYO_ASK_REVIEW_DATA_',
					'data' => array(
						'ajax_url' => admin_url( 'admin-ajax.php' ),
						'nonce'    => wp_create_nonce( 'masteriyo_review_notice_nonce' ),
					),
				),
				'ask-usage-tracking'    => array(
					'name' => '_MASTERIYO_ASK_ALLOW_USAGE_DATA_',
					'data' => array(
						'ajax_url' => admin_url( 'admin-ajax.php' ),
						'nonce'    => wp_create_nonce( 'masteriyo_allow_usage_notice_nonce' ),
					),
				),
				'deactivation-feedback' => array(
					'name' => '_MASTERIYO_DEACTIVATION_FEEDBACK_DATA_',
					'data' => array(
						'ajax_url'       => admin_url( 'admin-ajax.php' ),
						'error_messages' => array(
							'select_at_least_one' => 'Please select at least one option from the list.',
						),
					),
				),
			)
		);

		foreach ( self::$localized_scripts as $handle => $script ) {
			if (
			! is_array( $script )
			|| empty( $script['name'] )
			|| ! isset( $script['data'] )
			|| ! is_array( $script['data'] )
			) {
				continue;
			}
			\wp_localize_script( "masteriyo-{$handle}", $script['name'], $script['data'] );
		}
	}

	/**
	 * Load public static localized scripts.
	 *
	 * @since 1.0.0
	 */
	public static function load_public_localized_scripts() {
		$pages_visibility = masteriyo_get_setting( 'accounts_page' );

		// The site-wide invoice switch overrides the account page's own.
		if ( ! masteriyo_is_invoice_enabled() ) {
			$pages_visibility['display']['enable_invoice'] = false;
		}

		/**
		 * Filters the localized public scripts.
		 *
		 * @since 1.0.0
		 *
		 * @param array $scripts The localized scripts.
		 */
		self::$localized_scripts = apply_filters(
			'masteriyo_localized_public_scripts',
			array(
				'account'                 => array(
					'name' => '_MASTERIYO_',
					'data' => array(
						'rootApiUrl'              => esc_url_raw( untrailingslashit( rest_url() ) ),
						'current_user_id'         => get_current_user_id(),
						'nonce'                   => wp_create_nonce( 'wp_rest' ),
						'labels'                  => array(
							'save'                   => __( 'Save', 'learning-management-system' ),
							'saving'                 => __( 'Saving...', 'learning-management-system' ),
							'profile_update_success' => __( 'Your profile was updated successfully.', 'learning-management-system' ),
						),
						'buttonLabels'            => masteriyo_get_cta_button_labels(),
						'currency'                => array(
							'code'     => masteriyo_get_currency(),
							'symbol'   => html_entity_decode( masteriyo_get_currency_symbol( masteriyo_get_currency() ) ),
							'position' => masteriyo_get_setting( 'payments.currency.currency_position' ),
						),
						'urls'                    => array(
							'logout'          => wp_logout_url( get_home_url() ),
							'account'         => masteriyo_get_page_permalink( 'account' ),
							'courses'         => masteriyo_get_page_permalink( 'courses' ),
							'home'            => home_url(),
							'myCourses'       => admin_url( 'admin.php?page=masteriyo#/courses' ),
							'addNewCourse'    => admin_url( 'admin.php?page=masteriyo#/courses/add-new-course' ),
							'editCourse'      => admin_url( 'admin.php?page=masteriyo#/courses/:courseId/edit' ),
							'webhooks'        => admin_url( 'admin.php?page=masteriyo#/webhooks' ),
							'bundles'         => admin_url( 'admin.php?page=masteriyo#/course-bundles' ),
							'course_report'   => admin_url( 'admin.php?page=masteriyo#/enrollments?course=:courseId' ),
							'quizAttempts'    => admin_url( 'admin.php?page=masteriyo#/quiz-attempts' ),
							'questionAnswers' => admin_url( 'admin.php?page=masteriyo#/question-answers' ),
							'reviews'         => admin_url( 'admin.php?page=masteriyo#/reviews' ),
							'announcements'   => admin_url( 'admin.php?page=masteriyo#/course-announcements' ),
							'assignments'     => admin_url( 'admin.php?page=masteriyo#/assignment-submissions' ),
							'gradebook'       => admin_url( 'admin.php?page=masteriyo#/gradebook/results' ),
							'zoom'            => admin_url( 'admin.php?page=masteriyo#/zoom' ),
							'googleMeet'      => admin_url( 'admin.php?page=masteriyo#/google-meet/meetings' ),
						),
						'isCurrentUserStudent'    => masteriyo_bool_to_string( masteriyo_is_current_user_student() ),
						'isCurrentUserInstructor' => masteriyo_bool_to_string( masteriyo_current_user_has_instructor_role() ),
						'isInstructorActive'      => masteriyo_bool_to_string( masteriyo_is_instructor_active() ),
						'isUserEmailVerified'     => masteriyo_bool_to_string( masteriyo_is_user_email_verified() ),
						'settings'                => masteriyo_get_setting( 'general' ),
						'pagesVisibility'         => $pages_visibility,
						'isCurrentUserAdmin'      => masteriyo_bool_to_string( masteriyo_is_current_user_admin() ),
						'canManageEnrollments'    => masteriyo_bool_to_string( current_user_can( 'manage_masteriyo_enrollments' ) ),
						'PasswordProtectedNonce'  => wp_create_nonce( 'masteriyo_course_password_protected_nonce' ),
						'ajaxUrl'                 => admin_url( 'admin-ajax.php' ),
						'isQRLoginEnabled'        => masteriyo_bool_to_string( masteriyo_is_qr_login_enabled() ),
						'QRLoginAttentionMessage' => masteriyo_get_setting( 'authentication.qr_login.attention_message' ),
						'showHeaderFooter'        => masteriyo_bool_to_string( masteriyo_get_setting( 'accounts_page.display.layout.enable_header_footer' ) ),
						'sidebarCommonLinks'      => SidebarLinkRegistry::get_links(),
					),
				),
				'login-form'              => self::get_login_form_localized_script(),

				'single-course'           => array(
					'name' => 'masteriyo_data',
					'data' => array(
						'rootApiUrl'               => esc_url_raw( rest_url() ),
						'nonce'                    => wp_create_nonce( 'wp_rest' ),
						'password_protected_nonce' => wp_create_nonce( 'masteriyo_course_password_protected_nonce' ),
						'cohort_nonce'             => wp_create_nonce( 'masteriyo_course_cohort_nonce' ),
						'reviews_listing_nonce'    => wp_create_nonce( 'masteriyo_course_reviews_infinite_loading_nonce' ),
						'rating_indicator_markup'  => masteriyo_get_rating_indicators_markup( 'masteriyo-rating-input-icon' ),
						'max_course_rating'        => masteriyo_get_max_course_rating(),
						'review_deleted_notice'    => masteriyo_get_template_html( 'notices/review-deleted.php' ),
						'retake_url'               => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) ) ? $GLOBALS['course']->get_retake_url() : '',
						'labels'                   => array(
							'type_confirm'             => __( 'Type CONFIRM to proceed.', 'learning-management-system' ),
							'try_again'                => __( 'Try again', 'learning-management-system' ),
							'submit'                   => __( 'Submit', 'learning-management-system' ),
							'update'                   => __( 'Update', 'learning-management-system' ),
							'delete'                   => __( 'Delete', 'learning-management-system' ),
							'submitting'               => __( 'Submitting...', 'learning-management-system' ),
							'deleting'                 => __( 'Deleting...', 'learning-management-system' ),
							'reply_to'                 => __( 'Reply to', 'learning-management-system' ),
							'edit_reply'               => __( 'Edit reply', 'learning-management-system' ),
							'edit_review'              => __( 'Edit review', 'learning-management-system' ),
							'submit_success'           => masteriyo_get_setting( 'single_course.display.auto_approve_reviews' ) ? __( 'Your review has been submitted successfully.', 'learning-management-system' ) : __( 'Your review has been submitted and is awaiting approval by the instructor.', 'learning-management-system' ),
							'update_success'           => __( 'Updated successfully.', 'learning-management-system' ),
							'delete_success'           => __( 'Deleted successfully.', 'learning-management-system' ),
							'expand_all'               => __( 'Expand All', 'learning-management-system' ),
							'collapse_all'             => __( 'Collapse All', 'learning-management-system' ),
							'loading'                  => __( 'Loading...', 'learning-management-system' ),
							'load_more_reviews_failed' => __( 'Failed to load more reviews', 'learning-management-system' ),
							'see_more_reviews'         => __( 'See more reviews', 'learning-management-system' ),
							'password_not_empty'       => __( 'Please enter a password.', 'learning-management-system' ),
							'already_reviewed_pending' => __( 'You have already submitted a review for this course. It is currently pending approval.', 'learning-management-system' ),
							'already_reviewed'         => __( 'You have already submitted a review for this course.', 'learning-management-system' ),
							/* translators: %s: Number of completed course items. */
							'progress_completed'       => _x( '%s Completed', 'Course progress item count', 'learning-management-system' ),
							/* translators: %s: Number of course items left to complete. */
							'progress_left'            => _x( '%s Left', 'Course progress item count', 'learning-management-system' ),
						),
						'ajaxURL'                  => admin_url( 'admin-ajax.php' ),
						'course_id'                => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) ) ? $GLOBALS['course']->get_id() : 0,
						'course_review_pages'      => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) ) ? masteriyo_get_course_reviews_infinite_loading_pages_count( $GLOBALS['course'] ) : 0,
						'review_form_enabled'      => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) ) ? masteriyo_bool_to_string( masteriyo_can_user_review_course( $GLOBALS['course'] ) ) : 0,
						'current_user_logged_in'   => masteriyo_bool_to_string( is_user_logged_in() ),
						'user_already_reviewed'    => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) && is_user_logged_in() ) ? masteriyo_bool_to_string( masteriyo_has_user_already_reviewed_course( $GLOBALS['course']->get_id() ) ) : 'no',
						'course_reviews_count'     => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) ) ? $GLOBALS['course']->get_review_count() : 0,
						'user_has_pending_review'  => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) && is_user_logged_in() ) ? masteriyo_bool_to_string( masteriyo_user_has_pending_review_for_course( $GLOBALS['course']->get_id() ) ) : 'no',
						'course_progress'          => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) ) ? masteriyo_course_progress_summary( $GLOBALS['course'] ) : array(),
						'course_progress_labels'   => masteriyo_course_progress_item_type_labels(),
					),
				),
				'masteriyo-single-course' => array(
					'name' => 'masteriyo_data',
					'data' => array(
						'rootApiUrl'               => esc_url_raw( rest_url() ),
						'nonce'                    => wp_create_nonce( 'wp_rest' ),
						'password_protected_nonce' => wp_create_nonce( 'masteriyo_course_password_protected_nonce' ),
						'reviews_listing_nonce'    => wp_create_nonce( 'masteriyo_course_reviews_infinite_loading_nonce' ),
						'rating_indicator_markup'  => masteriyo_get_rating_indicators_markup( 'masteriyo-rating-input-icon' ),
						'max_course_rating'        => masteriyo_get_max_course_rating(),
						'review_deleted_notice'    => masteriyo_get_template_html( 'notices/review-deleted.php' ),
						'retake_url'               => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) ) ? $GLOBALS['course']->get_retake_url() : '',
						'labels'                   => array(
							'type_confirm'             => __( 'Type CONFIRM to proceed.', 'learning-management-system' ),
							'try_again'                => __( 'Try again', 'learning-management-system' ),
							'submit'                   => __( 'Submit', 'learning-management-system' ),
							'update'                   => __( 'Update', 'learning-management-system' ),
							'delete'                   => __( 'Delete', 'learning-management-system' ),
							'submitting'               => __( 'Submitting...', 'learning-management-system' ),
							'deleting'                 => __( 'Deleting...', 'learning-management-system' ),
							'reply_to'                 => __( 'Reply to', 'learning-management-system' ),
							'edit_reply'               => __( 'Edit reply', 'learning-management-system' ),
							'edit_review'              => __( 'Edit review', 'learning-management-system' ),
							'submit_success'           => masteriyo_get_setting( 'single_course.display.auto_approve_reviews' ) ? __( 'Your review has been submitted successfully.', 'learning-management-system' ) : __( 'Your review has been submitted and is awaiting approval by the instructor.', 'learning-management-system' ),
							'update_success'           => __( 'Updated successfully.', 'learning-management-system' ),
							'delete_success'           => __( 'Deleted successfully.', 'learning-management-system' ),
							'expand_all'               => __( 'Expand All', 'learning-management-system' ),
							'collapse_all'             => __( 'Collapse All', 'learning-management-system' ),
							'loading'                  => __( 'Loading...', 'learning-management-system' ),
							'load_more_reviews_failed' => __( 'Failed to load more reviews', 'learning-management-system' ),
							'see_more_reviews'         => __( 'See more reviews', 'learning-management-system' ),
							'password_not_empty'       => __( 'Please enter a password.', 'learning-management-system' ),
							'already_reviewed_pending' => __( 'You have already submitted a review for this course. It is currently pending approval.', 'learning-management-system' ),
							'already_reviewed'         => __( 'You have already submitted a review for this course.', 'learning-management-system' ),
						),
						'ajaxURL'                  => admin_url( 'admin-ajax.php' ),
						'course_id'                => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) ) ? $GLOBALS['course']->get_id() : 0,
						'course_review_pages'      => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) ) ? masteriyo_get_course_reviews_infinite_loading_pages_count( $GLOBALS['course'] ) : 0,
						'review_form_enabled'      => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) ) ? masteriyo_bool_to_string( masteriyo_can_user_review_course( $GLOBALS['course'] ) ) : 0,
						'current_user_logged_in'   => masteriyo_bool_to_string( is_user_logged_in() ),
						'user_already_reviewed'    => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) && is_user_logged_in() ) ? masteriyo_bool_to_string( masteriyo_has_user_already_reviewed_course( $GLOBALS['course']->get_id() ) ) : 'no',
						'course_reviews_count'     => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) ) ? $GLOBALS['course']->get_review_count() : 0,
						'user_has_pending_review'  => ( isset( $GLOBALS['course'] ) && is_a( $GLOBALS['course'], '\Masteriyo\Models\Course' ) && is_user_logged_in() ) ? masteriyo_bool_to_string( masteriyo_user_has_pending_review_for_course( $GLOBALS['course']->get_id() ) ) : 'no',
					),
				),
				'checkout'                => array(
					'name' => '_MASTERIYO_CHECKOUT_',
					'data' => array(
						'ajaxURL'             => admin_url( 'admin-ajax.php' ),
						'nonce'               => wp_create_nonce( 'masteriyo-process-checkout-nonce' ),
						'checkoutURL'         => add_query_arg( array( 'action' => 'masteriyo_checkout' ), admin_url( 'admin-ajax.php' ) ),
						'i18n_checkout_error' => esc_html__( 'Error processing checkout. Please try again.', 'learning-management-system' ),
						'is_checkout'         => true,
						'mto_ajax_url'        => '/?masteriyo-ajax=%%endpoint%%',
						'countries'           => array_map( 'html_entity_decode', masteriyo( 'countries' )->get_countries() ),
						'states'              => array_filter( masteriyo( 'countries' )->get_states() ),
						'payment_sheet_nonce' => wp_create_nonce( 'masteriyo-upload-payment-sheet' ),
						'billing_country'     => masteriyo_get_user_billing_country(),
						'billing_state'       => masteriyo_get_user_billing_state(),
						'labels'              => array(
							// Deliberately the server's own wording for a missing required
							// field, so a buyer who trips the client check and a buyer who
							// trips the server one are told the same thing.
							/* translators: %s: field name */
							'required_field'         => __( '%s is a required field.', 'learning-management-system' ),
							'required_field_generic' => __( 'This field is required.', 'learning-management-system' ),
							'invalid_email'          => __( 'Please enter a valid email address.', 'learning-management-system' ),
							'processing'             => __( 'Processing…', 'learning-management-system' ),
						),
					),
				),
				'courses'                 => array(
					'name' => '_MASTERIYO_COURSES_',
					'data' => array(
						'ajaxURL'                  => admin_url( 'admin-ajax.php' ),
						'password_protected_nonce' => wp_create_nonce( 'masteriyo_course_password_protected_nonce' ),
						'labels'                   => array(
							'password_not_empty' => __( 'Please enter a password.', 'learning-management-system' ),
							/* translators: %s: Number of completed course items. */
							'progress_completed' => _x( '%s Completed', 'Course progress item count', 'learning-management-system' ),
							/* translators: %s: Number of course items left to complete. */
							'progress_left'      => _x( '%s Left', 'Course progress item count', 'learning-management-system' ),
						),
						'course_progress_labels'   => masteriyo_course_progress_item_type_labels(),
					),
				),
				'learn'                   => array(
					'name' => '_MASTERIYO_',
					'data' => array(
						'rootApiUrl'                      => esc_url_raw( rest_url() ),
						'nonce'                           => wp_create_nonce( 'wp_rest' ),
						'urls'                            => array(
							'logout'  => wp_logout_url( get_home_url() ),
							'account' => masteriyo_get_page_permalink( 'account' ),
							'courses' => masteriyo_get_page_permalink( 'courses' ),
							'home'    => home_url(),
						),
						'logo'                            => masteriyo_get_setting( 'learn_page.general.logo_id' ) ? masteriyo_get_learn_page_logo_data() : masteriyo_get_custom_logo_data(),
						'siteTitle'                       => get_bloginfo( 'name' ),
						'userAvatar'                      => is_user_logged_in() ? masteriyo_get_current_user()->profile_image_url() : '',
						'qaEnable'                        => masteriyo_get_setting( 'learn_page.display.enable_questions_answers' ),
						'isUserLoggedIn'                  => is_user_logged_in(),
						'settings'                        => masteriyo_get_setting( 'general' ),
						'current_user_id'                 => get_current_user_id(),
						'autoLoadNextContent'             => masteriyo_bool_to_string( masteriyo_get_setting( 'learn_page.general.auto_load_next_content' ) ),
						'hideCompleteQuizButtonOnFail'    => masteriyo_bool_to_string( masteriyo_get_setting( 'quiz.display.quiz_completion_button' ) ),
						'isCurrentUserStudent'            => masteriyo_bool_to_string( masteriyo_is_current_user_student() ),
						'quizReviewButtonVisibility'      => masteriyo_get_setting( 'quiz.display.quiz_review_visibility' ),
						'enableQuizPreviouslyVisitedPage' => masteriyo_bool_to_string( masteriyo_get_setting( 'quiz.display.enable_quiz_previously_visited_page' ) ),
						'quizAccess'                      => masteriyo_get_setting( 'quiz.general.quiz_access' ),
						'automaticallySubmitQuiz'         => masteriyo_bool_to_string( masteriyo_get_setting( 'quiz.general.automatically_submit_quiz' ) ),
						'enableFocusMode'                 => masteriyo_bool_to_string( masteriyo_get_setting( 'learn_page.display.enable_focus_mode' ) ),
						'showSidebar'                     => masteriyo_bool_to_string( masteriyo_get_setting( 'learn_page.display.show_sidebar' ) ),
						'showHeader'                      => masteriyo_bool_to_string( masteriyo_get_setting( 'learn_page.display.show_header' ) ),
						'reviewOptionIsVisible'           => masteriyo_bool_to_string( masteriyo_is_reviews_enabled_in_learn_page() ),
						'isContentProtected'              => masteriyo_get_setting( 'learn_page.general.enable_content_protection' ),
						'isEnableUserActivityTracking'    => masteriyo_bool_to_string( masteriyo_get_setting( 'advance.tracking.enable_user_activity_tracking' ) ),
						'serverSyncIntervalDuration'      => absint( masteriyo_get_setting( 'advance.tracking.server_sync_interval_duration' ) ),
						'idleTimeThreshold'               => absint( masteriyo_get_setting( 'advance.tracking.idle_time_threshold' ) ),
						'isCurrentUserAdmin'              => masteriyo_bool_to_string( masteriyo_is_current_user_admin() ),
						'isAutoApproveReviews'            => masteriyo_bool_to_string( masteriyo_get_setting( 'single_course.display.auto_approve_reviews' ) ),
					),
				),
			)
		);

		if ( masteriyo_is_categories_slider_enabled() ) {
			$attributes = masteriyo_get_shortcode_attributes( 'masteriyo_course_categories' );

			self::$localized_scripts['categories-slider'] = array(
				'name' => '_MASTERIYO_CATEGORIES_SLIDER_DATA_',
				'data' => $attributes,
			);
		}

		foreach ( self::$localized_scripts as $handle => $script ) {
			if (
			! is_array( $script )
			|| empty( $script['name'] )
			|| ! isset( $script['data'] )
			|| ! is_array( $script['data'] )
			) {
				continue;
			}
			\wp_localize_script( "masteriyo-{$handle}", $script['name'], $script['data'] );
		}
	}

	/**
	 * Remove styles in learn page.
	 *
	 * @since 1.0.0
	 * @since 2.5.14 Renamed from 'remove_styles_scripts_in_learn_page' to 'remove_styles_from_learn_page'
	 * @since 1.5.37 Renamed from 'remove_styles_scripts_in_learn_page' to 'remove_styles_from_learn_page'
	 *
	 * @return void
	 */
	public static function remove_styles_from_learn_page() {
		// Bail early if the page is not learn.
		if ( ! masteriyo_is_learn_page() ) {
			return;
		}

		self::remove_styles_except( self::get_whitelist_styles_in_learn_page() );
	}

	/**
	 * Drop every style the page does not keep.
	 *
	 * A style is kept when its handle is whitelisted, when its URL matches one of
	 * the paths the site owner allowed, or when something kept depends on it.
	 *
	 * @param string[] $whitelist Whitelisted style handles.
	 *
	 * @return void
	 */
	protected static function remove_styles_except( $whitelist ) {
		global $wp_styles;

		$allowed = self::get_allowed_style_paths();
		$keep    = array();

		foreach ( $wp_styles->registered as $style ) {
			if ( in_array( $style->handle, $whitelist, true ) || self::is_allowed_style_path( $style, $allowed ) ) {
				$keep[] = $style->handle;
			}
		}

		$keep = self::with_style_dependencies( $keep );

		// Dequeue blacklist styles
		foreach ( $wp_styles->registered as $style ) {
			if ( ! in_array( $style->handle, $keep, true ) ) {
				wp_deregister_style( $style->handle );
			}
		}

		foreach ( $wp_styles->queue as $handle ) {
			if ( ! in_array( $handle, $keep, true ) ) {
				wp_dequeue_style( $handle );
			}
		}

		self::enqueue_site_fonts();
	}

	/**
	 * Whether the site owner allowed this stylesheet through by its path.
	 *
	 * Handles are hard to discover, so the setting matches on the URL instead:
	 * a plugin's directory, or a file name, the way CSS optimisers do exclusions.
	 *
	 * @param \_WP_Dependency $style   Registered style.
	 * @param string[]        $allowed Paths the site owner allowed.
	 *
	 * @return bool
	 */
	protected static function is_allowed_style_path( $style, $allowed ) {
		if ( empty( $style->src ) || ! is_string( $style->src ) ) {
			return false;
		}

		foreach ( $allowed as $path ) {
			if ( false !== strpos( $style->src, $path ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The paths the site owner allowed, one per line in the Learn Page settings.
	 *
	 * @return string[]
	 */
	protected static function get_allowed_style_paths() {
		$setting = masteriyo_get_setting( 'learn_page.general.allowed_style_paths' );

		if ( ! is_string( $setting ) || '' === trim( $setting ) ) {
			return array();
		}

		$paths = array_map( 'trim', preg_split( '/\R/', $setting ) );

		return array_values( array_filter( $paths, 'strlen' ) );
	}

	/**
	 * Add each handle's dependencies to the list, recursively.
	 *
	 * WP_Dependencies refuses to print a style whose dependency is gone, so a
	 * kept handle whose dependencies were dropped never reaches the page. That
	 * is why whitelisting wpa-toolbar alone does nothing: it needs ui-font.
	 *
	 * @param string[] $handles Style handles.
	 *
	 * @return string[]
	 */
	protected static function with_style_dependencies( $handles ) {
		global $wp_styles;

		$resolved = array();
		$pending  = $handles;

		while ( $pending ) {
			$handle = array_shift( $pending );

			if ( isset( $resolved[ $handle ] ) ) {
				continue;
			}

			$resolved[ $handle ] = true;

			if ( isset( $wp_styles->registered[ $handle ] ) ) {
				$pending = array_merge( $pending, $wp_styles->registered[ $handle ]->deps );
			}
		}

		return array_keys( $resolved );
	}

	/**
	 * Remove styles in account page.
	 *
	 * @since 2.14.4 [Free]
	 *
	 * @return void
	 */
	public static function remove_styles_from_account_page() {
		// Bail early if the page is not learn.
		if ( ! is_user_logged_in() || ! masteriyo_is_account_page() ) {
			return;
		}

		$show_header_footer = masteriyo_get_setting( 'accounts_page.display.layout.enable_header_footer' );

		// Return if header footer is enabled.
		if ( $show_header_footer ) {
			return;
		}

		#TODO make whitelist styles for account page separately.
		self::remove_styles_except( self::get_whitelist_styles_in_learn_page() );
	}


	/**
	 * Enqueue the site's body and heading fonts.
	 *
	 * The Learn page, and the account page without the theme header and footer,
	 * remove the theme's styles. The site's fonts must still apply there, but no
	 * other site typography: its font size and weight break the page layout.
	 *
	 * @return void
	 */
	public static function enqueue_site_fonts() {
		$fonts = array(
			'body'              => wp_get_global_styles( array( 'typography', 'fontFamily' ) ),
			'h1,h2,h3,h4,h5,h6' => wp_get_global_styles( array( 'elements', 'heading', 'typography', 'fontFamily' ) ),
		);

		// The preset custom properties that the font values can refer to.
		$css = wp_get_global_stylesheet( array( 'variables' ) );

		foreach ( $fonts as $selector => $font ) {
			if ( is_string( $font ) && '' !== $font ) {
				$css .= $selector . '{font-family:' . str_replace( array( '{', '}', '<' ), '', $font ) . '}';
			}
		}

		wp_register_style( 'masteriyo-site-fonts', false, array(), Constants::get( 'MASTERIYO_VERSION' ) );
		wp_enqueue_style( 'masteriyo-site-fonts' );
		wp_add_inline_style( 'masteriyo-site-fonts', $css );
	}


	/**
	 * Remove scripts on the masteriyo admin page.
	 *
	 * @since 1.16.0 [Free]
	 *
	 * @return void
	 */
	public static function remove_scripts_from_admin_page() {

		// Bail early if the user is not logged in or not on the admin page.
		if ( ! is_user_logged_in() || ! masteriyo_is_admin_page() ) {
			return;
		}

		// Deregister and dequeue blacklisted scripts.
		$blacklist_scripts = self::get_blacklist_scripts_in_masteriyo_admin_page();
		foreach ( $blacklist_scripts as $handle ) {
			wp_deregister_script( $handle );
			wp_dequeue_script( $handle );
		}
	}


	/**
	 * Get the list of blacklist scripts in masteriyo admin page.
	 *
	 * @since 1.16.0 [Free]
	 *
	 * @return array
	 */
	public static function get_blacklist_scripts_in_masteriyo_admin_page() {
		return array_unique(
			apply_filters(
				'get_blacklist_scripts_in_admin_page',
				array(
					'mwai',
					'editor-check', // Learnpress conflicting our backend pages.
				)
			)
		);
	}

	/**
	 * Get the list of whitelist styles in learn page.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function get_whitelist_styles_in_learn_page() {
		/**
		 * Filters the whitelisted styles for learn page.
		 *
		 * @since 1.5.32
		 *
		 * @param array $styles List of style handles.
		 */
		return array_unique(
			apply_filters(
				'masteriyo_whitelist_styles_learn_page',
				array(
					'masteriyo-learn',
					'masteriyo-learn-fonts',
					'masteriyo-dependencies',
					'colors',
					'common',
					'forms',
					'admin-menu',
					'dashboard',
					'list-tables',
					'edit',
					'revisions',
					'media',
					'themes',
					'about',
					'nav-menus',
					'widgets',
					'site-icon',
					'l10n',
					'code-editor',
					'site-health',
					'wp-admin',
					'login',
					'install',
					'wp-color-picker',
					'customize-controls',
					'customize-widgets',
					'customize-nav-menus',
					'buttons',
					'dashicons',
					'admin-bar',
					'wp-auth-check',
					'editor-buttons',
					'mediea-views',
					'wp-pointer',
					'customize-preview',
					'wp-embed-template-ie',
					'imgareaselect',
					'wp-jquery-ui-dialog',
					'mediaelement',
					'wp-mediaelement',
					'thickbox',
					'wp-codemirror',
					'deprecated-media',
					'farbtastic',
					'jcrop',
					'colors-fresh',
					'open-sans',
					'wp-editor-font',
					'wp-block-library-theme',
					'wp-edit-blocks',
					'wp-block-editor',
					'wp-block-library',
					'wp-block-directory',
					'wp-components',
					'wp-editor',
					'wp-format-library',
					'wp-list-resuable-blocks',
					'wp-nux',
					'wp-block-library-theme',
					'wp-block-library',
					// Support translatepress plugin language switch floater.
					'trp-language-switcher-style',
					'trp-language-switcher-v2',
					'trp-floater-language-switcher-style',
					'everest-forms-general',
					'user-registration-general',
					'contact-form-7',
					'query-monitor',

					// Student preview banner.
					'masteriyo-student-preview-banner',
					// Rank Math SEO plugin.
					'rank-math',
					// Elementor plugin.
					'e-popup',
					'elementor-common',
					'elementor-frontend',
					//Font Awesome 5.
					'font-awesome-5-all',
					// Royal Addons for Elementor.
					'wpr-addons-css',
					'wpr-text-animations-css',
					// MonsterInsights.
					'monsterinsights-style-frontend.css',
					'monsterinsights-style-vendor.css',
					// GDPR Cookie Compliance: its banner CSS and inline colours. Issue #1668.
					'moove_gdpr_frontend',

					// WP Accessibility. Its toolbar is injected by JavaScript, which
					// this page does not strip, so without the CSS the controls are
					// left unstyled, buried under the app and inert. Issue #792.
					'wpa-style',
					'wpa-toolbar',
					'ui-fontsize.css',
				)
			)
		);
	}
}
