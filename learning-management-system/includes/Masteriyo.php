<?php
/**
 * Masteriyo setup.
 *
 * @package Masteriyo
 *
 * @since 1.0.0
 */

namespace Masteriyo;

use Masteriyo\Activation;
use Masteriyo\AdminMenu;
use Masteriyo\Constants;
use Masteriyo\CoursesPagePrompt;
use Masteriyo\ScriptStyle;
use Masteriyo\Capabilities;
use Masteriyo\CourseComponentStyles\ArchiveCourseComponentStyles;
use Masteriyo\CourseComponentStyles\CategoryCourseComponentStyles;
use Masteriyo\CourseComponentStyles\InstructorCourseComponentStyles;
use Masteriyo\CourseComponentStyles\SingleCourseComponentStyles;
use Masteriyo\Setup\Onboard;
use Masteriyo\Setup\HomeGuide;
use Masteriyo\Setup\SampleContent;
use Masteriyo\RestApi\RestApi;
use Masteriyo\Emails\EmailHooks;
use Masteriyo\Enums\OrderStatus;
use Masteriyo\PostType\PostType;
use Masteriyo\Query\UserCourseQuery;
use Masteriyo\Enums\CourseAccessMode;
use Masteriyo\Enums\UserCourseStatus;
use Masteriyo\Emails\EmailScheduleActions;
use Masteriyo\Enums\PostStatus;
use Masteriyo\FileRestrictions\FileRestrictions;
use Masteriyo\Enums\UserStatus;
use Masteriyo\Exporter\CourseExporter;
use Masteriyo\Exporter\CoursePdfExporter;
use Masteriyo\Exporter\QuizExporter;
use Masteriyo\Exporter\SiteExporter;
use Masteriyo\ShowHideComponents\ShowHideCategoryCourseComponents;
use Masteriyo\ShowHideComponents\ShowHideInstructorCourseComponents;
use Masteriyo\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Main Masteriyo class.
 *
 * @class Masteriyo\Masteriyo
 */

class Masteriyo {

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_filter( 'doing_it_wrong_trigger_error', array( $this, 'masteriyo_filter_doing_it_wrong_trigger_error' ), 10, 4 );
		$this->init();
	}

	/**
	 * Get application version.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function version() {
		return MASTERIYO_VERSION;
	}

	/**
	 * Initialize the application.
	 *
	 * @since 1.0.0
	 */
	protected function init() {
		/**
		 * Fire before masteriyo is initialized.
		 *
		 * @use Initialize addon using this hook.
		 *
		 * @since 1.4.0
		 *
		 * @param \Masteriyo\Masteriyo $masteriyo Masteriyo class object.
		 */
		do_action( 'masteriyo_before_init', $this );

		// Unconditional on purpose: REST/front-end-only sites (disabled WP-Cron, no
		// admin visits after an auto-update) must still get schema migrations. The
		// GET_LOCK in Migrator keeps concurrent requests from piling up, and the one
		// heavy migration defers its own table work to admin/cron/CLI requests itself.
		masteriyo( 'migrator' )->migrate();

		Capabilities::init();
		UserVerification::init();
		SubtitleUploads::init();
		Activation::init();
		Deactivation::init();
		FileRestrictions::init();
		EmailScheduleActions::init();
		EmailHooks::init();
		RestApi::init();
		AdminMenu::init();
		ScriptStyle::init();
		// Commented out the below classes as they are not used.
		// ( new ShowHideArchiveCourseComponents() )->init();
		( new ShowHideCategoryCourseComponents() )->init();
		// ( new ShowHideInstructorCourseComponents() )->init();
		// ( new ShowHideSingleCourseComponents() )->init();
		( new RestAPIAuth() )->init();
		( new CourseRetake() )->init();
		( new Privacy() )->init();
		( new CourseStarterCurriculum() )->init();
		( new ArchiveCourseComponentStyles() )->init();
		( new CategoryCourseComponentStyles() )->init();
		( new InstructorCourseComponentStyles() )->init();
		( new SingleCourseComponentStyles() )->init();
		( new AdminFileDownloadHandler() )->init();

		// Register file paths.
		AdminFileDownloadHandler::register_file_path( CourseExporter::FILE_PATH_ID, CourseExporter::get_file_path() );
		AdminFileDownloadHandler::register_file_path( QuizExporter::FILE_PATH_ID, QuizExporter::get_file_path() );
		AdminFileDownloadHandler::register_file_path( CoursePdfExporter::FILE_PATH_ID, CoursePdfExporter::get_file_path() );
		AdminFileDownloadHandler::register_file_path( SiteExporter::FILE_PATH_ID, SiteExporter::get_file_path() );

		$this->define_tables();

		// Initialize the hooks.
		$this->init_hooks();

		// Initialize tax functionality.
		( new Tax() )->init();

		/**
		 * Fire after masteriyo is initialized.
		 *
		 * @since 1.4.0
		 *
		 * @param \Masteriyo\Masteriyo $masteriyo Masteriyo class object.
		 */
		do_action( 'masteriyo_after_init', $this );

	}

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 */
	protected function init_hooks() {
		ThemeCompat::init();

		add_action( 'init', array( $this, 'after_wp_init' ), 0 );
		// Before after_wp_init(): its student guard bounces any student request for
		// wp-admin to the home page, and a preview session has to exit first.
		add_action( 'init', 'masteriyo_handle_student_preview_token', -1 );
		add_action( 'masteriyo_new_course', array( Activation::class, 'maybe_create_checkout_page' ), 10, 2 );
		add_action( 'masteriyo_update_course', array( Activation::class, 'maybe_create_checkout_page' ), 10, 2 );
		add_filter( 'masteriyo_new_setting', array( Activation::class, 'maybe_create_checkout_for_settings' ) );
		add_action( 'wp_footer', array( $this, 'render_student_preview_banner' ) );
		add_action( 'wp_footer', array( $this, 'render_single_course_layout_notice' ) );
		add_action( 'admin_bar_menu', array( $this, 'add_courses_page_link' ), 35 );
		add_action( 'admin_bar_menu', array( $this, 'add_edit_course_link' ), 80 );
		add_action( 'masteriyo_admin_notices', array( $this, 'masteriyo_display_compatibility_notice' ) );

		add_filter( 'plugin_row_meta', array( $this, 'add_plugin_links' ), 10, 2 );
		add_filter( 'plugin_action_links_' . Constants::get( 'MASTERIYO_PLUGIN_BASENAME' ), array( $this, 'add_plugin_action_links' ) );
		add_filter( 'template_include', array( $this, 'template_loader' ), 100 );
		add_filter( 'template_redirect', array( $this, 'redirect_reset_password_link' ) );
		add_action( 'template_redirect', array( $this, 'masteriyo_email_verification_handler' ) );
		add_action( 'template_redirect', array( $this, 'resend_email_verification_email_handler' ) );
		add_action( 'template_redirect', array( $this, 'qr_login_handler' ) );
		add_action( 'template_redirect', array( $this, 'handle_change_email_confirmation' ) );

		add_action( 'switch_blog', array( $this, 'define_tables' ), 0 );
		add_action( 'admin_init', array( $this, 'admin_redirects' ) );
		add_action( 'after_setup_theme', array( $this, 'add_image_sizes' ) );

		add_action( 'masteriyo_admin_notices', array( $this, 'add_review_notice' ) );
		add_action( 'masteriyo_admin_notices', array( $this, 'display_allow_usage_notice' ) );
		add_action( 'in_admin_header', array( $this, 'display_masteriyo_notices_only' ) );
		add_action( 'admin_enqueue_scripts', 'wp_enqueue_media' );
		add_action( 'admin_enqueue_scripts', 'wp_enqueue_editor' );

		add_action( 'cli_init', array( 'Masteriyo\Cli\Cli', 'register' ) );

		add_filter( 'wp_kses_allowed_html', array( $this, 'register_custom_kses_allowed_html' ), 10, 2 );

		add_filter( 'woocommerce_prevent_admin_access', array( $this, 'prevent_admin_access' ) );

		add_action( 'masteriyo_order_status_changed', array( $this, 'update_user_course_status' ), 10, 4 );

		// Fixed checkout (404) issue when WC is activated.
		// @see https://github.com/woocommerce/woocommerce/blob/76f99a482f6d05094078219225f896db9113f7d3/plugins/woocommerce/includes/wc-template-functions.php#L50
		add_filter( 'woocommerce_account_endpoint_page_not_found', '__return_false' );

		add_filter( 'post_type_archive_title', array( $this, 'update_courses_page_title_tag' ), 0, 2 );

		add_filter( 'masteriyo_start_course_url', array( $this, 'modify_start_url' ), 10, 3 );

		// Resolve item metadata insertion issue with WooCommerce plugin active.
		add_action( 'masteriyo_after_order_item_created', array( $this, 'add_order_item_meta' ), 10, 3 );

		// Inactive the user course enrollment status when the user gest deleted.
		add_action( 'delete_user', array( $this, 'update_invalid_users_status' ) );
		register_shutdown_function( array( $this, 'log_errors' ) );
		add_filter( 'masteriyo_register_log_handlers', 'masteriyo_register_default_log_handler' );

		// User Registration Plugin compatibility issue fixes for forgot password.
		add_filter( 'user_registration_user_instance_check', '__return_true' );

		// Add the lock icon to course items.
		add_filter( 'masteriyo_single_course_curriculum_section_content_html', array( $this, 'add_lock_icon_template_1' ), 11, 2 );
		add_action( 'masteriyo_after_layout_1_single_course_curriculum_accordion_body_item_title', array( $this, 'add_lock_icon_template_1' ) );

		// Check for first time course start.
		add_action( 'masteriyo_after_learn_page_process', array( $this, 'check_for_first_time_course_start' ), 999, 1 );

		add_action( 'init', 'masteriyo_course_pdf_download_handler' );
		add_action( 'customize_save_after', array( $this, 'sync_theme_global_colors' ) );
	}

	/**
	 * Checks if the user has visited the course learn page for the first time.
	 * If so, sets user meta to mark it as visited.
	 *
	 * @param \Masteriyo\Models\Course $course The course object.
	 *
	 * @since 2.16.0
	 */
	public function check_for_first_time_course_start( $course ) {
		if ( ! is_user_logged_in() || ! $course instanceof \Masteriyo\Models\Course ) {
			return;
		}

		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return;
		}

		$is_first_learn_page_visit = get_user_meta( $user_id, "masteriyo_course_{$course->get_id()}_first_learn_page_visit", true );

		if ( 'no' !== $is_first_learn_page_visit ) {
			update_user_meta( $user_id, "masteriyo_course_{$course->get_id()}_first_learn_page_visit", 'no' );
		}
	}

	/**
	 * Update courses page title tag.
	 *
	 * @since 1.6.7
	 *
	 * @param string $title Page Title.
	 * @param string $post_type Post type
	 * @return string
	 */
	public function update_courses_page_title_tag( $title, $post_type ) {
		if ( PostType::COURSE === $post_type ) {
			$title = masteriyo_page_title( false );
		}

		return $title;
	}

	/**P
	 * Initialization after WordPress is initialized.
	 *
	 * @since 1.0.0
	 */
	public function after_wp_init() {

		$this->load_text_domain();
		Install::init();
		SampleContent::init();
		CoursesPagePrompt::init();
		HomeGuide::init();

		$this->restrict_wp_dashboard_and_admin_bar();
		$this->register_order_status();
		$this->setup_wizard();

		$this->handle_paypal_ipn();

		// Admin-notice output only, but this hook runs on every request — and the
		// check behind it now resolves the payment-gateway registry. Not on the
		// front end for a notice no front-end visitor can see. Same reasoning for
		// the migration notice, whose probes hit the user_items table.
		if ( is_admin() ) {
			masteriyo_notify_pages_missing();
			masteriyo_notify_user_items_migration_incomplete();
		}
		// masteriyo_show_onboarding_completion_notice();

		// Download the fonts.
		masteriyo_download_certificate_fonts();

		/**
		 * Fires in 'init' hook of WordPress.
		 *
		 * @since 1.0.0
		 */
		do_action( 'masteriyo_init' );
	}

	/**
	 * Setup wizard method.
	 *
	 * @return void
	 */
	public function setup_wizard() {
		// Setup.
		if ( ! empty( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( 'masteriyo-onboard' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$onboard_obj = new Onboard();
				$onboard_obj->init();
			}
		}
	}

	/**
	 * Load plugin textdomain.
	 *
	 * @since 1.0.0
	 */
	public function load_text_domain() {
		$locale = determine_locale();

		/**
		 * Filters the masteriyo plugin locale.
		 *
		 * @since 1.0.0
		 *
		 * @param string $locale The plugin locale.
		 * @param string $domain The text domain.
		 */
		$locale = apply_filters( 'plugin_locale', $locale, 'learning-management-system' );

		unload_textdomain( 'learning-management-system', true );
		load_textdomain( 'learning-management-system', WP_LANG_DIR . '/masteriyo/learning-management-system-' . $locale . '.mo' );
		load_plugin_textdomain( 'learning-management-system', false, plugin_basename( dirname( MASTERIYO_PLUGIN_FILE ) ) . '/i18n/languages' );
	}

	/**
	 * Add the "Courses" link in admin bar main menu.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function add_courses_page_link( $wp_admin_bar ) {
		if ( ! is_admin() || ! is_admin_bar_showing() ) {
			return;
		}

		// Show only when the user is a member of this site, or they're a super admin.
		if ( ! is_user_member_of_blog() && ! is_super_admin() ) {
			return;
		}

		// Add an option to visit the courses page.
		$wp_admin_bar->add_node(
			array(
				'parent' => 'site-name',
				'id'     => 'courses-page',
				'title'  => __( 'Courses', 'learning-management-system' ),
				'href'   => masteriyo_get_page_permalink( 'courses' ),
			)
		);
	}

	/**
	 * Add an "Edit Course" link to the admin bar on front-end course, lesson and quiz pages.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function add_edit_course_link( $wp_admin_bar ) {
		if ( is_admin() || ! is_admin_bar_showing() ) {
			return;
		}

		$course_id = $this->get_admin_bar_course_id();

		if ( ! $course_id ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_masteriyo_settings' ) && ! current_user_can( 'edit_course', $course_id ) ) {
			return;
		}

		$wp_admin_bar->add_node(
			array(
				'id'    => 'masteriyo-edit-course',
				'title' => __( 'Edit Course', 'learning-management-system' ),
				'href'  => admin_url( "admin.php?page=masteriyo#/courses/{$course_id}/edit" ),
			)
		);
	}

	/**
	 * Resolve the course ID for the current front-end single course, lesson or quiz (learn) page.
	 *
	 * @return int Course ID, or 0 when the current page is neither.
	 */
	protected function get_admin_bar_course_id() {
		if ( masteriyo_is_single_course_page() ) {
			return (int) get_queried_object_id();
		}

		if ( ! masteriyo_is_learn_page() ) {
			return 0;
		}

		// Resolve exactly as handle_learn_page() does: the endpoint carries the
		// numeric ID in preview or plain-permalink mode, and the slug otherwise.
		$preview     = masteriyo_string_to_bool( get_query_var( 'mto-preview', false ) );
		$course_name = get_query_var( 'course_name', '' );

		if ( '' === get_option( 'permalink_structure' ) || $preview ) {
			return absint( $course_name );
		}

		if ( '' === $course_name ) {
			return 0;
		}

		$courses = get_posts(
			array(
				'post_type'   => PostType::COURSE,
				'name'        => sanitize_title( $course_name ),
				'numberposts' => 1,
				'fields'      => 'ids',
				'post_status' => array( PostStatus::PUBLISH, PostStatus::PVT ),
			)
		);

		return empty( $courses ) ? 0 : (int) $courses[0];
	}

	/**
	 * Add plugin links on the plugins screen.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $links Plugin Row Meta.
	 * @param mixed $file  Plugin Base file.
	 *
	 * @return array
	 */
	public static function add_plugin_links( $links, $file ) {
		if ( Constants::get( 'MASTERIYO_PLUGIN_BASENAME' ) !== $file ) {
			return $links;
		}

		// This file ships to both products, so the support destination is derived rather than
		// hardcoded: free users belong on the wordpress.org forum, licence holders on the
		// priority desk. Deriving it from the same signal the tracking info uses means the two
		// can never disagree.
		$is_premium = \Masteriyo\Tracking\MasteriyoTrackingInfo::is_premium();

		$masteriyo_links = array(
			'docs'    => array(
				'url'        => 'https://docs.masteriyo.com/',
				'label'      => __( 'Docs', 'learning-management-system' ),
				'aria-label' => sprintf(
					/* translators: %s: the product's name */
					__( 'View %s documentation', 'learning-management-system' ),
					masteriyo_get_plugin_name()
				),
			),
			'support' => $is_premium
				? array(
					'url'        => 'https://masteriyo.com/support/',
					'label'      => __( 'Support', 'learning-management-system' ),
					'aria-label' => __( 'Visit support', 'learning-management-system' ),
				)
				: array(
					'url'        => 'https://wordpress.org/support/plugin/learning-management-system/',
					'label'      => __( 'Community Support', 'learning-management-system' ),
					'aria-label' => __( 'Visit community forums', 'learning-management-system' ),
				),
			'review'  => array(
				'url'        => 'https://wordpress.org/support/plugin/learning-management-system/reviews/#new-post',
				'label'      => __( 'Rate the plugin ★★★★★', 'learning-management-system' ),
				'aria-label' => __( 'Rate the plugin.', 'learning-management-system' ),
			),
		);

		foreach ( $masteriyo_links as $key => $link ) {
			$links[ $key ] = sprintf(
				'<a target="_blank" href="%s" aria-label="%s">%s</a>',
				esc_url( $link['url'] ),
				esc_attr( $link['aria-label'] ),
				esc_html( $link['label'] )
			);
		}

		return $links;
	}

	/**
	 * Add action links on the plugins screen.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $links Plugin Action links.
	 *
	 * @return array
	 */
	public static function add_plugin_action_links( $links ) {
		$action_links      = array(
			'settings' => array(
				'url'        => admin_url( 'admin.php?page=masteriyo#/settings' ),
				'label'      => __( 'Settings', 'learning-management-system' ),
				'aria-label' => sprintf(
					/* translators: %s: the product's name */
					__( 'View %s settings', 'learning-management-system' ),
					masteriyo_get_plugin_name()
				),
			),
		);
		$action_links_html = array();

		foreach ( $action_links as $key => $link ) {
			$action_links_html[ $key ] = sprintf(
				'<a href="%s" aria-label="%s">%s</a>',
				esc_url( $link['url'] ),
				esc_attr( $link['aria-label'] ),
				esc_html( $link['label'] )
			);
		}

		return array_merge( $action_links_html, $links );
	}

	/**
	 * Load a template.
	 *
	 * Handles template usage so that we can use our own templates instead of the theme's.
	 *
	 * @since 1.0.0
	 *
	 * @param string $template Template to load.
	 *
	 * @return string
	 */
	public function template_loader( $template ) {
		global $post;

		if ( masteriyo_is_single_course_page() ) {
			masteriyo_setup_course_data( $post );
			$layout = masteriyo_get_setting( 'single_course.display.template.layout' ) ?? 'default';

			$layout_template = 'single-course.php';

			if ( 'layout1' === $layout ) {
				$layout_template = 'single-course-1.php';
			} elseif ( 'minimal' === $layout ) {
				$layout_template = 'single-course-minimal.php';
			} elseif ( 'immersive' === $layout ) {
				$layout_template = 'single-course-immersive.php';
			}

			$template = masteriyo( 'template' )->locate( $layout_template );
		} elseif ( masteriyo_is_archive_course_page() ) {
			$layout = masteriyo_get_setting( 'course_archive.display.template.layout' ) ?? 'default';

			$layout_template = 'archive-course.php';

			if ( 'layout1' === $layout ) {
				$layout_template = 'archive-course-1.php';
			} elseif ( 'layout2' === $layout ) {
				$layout_template = 'archive-course-2.php';
			}

			$template = masteriyo( 'template' )->locate( $layout_template );
		} elseif ( masteriyo_is_learn_page() ) {
			$template = $this->handle_learn_page();
		} elseif ( masteriyo_is_account_page() ) {
			if ( is_user_logged_in() ) {
				if ( ! masteriyo_get_setting( 'accounts_page.display.layout.enable_header_footer' ) ) {
					return masteriyo_locate_template( 'account-full-layout.php' );
				}
			}
		}

		if ( is_tax( 'course_cat' ) ) {
			$template = masteriyo_locate_template( 'archive-course-category.php' );
		}
		if ( is_author() && is_post_type_archive( PostType::COURSE ) ) {
			$template = masteriyo_locate_template( 'archive-instructor-courses.php' );
		}

		return $template;
	}

	/**
	 * Redirect to password reset form after setting password reset cookie.
	 *
	 * @since 1.0.0
	 */
	public function redirect_reset_password_link() {
		if ( masteriyo_is_account_page() && isset( $_GET['key'] ) && ( isset( $_GET['id'] ) || isset( $_GET['login'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// If available, get $user_id from query string parameter for fallback purposes.
			if ( isset( $_GET['login'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$user    = get_user_by( 'login', sanitize_user( wp_unslash( $_GET['login'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$user_id = $user ? $user->ID : 0;
			} else {
				$user_id = absint( $_GET['id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}

			// If the reset token is not for the current user, ignore the reset request (don't redirect).
			$logged_in_user_id = get_current_user_id();
			if ( $logged_in_user_id && $logged_in_user_id !== $user_id ) {
				masteriyo_add_notice( __( 'This password reset key is for a different user account. Please log out and try again.', 'learning-management-system' ), 'error' );
				return;
			}

			$value = sprintf( '%d:%s', $user_id, wp_unslash( $_GET['key'] ) ); // phpcs:ignore

			masteriyo_set_password_reset_cookie( $value );
			wp_safe_redirect(
				add_query_arg(
					array(
						'show-reset-form' => 'true',
					),
					masteriyo_get_account_endpoint_url( 'reset-password' )
				)
			);
			exit;
		}
	}

	/**
	 * Handles email verification.
	 *
	 * @since 1.6.12
	 *
	 * @return void
	 */
	public function masteriyo_email_verification_handler() {

		if ( ! masteriyo_is_email_verification_enabled() || ! masteriyo_is_account_page() || ! isset( $_GET['token'] ) || ! isset( $_GET['uid'] ) || ! isset( $_GET['nonce'] ) ) {
			return;
		}

		$uid           = isset( $_GET['uid'] ) ? absint( $_GET['uid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$confirm_token = isset( $_GET['token'] ) ? sanitize_key( $_GET['token'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$nonce         = isset( $_GET['nonce'] ) ? sanitize_key( $_GET['nonce'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! $uid || ! $confirm_token || ! $nonce ) {
			return;
		}

		$stored_key = get_user_meta( $uid, 'masteriyo_email_verification_token' . $uid, true );
		$expiration = get_user_meta( $uid, 'masteriyo_email_verification_token_expiration' . $uid, true );

		if ( ! $stored_key || ! $expiration ) {
			return;
		}

		if ( time() > $expiration || $confirm_token !== $stored_key || ! wp_verify_nonce( sanitize_key( wp_unslash( $nonce ) ), 'masteriyo_email_verification_nonce' ) ) {
			return;
		}
		$user = masteriyo_get_user( $uid );

		if ( is_null( $user ) || is_wp_error( $user ) ) {
			return;
		}

		if ( $user->has_roles( 'masteriyo_instructor' ) ) {
			$user->set_status( UserStatus::INACTIVE );
		} else {
			$user->set_status( UserStatus::HAM );
		}

		$user->save();

		/**
		 * Fires after the completion of user registration.
		 *
		 * @since 1.6.12
		 *
		 * @param array $user->get_id() The id of the user.
		 * @param Masteriyo\Database\Model $user Masteriyo\Database\Model object.
		 */
		do_action( 'masteriyo_after_user_registration_complete', $user->get_id(), $user );

		masteriyo_set_customer_auth_cookie( $uid );

		setcookie( 'isFirstTimeAfterEmailVerification', 'true', time() + ( DAY_IN_SECONDS * 30 ), '/' );

		delete_user_meta( $uid, 'masteriyo_email_verification_token' . $uid );
		delete_user_meta( $uid, 'masteriyo_email_verification_token_expiration' . $uid );

		$stored_redirect_url    = get_user_meta( $uid, '_masteriyo_registration_redirect_url', true );
		$account_page_permalink = masteriyo_get_page_permalink( 'account' ) . '/#/dashboard';

		$default_redirect_url = ! empty( $stored_redirect_url ) ? $stored_redirect_url : $account_page_permalink;

		if ( ! empty( $stored_redirect_url ) ) {
			delete_user_meta( $uid, '_masteriyo_registration_redirect_url' );
		}

		/**
		 * Filters redirection URL to redirect to after user registration.
		 *
		 * @since 1.0.0
		 *
		 * @param string $url Redirection URL.
		 * @param int $uid User ID.
		 */
		$redirection_url = apply_filters( 'masteriyo_registration_redirect_url', $default_redirect_url, $uid );

		$redirection_url = wp_validate_redirect( $redirection_url, $account_page_permalink );

		wp_redirect( $redirection_url ); //phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Resend the email verification email.
	 *
	 * @since 1.6.12
	 *
	 * @return void
	 */
	public static function resend_email_verification_email_handler() {
		if ( ! masteriyo_is_email_verification_enabled() || ! masteriyo_is_account_page() || ! isset( $_GET['uid'] ) || ! isset( $_GET['resend_email_verification'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$uid                       = isset( $_GET['uid'] ) ? absint( $_GET['uid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$resend_email_verification = isset( $_GET['resend_email_verification'] ) ? masteriyo_string_to_bool( $_GET['resend_email_verification'] ) : false; // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! $uid || ! $resend_email_verification ) {
			return;
		}

		$user = masteriyo_get_user( $uid );

		if ( is_null( $user ) || is_wp_error( $user ) ) {
			return;
		}

		if ( ! ( $user->has_roles( Roles::STUDENT ) || $user->has_roles( Roles::INSTRUCTOR ) ) ) {
			return;
		}

		if ( UserStatus::SPAM !== $user->get_status() ) {
			return;
		}

		EmailHooks::schedule_email_verification_email( $uid, $user );

		masteriyo_add_notice( __( 'An email has been sent to your inbox. Please confirm your email before logging in.', 'learning-management-system' ) );

	}

	/**
	 * Handles QR code login by validating the login token and redirecting to the account page if valid.
	 *
	 * Checks if QR login is enabled, if on the account page, and if the login token query params are set.
	 * Validates the token against the stored user meta. If valid, sets the auth cookie and redirects to account.
	 *
	 * @since 1.9.0
	 */
	public function qr_login_handler() {
		if ( ! masteriyo_is_qr_login_enabled() || ! masteriyo_is_account_page() || ! isset( $_GET['qr_login_token'] ) || ! isset( $_GET['uid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$uid       = isset( $_GET['uid'] ) ? absint( $_GET['uid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$login_key = isset( $_GET['qr_login_token'] ) ? sanitize_key( $_GET['qr_login_token'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! $uid || ! $login_key ) {
			return;
		}

		$stored_key = get_user_meta( $uid, 'masteriyo_login_via_qr_token', true );

		if ( ! $stored_key ) {
			return;
		}

		if ( $login_key !== $stored_key ) {
			return;
		}

		masteriyo_set_customer_auth_cookie( $uid );

		$account_page_permalink = masteriyo_get_page_permalink( 'account' ) . '/#/dashboard';

		$redirection_url = wp_validate_redirect( $account_page_permalink );

		wp_safe_redirect( $redirection_url );
		exit;
	}

	/**
	 * Handle email change confirmation.
	 *
	 * @since 1.16.1 [Free]
	 *
	 * This function checks if a valid token is present in the URL or if the current page is the account page.
	 * If a valid token is found, it retrieves the user ID associated with the token and updates the user's email
	 * address to the new email stored in user meta. After updating the email, it deletes the token and pending
	 * new email from user meta and redirects the user to the account dashboard page.
	 *
	 * @return void
	 */
	public function handle_change_email_confirmation() {
		if ( isset( $_GET['token'] ) && masteriyo_is_account_page() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$token     = sanitize_text_field( $_GET['token'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$user_id   = $this->get_user_id_by_token( $token );
			$user      = masteriyo_get_user( $user_id );
			$new_email = get_user_meta( $user_id, '_pending_new_email', true );
			if ( $user_id && hash_equals( get_user_meta( $user_id, '_email_change_token', true ), $token ) ) {
				wp_update_user(
					array(
						'ID'         => $user_id,
						'user_email' => $new_email,
					)
				);
				delete_user_meta( $user_id, '_email_change_token' );
				delete_user_meta( $user_id, '_pending_new_email' );
				$account_page_permalink = masteriyo_get_page_permalink( 'account' ) . '/#/dashboard';
				wp_safe_redirect( $account_page_permalink );
				exit;
			}
		}
	}


	/**
	 * Retrieve user ID by email change token.
	 *
	 * @since 1.16.1 [Free]
	 *
	 * This function queries the database to
	 *
	 *
	 * */
	public function get_user_id_by_token( $token ) {
		global $wpdb;
		$query = $wpdb->prepare( "SELECT user_id FROM {$wpdb->prefix}usermeta WHERE meta_key = '_email_change_token' AND meta_value = %s", $token );
		return $wpdb->get_var( $query ); //phpcs:ignore
	}

	/**
	 * Redirecting user to onboard or other page.
	 *
	 * @since 1.0.0
	 */
	public function admin_redirects() {

		if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		if ( ! get_transient( '_masteriyo_activation_redirect' ) ) {
			return;
		}

		delete_transient( '_masteriyo_activation_redirect' );

		$current_page = $_GET['page'] ?? '';
		if ( 'masteriyo-onboard' === $current_page || is_network_admin() || isset( $_GET['activate-multi'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( '1' !== get_option( 'masteriyo_first_time_activation_flag' ) ) {
			update_option( 'masteriyo_first_time_activation_flag', '1' );
			wp_safe_redirect( admin_url( 'index.php?page=masteriyo-onboard' ) );
			exit;
		}
	}


	/**
	 * Register order status.
	 *
	 * @since 1.0.0
	 */
	private function register_order_status() {
		$order_statuses = \masteriyo_get_order_statuses();

		foreach ( $order_statuses as $order_status => $values ) {
			register_post_status( $order_status, $values );
		}
	}

	/**
	 * Display admin notices.
	 *
	 * @since 1.0.0
	 */
	public function masteriyo_display_compatibility_notice() {
		if ( version_compare( get_bloginfo( 'version' ), '5.0', '<' ) ) {
			echo wp_sprintf(
				'<div class="notice notice-warning"><p><strong>%s</strong>: %s</p></div>',
				esc_html( masteriyo_get_plugin_name() ),
				esc_html(
					sprintf(
						/* translators: %s: the product's name */
						__( 'Minimum WordPress version required for %s to work is v5.0.', 'learning-management-system' ),
						masteriyo_get_plugin_name()
					)
				)
			);
		}
	}

	/**
	 * Add admin review notice.
	 *
	 * @since 1.4.0
	 */
	public function add_review_notice() {
		if ( ! masteriyo_is_show_review_notice() ) {
			return;
		}

		// The backend react app renders its own review notice (ReviewNotice.tsx) on Masteriyo screens.
		if ( masteriyo_is_admin_page() ) {
			return;
		}

		masteriyo_get_template( 'notices/ask-review.php' );
	}

	/**
	 * Display admin allow usage tracking notice.
	 *
	 * @since 1.6.7
	 */
	public function display_allow_usage_notice() {
		if ( masteriyo_show_usage_tracking_notice() ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedIf
			// masteriyo_get_template( 'notices/allow-usage-tracking.php' );
		}
	}

	/**
	 * Hide admin notices from Masteriyo admin screens.
	 *
	 * @since 1.0.0
	 */
	public function display_masteriyo_notices_only() {
		$page = isset( $_REQUEST['page'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		add_action(
			'admin_notices',
			function () {
				do_action( 'masteriyo_admin_notices' );
			}
		);

		if ( empty( $page ) || strpos( $page, 'masteriyo' ) === false ) {
			return;
		}

		// Remove all default notices.
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'user_admin_notices' );
		remove_all_actions( 'all_admin_notices' );

		/**
		 * Trigger the 'masteriyo_admin_notices' action.
		 *
		 * @since 1.15.0 [Free]
		 */
		do_action( 'masteriyo_admin_notices' );
	}

	/**
	 * Register custom tables within $wpdb object.
	 *
	 * @since 1.0.0
	 */
	public function define_tables() {
		global $wpdb;

		// List of tables without prefixes.
		$tables = array(
			'order_itemmeta'    => 'masteriyo_order_itemmeta',
			'user_activitymeta' => 'masteriyo_user_activitymeta',
			'user_itemmeta'     => 'masteriyo_user_itemmeta',
		);

		foreach ( $tables as $name => $table ) {
			$wpdb->$name    = $wpdb->prefix . $table;
			$wpdb->tables[] = $table;
		}
	}

	/**
	 * Handle Paypal IPN listener.
	 *
	 * @since 1.0.0
	 */
	public function handle_paypal_ipn() {
		// phpcs:disable
		if ( ( isset( $_POST['paypalListener'] ) && 'paypal_standard_IPN' === $_POST['paypalListener'] )
			|| isset( $_POST['test_ipn'] ) && '1' === $_POST['test_ipn'] ) {
			masteriyo( 'payment-gateways' )->get_available_payment_gateways();

			/**
			 * Fires in 'init' hook for handling paypal gateway.
			 *
			 * @since 1.0.0
			 */
			do_action( 'masteriyo_api_gateway_paypal' );
		}
		// phpcs:enable
	}

	/**
	 * Add image sizes.
	 *
	 * @since 1.0.0
	 */
	public function add_image_sizes() {
		add_image_size( 'masteriyo_single', 1584, 992, true );
		add_image_size( 'masteriyo_thumbnail', 540, 340, true );
		add_image_size( 'masteriyo_medium', 360, 224, true );
	}

	/**
	 * Disable wp dashboard and admin bar for student.
	 *
	 * @since 1.0.0
	 */
	public function restrict_wp_dashboard_and_admin_bar() {
		// If admin and instructor have students role, giving dashboard access.
		if ( masteriyo_is_current_user_admin() || masteriyo_is_current_user_instructor() ) {
			return;
		}

		if ( masteriyo_is_current_user_student() ) {
			add_filter( 'show_admin_bar', '__return_false' );

			if ( ! is_admin() || defined( 'DOING_AJAX' ) ) {
				return;
			}

			wp_safe_redirect( home_url() );

			exit;
		}
	}

	/**
	 * Register custom kses allowed html.
	 *
	 * @since 1.3.10
	 *
	 * @return array
	 */
	public function register_custom_kses_allowed_html( $allowed_tags, $context ) {

		// Add iframe and style to the list of allowed tags in 'post' context.
		if ( 'post' === $context ) {
			$allowed_tags = masteriyo_add_iframe_to_post_context( $allowed_tags );
			$allowed_tags = masteriyo_add_style_to_post_context( $allowed_tags );
		}

		$custom_context = array( 'masteriyo_image', 'masteriyo_pagination' );

		if ( ! in_array( $context, $custom_context, true ) ) {
			return $allowed_tags;
		}

		switch ( $context ) {
			case 'masteriyo_image':
				return array(
					'div'  => array(
						'class'  => true,
						'id'     => true,
						'data-*' => true,
					),
					'span' => array(
						'class'  => true,
						'id'     => true,
						'data-*' => true,
					),
					'img'  => array(
						'width'    => true,
						'height'   => true,
						'src'      => true,
						'class'    => true,
						'id'       => true,
						'alt'      => true,
						'loading'  => true,
						'srcset'   => true,
						'longdesc' => true,
						'sizes'    => true,
						'data-*'   => true,
					),
				);
			case 'masteriyo_pagination':
				return array(
					'ul'   => array(
						'class' => array(),
					),
					'li'   => array(
						'class' => array(),
					),
					'span' => array(
						'class'        => array(),
						'aria-current' => array(),
					),
					'a'    => array(
						'class' => array(),
						'href'  => array(),
					),
					'svg'  => array(
						'class'   => array(),
						'xmlns'   => array(),
						'width'   => array(),
						'height'  => array(),
						'viewBox' => array(),
					),
					'path' => array(
						'd' => array(),
					),
				);
			default:
				return $allowed_tags;
		}
	}

	/**
	 * Return learn page template.
	 *
	 * @since 1.4.1
	 *
	 * @return string
	 */
	protected function handle_learn_page() {
		$preview   = masteriyo_string_to_bool( get_query_var( 'mto-preview', false ) );
		$course_id = get_query_var( 'course_name', 0 );

		if ( '' === get_option( 'permalink_structure' ) || $preview ) {
			$course_id = get_query_var( 'course_name', 0 );
		} else {
			$course_slug = get_query_var( 'course_name', '' );

			if ( empty( $course_slug ) ) {
				wp_safe_redirect( add_query_arg( 'masteriyo_error', 'course_not_found', \masteriyo_get_learner_home_url() ), 307 );
				exit();
			}

			$courses = get_posts(
				array(
					'post_type'   => 'mto-course',
					'name'        => $course_slug,
					'numberposts' => 1,
					'fields'      => 'ids',
					'post_status' => array( PostStatus::PUBLISH, PostStatus::PVT ),
				)
			);

			$course_id = is_array( $courses ) ? array_shift( $courses ) : 0;
		}

		$course = masteriyo_get_course( $course_id );

		// Bail early if the course doesn't exits.
		if ( is_null( $course ) ) {
			wp_safe_redirect( add_query_arg( 'masteriyo_error', 'course_not_found', \masteriyo_get_learner_home_url() ), 307 );
			exit();
		}

		/**
		 * Enrolls a member in a course based on their membership status.
		 *
		 * This action hook triggers the process of enrolling a user directly into a course,
		 * bypassing the standard checkout page, based on their membership level/status.
		 * It should be used in conjunction with a membership management system.
		 *
		 * @since 2.7.3
		 *
		 * @param int $course_id The ID of the course to enroll the user in.
		 * @param int $user_id The ID of the user to enroll in the course.
		 */
		do_action( 'masteriyo_enroll_member_in_course', $course_id, get_current_user_id() );

		if ( ! ( $preview && masteriyo_is_course_previewable( $course ) ) ) {
			if ( CourseAccessMode::OPEN === $course->get_access_mode() && ! is_user_logged_in() ) {
				// Bail early if the course status is private.
				if ( PostStatus::PVT === $course->get_status() ) {
					wp_safe_redirect( add_query_arg( 'masteriyo_error', 'access_denied', \masteriyo_get_learner_home_url( $course ) ), 307 );
					exit();
				}

				masteriyo( 'session' )->set_user_session_cookie( true );
			} elseif ( ! masteriyo_can_start_course( $course_id ) && masteriyo_course_has_previewable_lessons( $course_id ) ) {
					masteriyo( 'session' )->set_user_session_cookie( true );
			} else {
				$query = new UserCourseQuery(
					array(
						'course_id' => $course_id,
						'user_id'   => get_current_user_id(),
					)
				);

				$user_courses = $query->get_user_courses();

				// Bail early if the user course doesn't exists and course status is private.
				if ( empty( $user_courses ) && PostStatus::PVT === $course->get_status() && ! masteriyo_is_current_user_admin() && ! masteriyo_is_current_user_instructor() ) {
					wp_safe_redirect( add_query_arg( 'masteriyo_error', 'not_enrolled', \masteriyo_get_learner_home_url( $course ) ), 307 );
					exit();
				}

				if (
					empty( $user_courses ) &&
					(
						in_array( $course->get_access_mode(), array( CourseAccessMode::OPEN, CourseAccessMode::NEED_REGISTRATION ), true ) ||
						masteriyo_check_course_content_access_for_current_user( $course )
					)
				) {
					/** @var \Masteriyo\Models\UserCourse $user_courses */
					$user_courses = masteriyo( 'user-course' );
					$user_courses->set_status( UserCourseStatus::ACTIVE );
					$user_courses->set_course_id( $course_id );
					$user_courses->set_user_id( get_current_user_id() );
					$user_courses->set_date_start( time() );
					$user_courses->save();
					$user_courses->set_object_read( true );
				}

				if ( ! empty( $user_courses ) && ! masteriyo_is_current_user_admin() && ! masteriyo_current_user_has_instructor_role() ) {
					$user = get_user_by( 'id', absint( get_current_user_id() ) );

					if ( $user && ! in_array( Roles::STUDENT, (array) $user->roles, true ) ) {
						$user->add_role( Roles::STUDENT );
					}
				}

				if ( empty( $user_courses ) || ! masteriyo_can_start_course( $course_id, get_current_user_id() ) ) {
					$error = empty( $user_courses ) ? 'not_enrolled' : 'access_denied';
					wp_safe_redirect( add_query_arg( 'masteriyo_error', $error, \masteriyo_get_learner_home_url( $course ) ), 307 );
					exit();
				}
			}
		}

		/**
		 * Fires at the end of learn page handle.
		 *
		 * @since 1.5.10
		 *
		 * @param \Masteriyo\Models\Course $course Course object.
		 */
		do_action( 'masteriyo_after_learn_page_process', $course );

		return masteriyo_locate_template( 'learn.php' );
	}

	/**
	 * Allow admin access to approved instructor.
	 *
	 * Compatibility with WooCommerce
	 *
	 * @see https://github.com/woocommerce/woocommerce/blob/f04e0761a6c200e57e8a9df45c62b5e76b2f058a/plugins/woocommerce/includes/admin/class-wc-admin.php#L157
	 *
	 * @since 1.5.3
	 *
	 * @param boolean $prevent_access
	 * @return boolean
	 */
	public function prevent_admin_access( $prevent_access ) {
		$instructor = masteriyo_get_current_instructor();

		if ( $instructor ) {
			$prevent_access = $instructor->is_active() ? false : true;
		}

		return $prevent_access;
	}

	/**
	 * Update user course status.
	 *
	 * Status changes from an order older than the enrollment's current order
	 * are ignored: a stale order must not re-activate or deactivate an
	 * enrollment that a newer purchase owns.
	 *
	 * @since 1.5.4
	 *
	 * @param integer $id order ID.
	 * @param string $old_status Old status.
	 * @param string $new_status New status.
	 * @param \Masteriyo\Models\Order\Order $order The order object.
	 */
	public function update_user_course_status( $order_id, $from, $to, $order ) {

		foreach ( $order->get_items() as $order_item ) {
			if ( masteriyo_is_bundle_order_item( $order_item ) ) {
				return;
			}

			$user_course = masteriyo_get_user_course_by_user_and_course( $order->get_customer_id(), $order_item->get_course_id() );

			if ( $user_course ) {
				// Stale: a newer order owns this enrollment.
				$enrollment_order_id = absint( $user_course->get_order_id( 'edit' ) );
				if ( $enrollment_order_id && absint( $order_id ) < $enrollment_order_id ) {
					continue;
				}

				$status = OrderStatus::COMPLETED === $order->get_status() ? UserCourseStatus::ACTIVE : UserCourseStatus::INACTIVE;
				$user_course->set_status( $status );
				$user_course->save();
			}
		}
	}

	/**
	 * Modify start URL or courses with memberships.
	 *
	 * @since 1.8.0
	 *
	 * @param string $url start URL.
	 * @param \Masteriyo\Models\Course $course Course object.
	 * @param boolean $append_first_lesson_or_quiz Whether to append first lesson or quiz or not.
	 *
	 * @return string
	 */
	public function modify_start_url( $url, $course, $append_first_lesson_or_quiz ) {

		if ( $course && post_password_required( get_post( $course->get_id() ) ) ) {
			$base_url = ( function_exists( 'is_feed' ) && is_feed() ) || ( function_exists( 'is_404' ) && is_404() ) ? $course->get_permalink() : '';

			$url = add_query_arg(
				array(
					'add-to-cart' => $course->get_id(),
				),
				$base_url
			);
		}

		return $url;

	}

	/**
	 * Adds order item meta for a given order item.
	 *
	 * Ensures meta data is not duplicated by checking if the order item meta already exists in the database.
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int $item_id The order item ID.
	 * @param \Masteriyo\Models\Order\OrderItemCourse $item The order item object.
	 *
	 * @param int $order_id The order ID.
	 */
	public function add_order_item_meta( $item_id, $item, $order_id ) {
		global $wpdb;

		if ( ! $wpdb || ! $item_id || ! $item || ! $order_id ) {
			return;
		}

		if ( ! in_array( 'woocommerce/woocommerce.php', get_option( 'active_plugins', array() ), true ) ) {
			return;
		}

		$table_name = $wpdb->prefix . 'masteriyo_order_itemmeta';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table_name} WHERE order_item_id = %d",
				$item_id
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( $count > 0 ) {
			return;
		}

		$itemmeta_data = masteriyo_build_item_meta_data( $item_id, $item );

		if ( ! is_array( $itemmeta_data ) || empty( $itemmeta_data ) ) {
			return;
		}

		masteriyo_insert_item_meta_batch( $itemmeta_data );
	}

	/**
	 * Updates the status to 'inactive' for users who do not exist.
	 *
	 * @since 1.9.3 [Free]
	 *
	 * @param int $user_id
	 *
	 * @return void
	 */
	public function update_invalid_users_status( $user_id ) {
		global $wpdb;

		if ( ! $wpdb ) {
			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}masteriyo_user_items
					SET status = 'inactive'
					WHERE user_id = %d",
				absint( $user_id )
			)
		);
	}

	/**
	 * Adds a lock icon to the course items if the user is not enrolled in the course and the lesson preview is not enabled.
	 *
	 * @since 1.13.0 [Free]
	 *
	 * @param string $html The HTML to modify.
	 * @param mixed $object The object to check for enrollment and lesson preview.
	 *
	 * @return string The modified HTML with the lock icon added if applicable.
	 */
	public function add_lock_icon( $object ) {
		if ( is_null( $object ) || is_wp_error( $object ) ) {
			return;
		}

		if ( ! method_exists( $object, 'get_course_id' ) || masteriyo_is_user_enrolled_in_course( $object->get_course_id() ) ) {
			return;
		}

		if ( $object instanceof \Masteriyo\Models\Lesson && masteriyo_is_lesson_previewable( $object ) ) {
			return;
		}

		echo '<svg xmlns="http://www.w3.org/2000/svg" fill="#424360" viewBox="0 0 24 24">
  <path d="M19.2 12.91a.905.905 0 0 0-.9-.91H5.7c-.497 0-.9.407-.9.91v6.363c0 .502.403.909.9.909h12.6c.497 0 .9-.407.9-.91V12.91Zm1.8 6.363C21 20.779 19.791 22 18.3 22H5.7C4.209 22 3 20.779 3 19.273v-6.364c0-1.506 1.209-2.727 2.7-2.727h12.6c1.491 0 2.7 1.22 2.7 2.727v6.364Z"/>
  <path d="M15.6 11.09V7.456c0-.965-.38-1.89-1.055-2.571A3.581 3.581 0 0 0 12 3.818a3.58 3.58 0 0 0-2.545 1.066A3.655 3.655 0 0 0 8.4 7.454v3.637a.905.905 0 0 1-.9.909.905.905 0 0 1-.9-.91V7.456c0-1.447.57-2.834 1.582-3.857A5.372 5.372 0 0 1 12 2c1.432 0 2.805.575 3.818 1.598A5.482 5.482 0 0 1 17.4 7.455v3.636a.905.905 0 0 1-.9.909.905.905 0 0 1-.9-.91Z"/>
</svg>';
	}

	/**
	 * Adds a lock icon to the course items if the user is not enrolled in the course and the lesson preview is not enabled.
	 *
	 * @since 1.13.0 [Free]
	 *
	 * @param mixed $object The object to check for enrollment and lesson preview.
	 *
	 * @return void
	 */
	public function add_lock_icon_template_1( $object ) {
		if ( is_null( $object ) || is_wp_error( $object ) ) {
			return;
		}

		if ( ! method_exists( $object, 'get_course_id' ) || masteriyo_is_user_enrolled_in_course( $object->get_course_id() ) ) {
			return;
		}

		if ( $object instanceof \Masteriyo\Models\Lesson && masteriyo_is_lesson_previewable( $object ) ) {
			return;
		}

		echo '<svg class="masteriyo-course-item-lock" xmlns="http://www.w3.org/2000/svg" fill="#424360" viewBox="0 0 24 24">
  <path d="M19.2 12.91a.905.905 0 0 0-.9-.91H5.7c-.497 0-.9.407-.9.91v6.363c0 .502.403.909.9.909h12.6c.497 0 .9-.407.9-.91V12.91Zm1.8 6.363C21 20.779 19.791 22 18.3 22H5.7C4.209 22 3 20.779 3 19.273v-6.364c0-1.506 1.209-2.727 2.7-2.727h12.6c1.491 0 2.7 1.22 2.7 2.727v6.364Z"/>
  <path d="M15.6 11.09V7.456c0-.965-.38-1.89-1.055-2.571A3.581 3.581 0 0 0 12 3.818a3.58 3.58 0 0 0-2.545 1.066A3.655 3.655 0 0 0 8.4 7.454v3.637a.905.905 0 0 1-.9.909.905.905 0 0 1-.9-.91V7.456c0-1.447.57-2.834 1.582-3.857A5.372 5.372 0 0 1 12 2c1.432 0 2.805.575 3.818 1.598A5.482 5.482 0 0 1 17.4 7.455v3.636a.905.905 0 0 1-.9.909.905.905 0 0 1-.9-.91Z"/>
</svg>';
	}

	/**
	 * Ensures fatal errors are logged so they can be picked up in the status report.
	 *
	 * @since 2.12.2
	 */
	public function log_errors() {
		$error = error_get_last();

		if ( $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
			$logger = masteriyo_get_logger();

			$logger->critical(
				/* translators: 1: error message 2: file name and path 3: line number */
				sprintf( __( '%1$s in %2$s on line %3$s', 'learning-management-system' ), $error['message'], $error['file'], $error['line'] ) . PHP_EOL,
				array(
					'source' => 'fatal-errors',
				)
			);
		}
	}

	/**
	 * Filter for _doing_it_wrong() calls.
	 *
	 * @since 2.18.2
	 *
	 * @param bool|mixed $trigger       Whether to trigger the error for _doing_it_wrong() calls. Default true.
	 * @param string     $function_name The function that was called.
	 * @param string     $message       A message explaining what has been done incorrectly.
	 * @param string     $version       The version of WordPress where the message was added.
	 *
	 * @return bool
	 */
	/**
	 * Render the floating preview pill on every frontend page via wp_footer.
	 */
	public function render_student_preview_banner(): void {
		if ( masteriyo_validate_preview_originator_cookie() === null ) {
			return;
		}
		masteriyo_get_template( 'student-preview-frontend-banner.php', $this->get_student_preview_banner_args() );
	}

	/**
	 * Render the dismissible layout hint card on the single course page for
	 * users who can manage Masteriyo settings.
	 *
	 * Rendered as a floating overlay via wp_footer, not a template hook, so it
	 * works on every layout — including theme overrides and future layouts
	 * whose templates never fire masteriyo_before_single_course.
	 */
	public function render_single_course_layout_notice(): void {
		if ( ! masteriyo_is_single_course_page() ) {
			return;
		}

		if ( ! current_user_can( 'manage_masteriyo_settings' ) ) {
			return;
		}

		if ( get_user_meta( get_current_user_id(), 'masteriyo_dismissed_single_course_layout_notice', true ) ) {
			return;
		}

		/**
		 * Filters whether the single course layout hint is shown to settings managers.
		 *
		 * @param bool $show Whether to show the hint. Default true.
		 */
		if ( ! apply_filters( 'masteriyo_show_single_course_layout_notice', true ) ) {
			return;
		}

		masteriyo_get_template(
			'single-course/layout-hint.php',
			array(
				'settings_url' => admin_url( 'admin.php?page=masteriyo#/courses?status=settings&first=single-course-page&second=display' ),
			)
		);
	}

	/**
	 * Build the template args for the frontend preview banner.
	 *
	 * @return array{exit_url: string, switcher_label: string, button_color: string, button_hover_color: string}
	 */
	private function get_student_preview_banner_args(): array {
		$originator  = masteriyo_validate_preview_originator_cookie();
		$admin_id    = $originator ? $originator['admin_id'] : 0;
		$admin_user  = $admin_id ? get_userdata( $admin_id ) : null;
		$admin_roles = $admin_user ? (array) $admin_user->roles : array();

		$switcher_label = in_array( Roles::INSTRUCTOR, $admin_roles, true )
			? __( 'Switch to Instructor', 'learning-management-system' )
			: __( 'Switch to Admin', 'learning-management-system' );

		$button_color = (string) masteriyo_get_setting( 'general.styling.button_color' );
		if ( '' === trim( $button_color ) ) {
			$button_color = '#4584FF';
		}

		$button_hover_color = (string) masteriyo_get_setting( 'general.styling.button_hover_color' );
		if ( '' === trim( $button_hover_color ) ) {
			$button_hover_color = '#2B6CB0';
		}

		return array(
			'exit_url'           => add_query_arg( 'mto-exit-student-preview', '1', home_url( '/' ) ),
			'switcher_label'     => $switcher_label,
			'button_color'       => $button_color,
			'button_hover_color' => $button_hover_color,
		);
	}

	public function masteriyo_filter_doing_it_wrong_trigger_error( $trigger, $function_name, $message, $version ) {

		$trigger       = (bool) $trigger;
		$function_name = (string) $function_name;
		$message       = (string) $message;

		$is_trigger_for_masteriyo = '_load_textdomain_just_in_time' === $function_name && strpos( $message, '<code>learning-management-system' ) !== false;
		return $is_trigger_for_masteriyo ? false : $trigger;
	}

	/**
	 * Synchronizes the theme's global colors with Masteriyo.
	 *
	 * Runs on customize_save_after, so only when a changeset actually
	 * publishes — never on draft or scheduled saves. Dispatches to a
	 * theme-specific color extractor based on the parent theme slug, then
	 * applies the resolved primary/secondary colors to Masteriyo.
	 *
	 * @param \WP_Customize_Manager $manager The customize manager.
	 */
	public function sync_theme_global_colors( $manager ) {
		$theme = wp_get_theme();

		if ( ! $theme || ! $manager instanceof \WP_Customize_Manager ) {
			return;
		}

		$data = (array) $manager->changeset_data();
		$slug = $theme->get_template();

		$colors = array();

		if ( 'elearning' === $slug ) {
			$colors = $this->extract_elearning_colors( $data );
		} elseif ( 'neve' === $slug ) {
			$colors = $this->extract_neve_colors( $data );
		}

		if ( empty( $colors['primary'] ) && empty( $colors['secondary'] ) ) {
			return;
		}

		// Raw writes (a full save would persist every default, blocking currency
		// inference) skip the model's sanitizers, and these values land in front-end
		// inline CSS — sanitize here like Setting::sanitize() did.
		$primary   = is_string( $colors['primary'] ?? null ) ? sanitize_text_field( $colors['primary'] ) : '';
		$secondary = is_string( $colors['secondary'] ?? null ) ? sanitize_text_field( $colors['secondary'] ) : '';

		if ( $primary ) {
			masteriyo_set_raw_setting( 'general.styling.primary_color', $primary );
			masteriyo_set_raw_setting( 'general.styling.primary_color_for_learn_page', $primary );
			masteriyo_set_raw_setting( 'general.styling.button_color', $primary );
		}

		if ( $secondary ) {
			masteriyo_set_raw_setting( 'general.styling.button_hover_color', $secondary );
		}
	}

	/**
	 * Look up a theme_mod entry in changeset data.
	 *
	 * Core namespaces theme_mod changeset keys with the stylesheet slug, so a
	 * child theme's key is e.g. `neve-child::neve_global_colors`. Falls back
	 * to the template slug for changesets written under the parent theme.
	 *
	 * @param array  $data       The changeset data.
	 * @param string $setting_id The un-namespaced setting ID.
	 *
	 * @return array The changeset entry, or an empty array.
	 */
	private function get_changeset_theme_mod( $data, $setting_id ) {
		foreach ( array_unique( array( get_stylesheet(), get_template() ) ) as $slug ) {
			if ( isset( $data[ "{$slug}::{$setting_id}" ] ) && is_array( $data[ "{$slug}::{$setting_id}" ] ) ) {
				return $data[ "{$slug}::{$setting_id}" ];
			}
		}

		return array();
	}

	/**
	 * Extract primary and secondary colors from the Elearning theme changeset.
	 *
	 * @param array $data The customizer changeset save data.
	 *
	 * @return array { primary: string|null, secondary: string|null }
	 */
	private function extract_elearning_colors( $data ) {
		$palette = $this->get_changeset_theme_mod( $data, 'elearning_color_palette' );

		$colors = isset( $palette['value']['colors'] ) && is_array( $palette['value']['colors'] )
			? $palette['value']['colors']
			: array();

		return array(
			'primary'   => isset( $colors['elearning-color-1'] ) ? $colors['elearning-color-1'] : null,
			'secondary' => isset( $colors['elearning-color-2'] ) ? $colors['elearning-color-2'] : null,
		);
	}

	/**
	 * Extract primary and secondary colors from the Neve theme changeset.
	 *
	 * @param array $data The customizer changeset save data.
	 *
	 * @return array { primary: string|null, secondary: string|null }
	 */
	private function extract_neve_colors( $data ) {
		$setting = $this->get_changeset_theme_mod( $data, 'neve_global_colors' );

		$palettes = isset( $setting['value']['palettes'] ) && is_array( $setting['value']['palettes'] )
			? $setting['value']['palettes']
			: array();

		if ( empty( $palettes ) ) {
			return array();
		}

		$active = isset( $setting['value']['activePalette'] ) ? $setting['value']['activePalette'] : 'base';

		$colors = isset( $palettes[ $active ]['colors'] ) && is_array( $palettes[ $active ]['colors'] )
			? $palettes[ $active ]['colors']
			: array();

		return array(
			'primary'   => isset( $colors['nv-primary-accent'] ) ? $colors['nv-primary-accent'] : null,
			'secondary' => isset( $colors['nv-secondary-accent'] ) ? $colors['nv-secondary-accent'] : null,
		);
	}
}
