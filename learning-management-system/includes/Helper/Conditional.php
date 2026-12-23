<?php

//As this files autoload from composer.
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Conditional functions.
 *
 * @since 1.0.0
 */

use Masteriyo\Constants;
use Masteriyo\PostType\PostType;
use Masteriyo\Models\CourseReview;
use Masteriyo\Query\UserCourseQuery;
use Masteriyo\Enums\OrderStatus;
use Masteriyo\Enums\CourseAccessMode;
use Masteriyo\AddonsFramework\Addons;
use Masteriyo\Query\CourseProgressQuery;

if ( ! function_exists( 'masteriyo_is_filtered' ) ) {
	/**
	 * masteriyo_Is_filtered - Returns true when filtering products using layered nav or price sliders.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	function masteriyo_is_filtered() {
		/**
		 * Filters boolean: true when filtering products using layered nav or price sliders.
		 *
		 * @since 1.0.0
		 *
		 * @param boolean $bool True when filtering products using layered nav or price sliders
		 */
		return apply_filters( 'masteriyo_is_filtered', false );
	}
}

if ( ! function_exists( 'masteriyo_is_load_login_form_assets' ) ) {
	/**
	 * Check if assets for login form should be loaded.
	 *
	 * @since 1.0.0
	 *
	 * @return boolean
	 */
	function masteriyo_is_load_login_form_assets() {
		return ! is_user_logged_in() && masteriyo_is_account_page();
	}
}

if ( ! function_exists( 'masteriyo_registration_is_generate_username' ) ) {
	/**
	 * Check if the username should be generated for new users.
	 *
	 * @since 1.0.0
	 *
	 * @return boolean
	 */
	function masteriyo_registration_is_generate_username() {
		/**
		 * Filters whether the username should be generated for new users during registration.
		 *
		 * @since 1.9.0
		 *
		 * @param bool $generate_username Whether the username should be generated for new users. Use the filter to return true if username generation is enabled, or false otherwise.
		 *
		 * @return bool The filtered value indicating whether the username should be generated for new users.
		 */
		return apply_filters( 'masteriyo_registration_is_generate_username', 'yes' === get_option( 'masteriyo_registration_is_generate_username', 'no' ) );
	}
}

if ( ! function_exists( 'masteriyo_registration_is_generate_password' ) ) {
	/**
	 * Check if the password should be generated for new users.
	 *
	 * @since 1.0.0
	 *
	 * @return boolean
	 */
	function masteriyo_registration_is_generate_password() {
		/**
		 * Filters whether the password should be generated for new users during registration.
		 *
		 * @since 1.6.12
		 *
		 * @param bool $generate_password Whether the password should be generated for new users. Use the filter to return true if password generation is enabled, or false otherwise.
		 *
		 * @return bool The filtered value indicating whether the password should be generated for new users.
		 */
		return apply_filters( 'masteriyo_registration_is_generate_password', 'yes' === get_option( 'masteriyo_registration_is_generate_password', 'no' ) );
	}
}

if ( ! function_exists( 'masteriyo_registration_is_auth_new_user' ) ) {
	/**
	 * Check if new users should be logged in after registration.
	 *
	 * @since 1.0.0
	 *
	 * @return boolean
	 */
	function masteriyo_registration_is_auth_new_user() {
		return 'yes' === get_option( 'masteriyo_registration_is_auth_new_user', 'yes' );
	}
}

/**
 * What type of request is this?
 *
 * @since 1.0.0
 *
 * @param  string $type admin, ajax, cron or frontend.
 * @return bool
 */
function masteriyo_is_request( $type ) {
	switch ( $type ) {
		case 'admin':
			return is_admin();
		case 'ajax':
			return defined( 'DOING_AJAX' );
		case 'cron':
			return defined( 'DOING_CRON' );
		case 'frontend':
			return ( ! is_admin() || defined( 'DOING_AJAX' ) ) && ! defined( 'DOING_CRON' ) && ! masteriyo_is_rest_api_request();
	}
}

/**
 * Returns true if the request is a non-legacy REST API request.
 *
 * Legacy REST requests should still run some extra code for backwards compatibility.
 *
 * @todo: replace this function once core WP function is available: https://core.trac.wordpress.org/ticket/42061.
 *
 * @since 1.0.0
 *
 * @return bool
 */
function masteriyo_is_rest_api_request() {
	if ( empty( $_SERVER['REQUEST_URI'] ) ) {
		return false;
	}

	$rest_prefix         = trailingslashit( rest_get_url_prefix() );
	$is_rest_api_request = ( false !== strpos( $_SERVER['REQUEST_URI'], $rest_prefix ) ); // phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$is_rest_api_request = ( ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) );

	/**
	 * Filters boolean: true if current request is an API request.
	 *
	 * @since 1.0.0
	 *
	 * @param boolean $bool true if current request is an API request.
	 */
	return apply_filters( 'masteriyo_is_rest_api_request', $is_rest_api_request );
}

/**
 * Is masteriyo in debug enabled.
 *
 * @since 1.0.0
 *
 * @return bool
 */
function masteriyo_is_debug_enabled() {
	return (bool) Constants::get( 'MASTERIYO_DEBUG' );
}

/**
 * Is masteriyo admin page.
 *
 * @since 1.0.0
 *
 * @return bool
 */
function masteriyo_is_admin_page() {
	if ( ! is_admin() ) {
		return false;
	}

	$screen = get_current_screen();
	return $screen && 'toplevel_page_masteriyo' === $screen->id ? true : false;
}


/**
 * Check if the current page is a single course page.
 *
 * @since 1.0.0
 *
 * @return boolean
 */
function masteriyo_is_single_course_page() {
	return is_singular( PostType::COURSE );
}

/**
 * Check if the current page is a course archive page.
 *
 * @since 1.0.0
 *
 * @since 1.9.0 Added $check_shortcode
 *
 * @param bool $check_shortcode Check if the page has the shortcode.
 *
 * @return boolean
 */
function masteriyo_is_courses_page( $check_shortcode = false ) {
	global $post;

	if ( is_post_type_archive( PostType::COURSE ) || is_page( masteriyo_get_page_id( 'courses' ) ) ) {
		return true;
	}

	if ( $check_shortcode ) {
		if ( ( $post && isset( $post->post_content ) && has_shortcode( $post->post_content, 'masteriyo_courses' ) ) ) {
			return true;
		}
	}

	if ( has_block( 'masteriyo/courses', $post ) || has_block( 'masteriyo/course-search-form', $post ) ) {
		return true;
	}

	return false;
}

if ( ! function_exists( 'masteriyo_prices_include_tax' ) ) {

	/**
	 * Are prices inclusive of tax?
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	function masteriyo_prices_include_tax() {
		if ( ! masteriyo_is_tax_enabled() ) {
			return false;
		}

		$prices_include_tax = get_option( 'masteriyo_prices_include_tax' ) === 'yes';

		/**
		 * Filters boolean: true if prices should include tax.
		 *
		 * @since 1.0.0
		 *
		 * @param boolean $bool true if prices should include tax.
		 */
		return apply_filters( 'masteriyo_prices_include_tax', $prices_include_tax );
	}
}

/**
 * Validates a phone number using a regular expression.
 *
 * @since 1.0.0
 *
 * @param  string $phone Phone number to validate.
 * @return bool
 */
function masteriyo_is_phone( $phone ) {
	// Remove all allowed characters from the phone number.
	$cleaned_phone = trim( preg_replace( '/[\s\#0-9_\-\+\/\(\)\.]/', '', $phone ) );

	// If any characters remain after cleaning, it's not a valid phone number.
	return strlen( $cleaned_phone ) === 0;
}

/**
 * Checks for a valid postcode.
 *
 * @since 1.0.0
 *
 * @param  string $postcode Postcode to validate.
 * @param  string $country  Country to validate the postcode for.
 * @return bool
 */
function masteriyo_is_postcode( $postcode, $country ) {
	if ( strlen( trim( preg_replace( '/[\s\-A-Za-z0-9]/', '', $postcode ) ) ) > 0 ) {
		return false;
	}

	switch ( $country ) {
		case 'AT':
			$valid = (bool) preg_match( '/^([0-9]{4})$/', $postcode );
			break;
		case 'BA':
			$valid = (bool) preg_match( '/^([7-8]{1})([0-9]{4})$/', $postcode );
			break;
		case 'BE':
			$valid = (bool) preg_match( '/^([0-9]{4})$/i', $postcode );
			break;
		case 'BR':
			$valid = (bool) preg_match( '/^([0-9]{5})([-])?([0-9]{3})$/', $postcode );
			break;
		case 'CH':
			$valid = (bool) preg_match( '/^([0-9]{4})$/i', $postcode );
			break;
		case 'DE':
			$valid = (bool) preg_match( '/^([0]{1}[1-9]{1}|[1-9]{1}[0-9]{1})[0-9]{3}$/', $postcode );
			break;
		case 'ES':
		case 'FR':
		case 'IT':
			$valid = (bool) preg_match( '/^([0-9]{5})$/i', $postcode );
			break;
		case 'GB':
			$valid = masteriyo_is_gb_postcode( $postcode );
			break;
		case 'HU':
			$valid = (bool) preg_match( '/^([0-9]{4})$/i', $postcode );
			break;
		case 'IE':
			$valid = (bool) preg_match( '/([AC-FHKNPRTV-Y]\d{2}|D6W)[0-9AC-FHKNPRTV-Y]{4}/', masteriyo_normalize_postcode( $postcode ) );
			break;
		case 'IN':
			$valid = (bool) preg_match( '/^[1-9]{1}[0-9]{2}\s{0,1}[0-9]{3}$/', $postcode );
			break;
		case 'JP':
			$valid = (bool) preg_match( '/^([0-9]{3})([-]?)([0-9]{4})$/', $postcode );
			break;
		case 'PT':
			$valid = (bool) preg_match( '/^([0-9]{4})([-])([0-9]{3})$/', $postcode );
			break;
		case 'PR':
		case 'US':
			$valid = (bool) preg_match( '/^([0-9]{5})(-[0-9]{4})?$/i', $postcode );
			break;
		case 'CA':
			// CA Postal codes cannot contain D,F,I,O,Q,U and cannot start with W or Z. https://en.wikipedia.org/wiki/Postal_codes_in_Canada#Number_of_possible_postal_codes.
			$valid = (bool) preg_match( '/^([ABCEGHJKLMNPRSTVXY]\d[ABCEGHJKLMNPRSTVWXYZ])([\ ])?(\d[ABCEGHJKLMNPRSTVWXYZ]\d)$/i', $postcode );
			break;
		case 'PL':
			$valid = (bool) preg_match( '/^([0-9]{2})([-])([0-9]{3})$/', $postcode );
			break;
		case 'CZ':
		case 'SK':
			$valid = (bool) preg_match( '/^([0-9]{3})(\s?)([0-9]{2})$/', $postcode );
			break;
		case 'NL':
			$valid = (bool) preg_match( '/^([1-9][0-9]{3})(\s?)(?!SA|SD|SS)[A-Z]{2}$/i', $postcode );
			break;
		case 'SI':
			$valid = (bool) preg_match( '/^([1-9][0-9]{3})$/', $postcode );
			break;
		case 'LI':
			$valid = (bool) preg_match( '/^(94[8-9][0-9])$/', $postcode );
			break;
		default:
			$valid = true;
			break;
	}

	/**
	 * Validate postcode.
	 *
	 * @since 1.0.0
	 *
	 * @param boolean $is_valid True if the given postcode is valid.
	 * @param string $postcode Postcode to validate.
	 * @param string $country Country to validate the postcode for.
	 */
	return apply_filters( 'masteriyo_validate_postcode', $valid, $postcode, $country );
}


/**
 * Check if is a GB postcode.
 *
 * @since 1.0.0
 *
 * @param  string $to_check A postcode.
 * @return bool
 */
function masteriyo_is_gb_postcode( $to_check ) {
	// Permitted letters depend upon their position in the postcode.
	// https://en.wikipedia.org/wiki/Postcodes_in_the_United_Kingdom#Validation.
	$alpha1 = '[abcdefghijklmnoprstuwyz]'; // Character 1.
	$alpha2 = '[abcdefghklmnopqrstuvwxy]'; // Character 2.
	$alpha3 = '[abcdefghjkpstuw]';         // Character 3 == ABCDEFGHJKPSTUW.
	$alpha4 = '[abehmnprvwxy]';            // Character 4 == ABEHMNPRVWXY.
	$alpha5 = '[abdefghjlnpqrstuwxyz]';    // Character 5 != CIKMOV.

	$pcexp = array();

	// Expression for postcodes: AN NAA, ANN NAA, AAN NAA, and AANN NAA.
	$pcexp[0] = '/^(' . $alpha1 . '{1}' . $alpha2 . '{0,1}[0-9]{1,2})([0-9]{1}' . $alpha5 . '{2})$/';

	// Expression for postcodes: ANA NAA.
	$pcexp[1] = '/^(' . $alpha1 . '{1}[0-9]{1}' . $alpha3 . '{1})([0-9]{1}' . $alpha5 . '{2})$/';

	// Expression for postcodes: AANA NAA.
	$pcexp[2] = '/^(' . $alpha1 . '{1}' . $alpha2 . '[0-9]{1}' . $alpha4 . ')([0-9]{1}' . $alpha5 . '{2})$/';

	// Exception for the special postcode GIR 0AA.
	$pcexp[3] = '/^(gir)(0aa)$/';

	// Standard BFPO numbers.
	$pcexp[4] = '/^(bfpo)([0-9]{1,4})$/';

	// c/o BFPO numbers.
	$pcexp[5] = '/^(bfpo)(c\/o[0-9]{1,3})$/';

	// Load up the string to check, converting into lowercase and removing spaces.
	$postcode = strtolower( $to_check );
	$postcode = str_replace( ' ', '', $postcode );

	// Assume we are not going to find a valid postcode.
	$valid = false;

	// Check the string against the six types of postcodes.
	foreach ( $pcexp as $regexp ) {
		if ( preg_match( $regexp, $postcode, $matches ) ) {
			// Remember that we have found that the code is valid and break from loop.
			$valid = true;
			break;
		}
	}

	return $valid;
}

if ( ! function_exists( 'masteriyo_is_ajax' ) ) {

	/**
	 * masteriyo_is_ajax - Returns true when the page is loaded via ajax.
	 *
	 * @return bool
	 */
	function masteriyo_is_ajax() {
		return function_exists( 'wp_doing_ajax' ) ? wp_doing_ajax() : Constants::is_defined( 'DOING_AJAX' );
	}
}


/**
 * Validate course id.
 *
 * @since 1.0.0.
 *
 * @param  int $course_id Course Id.
 * @return boolean|WP_Error
 */
function masteriyo_is_course( $course_id ) {
	if ( ! is_numeric( $course_id ) ) {
		return new \WP_Error( 'rest_invalid_type', 'course is not of type integer' );
	}

	$course_id = absint( $course_id );
	$course    = get_post( $course_id );

	if ( is_null( $course ) || PostType::COURSE !== $course->post_type ) {
		return new \WP_Error( 'rest_invalid_course', 'invalid course id' );
	}

	return true;
}

/**
 * Validate course bundle.
 *
 * @since 2.15.0
 *
 * @param  int $course_id Course Bundle ID.
 * @return boolean|WP_Error
 */
function masteriyo_is_course_bundle( $course_id ) {
	if ( ! is_numeric( $course_id ) ) {
		return new \WP_Error( 'rest_invalid_type', 'course is not of type integer' );
	}

	$course_id = absint( $course_id );
	$course    = get_post( $course_id );

	if ( is_null( $course ) || PostType::COURSE_BUNDLE !== $course->post_type ) {
		return new \WP_Error( 'rest_invalid_course', 'invalid course id' );
	}

	return true;
}

if ( ! function_exists( 'masteriyo_is_current_user_super_admin' ) ) {
	/**
	 * Check if the current user is super admin.
	 *
	 * @since 1.3.10
	 *
	 * @return boolean
	 */
	function masteriyo_is_current_user_super_admin() {
		return function_exists( 'current_user_can' ) && current_user_can( 'create_sites' );
	}
}

if ( ! function_exists( 'masteriyo_is_current_user_admin' ) ) {
	/**
	 * Check if the current user is admin.
	 *
	 * @since 1.0.0
	 *
	 * @return boolean
	 */
	function masteriyo_is_current_user_admin() {
		return in_array( 'administrator', wp_get_current_user()->roles, true );
	}
}

if ( ! function_exists( 'masteriyo_is_current_user_manager' ) ) {
	/**
	 * Check if the current user is masteriyo manager.
	 *
	 * @since 1.0.0
	 *
	 * @return boolean
	 */
	function masteriyo_is_current_user_manager() {
		return in_array( 'masteriyo_manager', wp_get_current_user()->roles, true );
	}
}

if ( ! function_exists( 'masteriyo_is_current_user_unapproved_instructor' ) ) {
	/**
	 * Check if the current user is an instructor who is not (or no longer) approved.
	 *
	 * Approval is only the user status, so a role or authorship check that
	 * should admit approved instructors has to ask this as well. Administrators
	 * and managers are never reported, whatever their status.
	 *
	 * @return boolean
	 */
	function masteriyo_is_current_user_unapproved_instructor() {
		$user = wp_get_current_user();

		if ( ! in_array( 'masteriyo_instructor', (array) ( $user->roles ?? array() ), true ) ) {
			return false;
		}

		if ( array_intersect( (array) $user->roles, array( 'administrator', 'masteriyo_manager' ) ) ) {
			return false;
		}

		return \Masteriyo\Enums\UserStatus::ACTIVE !== (int) $user->user_status;
	}
}

if ( ! function_exists( 'masteriyo_is_current_user_student' ) ) {
	/**
	 * Check if the current user is masteriyo student.
	 *
	 * @since 1.0.0
	 *
	 * @return boolean
	 */
	function masteriyo_is_current_user_student() {
		return in_array( 'masteriyo_student', wp_get_current_user()->roles, true );
	}
}

if ( ! function_exists( 'masteriyo_is_current_user_instructor' ) ) {
	/**
	 * Check if the current user is an approved masteriyo instructor.
	 *
	 * An instructor the owner has not approved holds the role but none of its
	 * powers, so every gate that asks this follows approval. Code that needs the
	 * role alone, such as the account screens of a pending applicant, asks
	 * masteriyo_current_user_has_instructor_role().
	 *
	 * @since 1.0.0
	 *
	 * @return boolean
	 */
	function masteriyo_is_current_user_instructor() {
		return masteriyo_current_user_has_instructor_role() && ! masteriyo_is_current_user_unapproved_instructor();
	}
}

if ( ! function_exists( 'masteriyo_current_user_has_instructor_role' ) ) {
	/**
	 * Check if the current user holds the masteriyo instructor role, approved or not.
	 *
	 * @return boolean
	 */
	function masteriyo_current_user_has_instructor_role() {
		return in_array( 'masteriyo_instructor', wp_get_current_user()->roles, true );
	}
}

if ( ! function_exists( 'masteriyo_is_current_user_author_of' ) ) {
	/**
	 * Check if the current user wrote something and may act as its author.
	 *
	 * An instructor who is not approved keeps no author rights, so a gate that
	 * grants access to an author must ask this, not compare the IDs itself.
	 *
	 * @param int|string $author_id Author user ID of the post, course or comment.
	 *
	 * @return boolean
	 */
	function masteriyo_is_current_user_author_of( $author_id ) {
		$current_user_id = get_current_user_id();

		// A guest has user ID 0, which would match an item with no author.
		if ( ! $current_user_id || absint( $author_id ) !== $current_user_id ) {
			return false;
		}

		return ! masteriyo_is_current_user_unapproved_instructor();
	}
}

if ( ! function_exists( 'masteriyo_can_user_apply_for_instructor' ) ) {
	/**
	 * Check if the user can apply for instructor status.
	 *
	 * @param \Masteriyo\Models\User $user User object.
	 *
	 * @return boolean
	 */
	function masteriyo_can_user_apply_for_instructor( $user ) {
		if ( \Masteriyo\Enums\InstructorApplyStatus::APPROVED === $user->get_instructor_apply_status() ) {
			return false;
		}

		$max_attempts = masteriyo_get_setting( 'accounts_page.display.instructor_max_attempts' );

		/** This filter is documented in includes/RestApi/Controllers/Version1/UsersController.php */
		$max_attempts = apply_filters( 'masteriyo_instructor_max_application_attempts', $max_attempts );

		return $user->get_instructor_application_attempts() < $max_attempts;
	}
}

if ( ! function_exists( 'masteriyo_is_add_payment_method_page' ) ) {

	/**
	 * Returns true when viewing the add payment method page.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	function masteriyo_is_add_payment_method_page() {
		global $wp;

		$page_id = masteriyo_get_page_id( 'account' );

		return ( $page_id && is_page( $page_id ) && ( isset( $wp->query_vars['payment-methods'] ) || isset( $wp->query_vars['add-payment-method'] ) ) );
	}
}

if ( ! function_exists( 'masteriyo_is_current_user_post_author' ) ) {
	/**
	 * Check if the current user is the author of a post.
	 *
	 * @since 1.0.0
	 *
	 * @param integer|string $post_id Post ID.
	 *
	 * @return boolean
	 */
	function masteriyo_is_current_user_post_author( $post_id ) {
		$current_user_id = get_current_user_id();

		// Authorship grants instructor powers, which a non-active instructor does not hold.
		if ( masteriyo_is_current_user_unapproved_instructor() ) {
			return false;
		}

		// Guests have user ID 0, which would otherwise match a post with post_author = 0 (e.g. imported/wp-cli-created posts).
		if ( ! $current_user_id ) {
			return false;
		}

		$post = get_post( absint( $post_id ) );

		if ( is_a( $post, \WP_Post::class ) ) {

			$is_author          = absint( $post->post_author ) === $current_user_id;
			$additional_authors = get_post_meta( $post->ID, '_additional_authors' );
			$additional_authors = is_array( $additional_authors ) ? $additional_authors : array();
			$additional_authors = array_map( 'absint', $additional_authors );

			if ( $is_author || in_array( $current_user_id, $additional_authors, true ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'masteriyo_is_tax_enabled' ) ) {

	/**
	 * Are store-wide taxes enabled?
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	function masteriyo_is_tax_enabled() {
		return false;
	}
}

if ( ! function_exists( 'masteriyo_is_checkout_page' ) ) {

	/**
	 * Return true if the current page is checkout page.
	 *
	 * @since 1.0.0
	 *
	 * @return boolean
	 */
	function masteriyo_is_checkout_page() {
		global $post;

		if ( ! ( is_page() && is_singular() ) ) {
			return false;
		}

		$page_id = masteriyo_get_page_id( 'checkout' );

		return $post->ID === $page_id;
	}
}

if ( ! function_exists( 'masteriyo_is_user_enrolled_in_course' ) ) {
	/**
	 * Check if a user is enrolled in a course.
	 *
	 * @since 1.0.0
	 *
	 * @param integer|string $course_id
	 * @param integer|string $user_id
	 *
	 * @return boolean
	 */
	function masteriyo_is_user_enrolled_in_course( $course_id, $user_id = null ) {
		if ( is_null( $user_id ) ) {
			$user_id = get_current_user_id();
		}

		$course = masteriyo_get_course( $course_id );
		$user   = masteriyo_get_user( $user_id );

		if ( is_null( $course ) || is_wp_error( $user ) ) {
			return false;
		}

		$query = new UserCourseQuery(
			array(
				'course_id' => $course->get_id(),
				'user_id'   => $user->get_id(),
				'type'      => 'course',
			)
		);

		$user_courses = $query->get_user_courses();

		if ( empty( $user_courses ) ) {
			return false;
		}
		return $user_courses[0]->get_status() !== '';
	}
}

if ( ! function_exists( 'masteriyo_is_course_order' ) ) {
	function masteriyo_is_course_order( $course_id, $user_id = null ) {

		if ( is_null( $user_id ) ) {
			$user_id = get_current_user_id();
		}

		$course = masteriyo_get_course( $course_id );
		$user   = masteriyo_get_user( $user_id );

		if ( is_null( $course ) || is_wp_error( $user ) ) {
			return false;
		}

		if ( current_user_can( 'manage_masteriyo_settings' ) && masteriyo_is_user_enrolled_in_course( $course_id, $user_id ) ) {
			return true;
		}

		$query = new UserCourseQuery(
			array(
				'course_id' => $course->get_id(),
				'user_id'   => $user->get_id(),
				'type'      => 'course',
			)
		);

		$user_courses = $query->get_user_courses();

		if ( empty( $user_courses ) ) {
			return false;
		}

		$user_course = $user_courses[0];

		if ( $user_course->get_status() && 'active' === $user_course->get_status() ) {
			return true;
		}

		if ( ! $user_course->get_order_id() ) {
			return false;
		}

		$order_id = $user_course->get_order_id();

		if ( ! $order_id ) {
			return true;
		}

		$order = masteriyo_get_order( $order_id );

		if ( ! $order ) {
			return false;
		}

		$status = $order->get_status();

		return ( 'completed' === $status );
	}
}

if ( ! function_exists( 'masteriyo_course_order_awaiting_payment' ) ) {
	/**
	 * Check if the user's order for a course is awaiting payment confirmation (on-hold).
	 *
	 * A pending order does not count: it is created before the customer is
	 * handed to a payment gateway, so an abandoned checkout must keep the
	 * course purchasable.
	 *
	 * @since 2.3.3
	 *
	 * @param integer|string $course_id Course ID.
	 * @param integer|string|null $user_id User ID. Defaults to the current user.
	 *
	 * @return boolean
	 */
	function masteriyo_course_order_awaiting_payment( $course_id, $user_id = null ) {
		if ( is_null( $user_id ) ) {
			$user_id = get_current_user_id();
		}

		if ( ! $user_id ) {
			return false;
		}

		$query = new UserCourseQuery(
			array(
				'course_id' => $course_id,
				'user_id'   => $user_id,
				'type'      => 'course',
			)
		);

		$user_course = current( $query->get_user_courses() );

		if ( ! $user_course || 'active' === $user_course->get_status() || ! $user_course->get_order_id() ) {
			return false;
		}

		$order = masteriyo_get_order( $user_course->get_order_id() );

		return $order && OrderStatus::ON_HOLD === $order->get_status();
	}
}


if ( ! function_exists( 'masteriyo_is_current_user_enrolled_in_course' ) ) {
	/**
	 * Check if the current logged in user is enrolled in a course.
	 *
	 * @since 1.0.0
	 *
	 * @param integer|string $course_id
	 *
	 * @return boolean
	 */
	function masteriyo_is_current_user_enrolled_in_course( $course_id ) {
		return masteriyo_is_user_enrolled_in_course( $course_id, get_current_user_id() );
	}
}

if ( ! function_exists( 'masteriyo_current_user_can_edit_course_review' ) ) {
	/**
	 * Check if the current logged in user can edit a course review.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string|WP_Comment|CourseReview $course_review_id
	 *
	 * @return boolean
	 */
	function masteriyo_current_user_can_edit_course_review( $course_review_id = 0 ) {
		if ( masteriyo_is_current_user_admin() || masteriyo_is_current_user_manager() ) {
			return true;
		}
		$review = masteriyo_get_course_review( $course_review_id );

		if ( is_null( $review ) ) {
			return false;
		}
		return get_current_user_id() === $review->get_author_id();
	}
}


if ( ! function_exists( 'masteriyo_is_learn_page' ) ) {
	/**
	 * Return true if the page is interactive.
	 *
	 * @since 1.0.0
	 * @since 1.5.15 Added $page parameter.
	 *
	 * @param WP_Post|int $page Page or Page ID. (Default: current page)
	 *
	 * @return bool
	 */
	function masteriyo_is_learn_page( $page = null ) {
		$is_learn_page = false;

		if ( is_null( $page ) && isset( $GLOBALS['post'] ) ) {
			$page = $GLOBALS['post'];
		} elseif ( is_int( $page ) ) {
			$page = get_post( $page );
		}

		if ( $page ) {
			$is_learn_page = is_page() && masteriyo_get_page_id( 'learn' ) === $page->ID;
		}

		/**
		 * Filters learn page.
		 *
		 * @since 1.5.15
		 *
		 * @param boolean $is_learn_page True if the page is learn page.
		 * @param WP_Post|null $page Current or passed page.
		 */
		return apply_filters( 'masteriyo_is_learn_page', $is_learn_page, $page );
	}
}

/**
 * Check whether the post type debug is enabled or not.
 *
 * @since 1.0.0
 *
 * @return bool
 */
function masteriyo_is_post_type_debug_enabled() {
	return (bool) Constants::get( 'MASTERIYO_POST_TYPE_DEBUG' );
}

/**
 * Is masteriyo template debug enabled.
 *
 * @since 1.0.0
 *
 * @return bool
 */
function masteriyo_is_template_debug_enabled() {
	// Constants::get(), not is_true(): is_defined() skips the
	// masteriyo_constant_default_value filter, which Template.php honoured.
	return (bool) Constants::get( 'MASTERIYO_TEMPLATE_DEBUG_MODE' );
}

if ( ! function_exists( 'masteriyo_is_quiz_attempt_limit_reached' ) ) {
	/**
	 * Is quiz attempt limit reached.
	 *
	 * @since 1.2.1
	 *
	 * @param int|WP_Post|Masteriyo\Models\Quiz $quiz Quiz object or ID.
	 * @param int|WP_User|Masteriyo\Models\User $user User object or ID.
	 *
	 * @return boolean
	 */
	function masteriyo_is_quiz_attempt_limit_reached( $quiz, $user ) {
		if ( is_int( $quiz ) ) {
			$quiz = masteriyo_get_quiz( $quiz );
		} elseif ( is_a( $quiz, '\WP_Post' ) ) {
			$quiz = masteriyo_get_quiz( $quiz->ID );
		}

		if ( is_int( $user ) ) {
			$user = masteriyo_get_user( $user );
		} elseif ( is_a( $user, '\WP_User' ) ) {
			$user = masteriyo_get_user( $user->ID );
		}

		// Get the total quiz attempt count.
		if ( is_a( $user, 'Masteriyo\Models\User' ) ) {
			$attempted_count = masteriyo_get_quiz_attempt_count( $quiz->get_id(), $user->get_id() );
		} else {
			$attempted_count = masteriyo_get_quiz_attempt_count( $quiz->get_id(), $user );
		}

		$is_limit_reached = 0 !== $quiz->get_attempts_allowed() && $attempted_count >= $quiz->get_attempts_allowed();

		/**
		 * Filters boolean: true if quiz attempt limit has been reached.
		 *
		 * @since 1.2.1
		 *
		 * @param boolean $is_limit_reached true if quiz attempt limit has been reached.
		 * @param \Masteriyo\Models\Quiz $quiz Quiz object.
		 * @param \Masteriyo\Models\User $user User object.
		 */
		return apply_filters( 'masteriyo_is_quiz_attempt_limit_reached', $is_limit_reached, $quiz, $user );
	}
}


if ( ! function_exists( 'masteriyo_is_instructor_registration_page' ) ) {

	/**
	 * Check if the current page is instructor registration page.
	 *
	 * @since 1.0.0
	 *
	 * @return boolean
	 */
	function masteriyo_is_instructor_registration_page() {
		global $post;

		$page_id = 0;
		$is_page = false;

		if ( $post instanceof \WP_Post ) {
			$page_id = masteriyo_get_page_id( 'instructor-registration' );

			$is_page = $post->ID === $page_id;
		}

		/**
		 * Filters boolean: true if current page is instructor registration page.
		 *
		 * @since 1.0.0
		 *
		 * @param boolean $is_page true if current page is instructor registration page.
		 * @param integer|null $page_id Instructor registration page ID.
		 */
		return apply_filters( 'masteriyo_is_instructor_registration_page', $is_page, $page_id );
	}
}

if ( ! function_exists( 'masteriyo_is_role_exists' ) ) {
	/**
	 * Check whether the user role exists or not.
	 *
	 * @since 1.2.0
	 *
	 * @param  string|array $roles List of roles.
	 * @return boolean
	 */
	function masteriyo_is_role_exists( $roles ) {
		$roles       = (array) $roles;
		$role_exists = true;

		foreach ( $roles as $role ) {
			if ( ! in_array( $role, array_keys( $GLOBALS['wp_roles']->roles ), true ) ) {
				$role_exists = false;
				break;
			}
		}

		/**
		 * Filters boolean: true if the given role exists.
		 *
		 * @since 1.2.0
		 *
		 * @param boolean $role_exists true if the given role exists.
		 * @param string|string[] $roles Roles to check.
		 */
		return apply_filters( 'masteriyo_is_role_exists', $role_exists, $roles );
	}
}

if ( ! function_exists( 'masteriyo_is_admin_menus_visible' ) ) {
	/**
	 * Return true if the admin menus is visible.
	 *
	 * @since 1.3.0
	 *
	 * @return boolean
	 */
	function masteriyo_is_admin_menus_visible() {
		$is_visible = false;

		if ( masteriyo_is_current_user_super_admin() || masteriyo_is_current_user_admin() || masteriyo_is_current_user_manager() ) {
			$is_visible = true;
		} elseif ( masteriyo_is_current_user_instructor() ) {
			$instructor = masteriyo_get_current_instructor();
			$is_visible = $instructor->is_active();
		}

		/**
		 * Filters boolean: true if admin menus should be visible.
		 *
		 * @since 1.3.0
		 *
		 * @param boolean $is_visible true if admin menus should be visible.
		 */
		return apply_filters( 'masteriyo_is_admin_menus_visible', $is_visible );
	}
}


if ( ! function_exists( 'masteriyo_is_development' ) ) {
	/**
	 * Return masteriyo development.
	 *
	 * @since 1.3.4
	 *
	 * @return boolean
	 */
	function masteriyo_is_development() {
		return Constants::is_true( 'MASTERIYO_DEVELOPMENT' );
	}
}

if ( ! function_exists( 'masteriyo_is_production' ) ) {
	/**
	 * Return masteriyo development.
	 *
	 * @since 1.3.4
	 *
	 * @return boolean
	 */
	function masteriyo_is_production() {
		return ! Constants::is_true( 'MASTERIYO_DEVELOPMENT' );
	}
}

if ( ! function_exists( 'masteriyo_is_block_editor' ) ) {
	/**
	 * Return true if block editor is active.
	 *
	 * @since 1.3.6
	 *
	 * @return true
	 */
	function masteriyo_is_block_editor() {
		$screen = get_current_screen();

		return $screen && $screen->is_block_editor();
	}
}

if ( ! function_exists( 'masteriyo_is_post_edit_page' ) ) {
	/**
	 * Return true if block editor is active.
	 *
	 * @since 1.3.6
	 *
	 * @return true
	 */
	function masteriyo_is_post_edit_page() {
		global $pagenow;

		return $pagenow && in_array( $pagenow, array( 'post.php', 'post-new.php' ), true );
	}
}


if ( ! function_exists( 'masteriyo_has_course_started' ) ) {
	/**
	 * Has course started.
	 *
	 * @since 1.3.11
	 *
	 * @param WP_Post|int|Masteriyo\Models\Course $course Course.
	 * @param WP_User|int|Masteriyo\Models\User   $user   User.
	 *
	 * @return boolean
	 */
	function masteriyo_has_course_started( $course, $user = null ) {
		$user = is_null( $user ) ? get_current_user_id() : $user;

		$course = masteriyo_get_course( $course );
		$user   = masteriyo_get_user( $user );

		if ( is_null( $course ) || is_null( $user ) || is_wp_error( $user ) ) {
			return null;
		}

		$query = new CourseProgressQuery(
			array(
				'course_id' => $course->get_id(),
				'user_id'   => $user->get_id(),
				'status'    => array( 'started', 'progress' ),
				'per_page'  => 1,
			)
		);

		$started_courses = $query->get_course_progress();

		return 1 === count( $started_courses );
	}
}

if ( ! function_exists( 'masteriyo_is_show_review_notice' ) ) {
	/**
	 * Check if conditions are met to show review notice.
	 *
	 * @since 1.4.0
	 *
	 * @return boolean
	 */
	function masteriyo_is_show_review_notice() {
		$current_time   = time();
		$default_notice = array(
			'time_to_ask'  => $current_time + WEEK_IN_SECONDS,
			'reviewed'     => false,
			'closed_count' => 0,
		);
		$notice         = get_option( 'masteriyo_review_notice', array() );

		if ( empty( $notice ) ) {
			update_option( 'masteriyo_review_notice', $default_notice, true );
		}

		$notice = wp_parse_args( $notice, $default_notice );

		// Do not show notice if already reviewed or the notice has been dismissed 2 or more times.
		if ( $notice['reviewed'] || $notice['closed_count'] >= 2 ) {
			return false;
		}

		if ( $notice['time_to_ask'] > $current_time ) {
			return false;
		}

		if ( is_super_admin() || current_user_can( 'manage_masteriyo' ) ) {
			/**
			 * Filters whether the ask-for-a-review notice may show.
			 *
			 * The notice asks for a wordpress.org review of the vendor's
			 * product, so White Label turns it off: on a branded site it
			 * would reveal the vendor and misattribute the request.
			 *
			 * @param bool $show Whether to show the notice.
			 */
			return (bool) apply_filters( 'masteriyo_show_review_notice', true );
		}

		return false;
	}
}


if ( ! function_exists( 'masteriyo_is_course_previewable' ) ) {
	/**
	 * Is course previewable?
	 *
	 * @since 1.4.1
	 *
	 * @param int|WP_Post|Masteriyo\Models\Course $course Course ID or object.
	 */
	function masteriyo_is_course_previewable( $course ) {
		$preview = false;
		$course  = masteriyo_get_course( $course );

		if ( $course ) {
			$preview = current_user_can( 'manage_masteriyo_settings' ) || current_user_can( 'edit_course', $course->get_id() );
		}

		/**
		 * Course preview filter.
		 *
		 * @param boolean $preview Is course preview?
		 * @param Masteriyo\Models\Course $course Course object.
		 *
		 * @since 1.4.1
		 */
		return apply_filters( 'masteriyo_is_course_previewable', $preview, $course );
	}
}

/**
 * Check if the current page is the account page.
 *
 * @since 1.0.0
 * @since 1.5.10 Added $page_id parameter.
 *
 * @param int $page_id Optional. Page ID.
 *
 * @return boolean
 */
function masteriyo_is_account_page( $page_id = null ) {
	global $post;

	$is_account_page = false;
	$account_page_id = masteriyo_get_page_id( 'account' );

	if ( ! is_null( $page_id ) && $page_id === $account_page_id ) {
		$is_account_page = true;
	}

	// Avoid checking post context in wp-admin to prevent block editor crashes.
	if ( is_null( $page_id ) && ! is_admin() && did_action( 'wp' ) && is_page() && is_singular() ) {
		if ( isset( $post->ID ) && $post->ID === $account_page_id ) {
			$is_account_page = true;
		}

		if ( isset( $post->post_content ) && has_shortcode( $post->post_content, 'masteriyo_account' ) ) {
			$is_account_page = true;
		}
	}

	/**
	 * Filter whether the current page is a Masteriyo account page.
	 *
	 * @since 2.1.2
	 *
	 * @param bool     $is_account_page Whether it is an account page.
	 * @param int|null $page_id          Page ID passed to the function.
	 * @param int      $account_page_id  Masteriyo account page ID.
	 */
	return apply_filters(
		'masteriyo_is_account_page',
		$is_account_page,
		$page_id,
		$account_page_id
	);
}




/**
 * Check if the current page is password reset page.
 *
 * @since 1.0.0
 *
 * @return boolean
 */
function masteriyo_is_lost_password_page() {
	return masteriyo_is_account_page() && isset( $GLOBALS['wp']->query_vars['reset-password'] );
}

/**
 * Check if the current page is signup page.
 *
 * @since 1.0.0
 *
 * @return boolean
 */
function masteriyo_is_signup_page() {
	return masteriyo_is_account_page() && isset( $GLOBALS['wp']->query_vars['signup'] );
}

/**
 * Check if the current page shows the student registration form, wherever it renders.
 *
 * The account endpoint is one surface. The standalone `[masteriyo_student_registration]`
 * shortcode is another, and it can sit on any page.
 *
 * @since 1.0.0
 *
 * @return boolean
 */
function masteriyo_is_student_registration_page() {
	if ( masteriyo_is_signup_page() ) {
		return true;
	}

	$post = get_post();

	// The shortcode renders nothing for a signed-in visitor, so there is no form here to protect.
	return $post instanceof \WP_Post
		&& ! is_user_logged_in()
		&& has_shortcode( $post->post_content, 'masteriyo_student_registration' );
}

/**
 * Check if the current page is view account page.
 *
 * @since 1.0.0
 *
 * @return boolean
 */
function masteriyo_is_view_account_page() {
	return masteriyo_is_account_page() && isset( $GLOBALS['wp']->query_vars['view-account'] );
}

/**
 * Check if the current page is edit account page.
 *
 * @since 1.0.0
 *
 * @return boolean
 */
function masteriyo_is_edit_account_page() {
	return masteriyo_is_account_page() && isset( $GLOBALS['wp']->query_vars['edit-account'] );
}

/**
 * Check if the current page is sign in page.
 *
 * @since 1.5.10
 *
 * @param int $page_id Page ID.
 *
 * @return boolean
 */
function masteriyo_is_signin_page( $page_id = null ) {
	return masteriyo_is_account_page( $page_id ) && ! is_user_logged_in() && ( isset( $GLOBALS['wp']->query_vars['page'] ) || empty( $GLOBALS['wp']->query_vars['page'] ) );
}

/**
 * Check if the current page is otp page.
 *
 * @since 2.7.0
 *
 * @return boolean
 */
function masteriyo_is_otp_page() {
	return (
		masteriyo_is_account_page()
		&& isset( $GLOBALS['wp']->query_vars['otp'] )
		&& masteriyo_get_setting( 'authentication.two_factor_authentication.enable' )
	);
}



if ( ! function_exists( 'masteriyo_is_wc_active' ) ) {
	/**
	 * Return true if WooCommerce is active.
	 *
	 * @since 1.5.22
	 *
	 * @return boolean
	 */
	function masteriyo_is_wc_active() {
		return in_array( 'woocommerce/woocommerce.php', get_option( 'active_plugins', array() ), true );
	}
}

if ( ! function_exists( 'masteriyo_is_email_schedule_enabled' ) ) {

	/**
	 * Return true if email schedule is enabled.
	 *
	 * @since 1.5.36
	 *
	 * @return boolean
	 */
	function masteriyo_is_email_schedule_enabled() {
		/**
		 * Whether to use action schedule or job queue system to send emails.
		 *
		 * @since 1.5.35
		 *
		 * @param boolean $enabled
		 */
		return apply_filters( 'masteriyo_is_email_schedule_enabled', false );
	}
}

if ( ! function_exists( 'masteriyo_show_gdpr_msg' ) ) {
	/**
	 * Return true if GDPR is enabled and there is gdpr message.
	 *
	 * @since 1.6.5
	 *
	 * @return boolean|string
	 */
	function masteriyo_show_gdpr_msg() {
		$gdpr_enable = masteriyo_get_setting( 'advance.gdpr.enable' );

		if ( ! $gdpr_enable ) {
			return false;
		}

		$gdpr_message = masteriyo_get_setting( 'advance.gdpr.message' );

		if ( function_exists( 'get_privacy_policy_url' ) && get_privacy_policy_url() && $gdpr_message ) {
			return $gdpr_message;
		}
	}
}

if ( ! function_exists( 'masteriyo_is_user_admin' ) ) {
	/**
	 * Check if the given user is admin.
	 *
	 * @since 1.6.9
	 *
	 * @param integer $user_id
	 *
	 * @return boolean
	 */
	function masteriyo_is_user_admin( $user_id ) {
		$user = get_userdata( $user_id );

		if ( $user instanceof \WP_User ) {
			return in_array( 'administrator', (array) $user->roles, true );
		}
		return false;
	}
}

if ( ! function_exists( 'masteriyo_is_course_visibility_enable' ) ) {

	/**
	 * Function to check if course visibility is enable.
	 *
	 * @since 1.6.13
	 *
	 * @return boolean
	 */
	function masteriyo_is_course_visibility_enable() {
		return masteriyo_get_setting( 'single_course.display.course_visibility' );
	}
}

if ( ! function_exists( 'masteriyo_user_must_login_to_view_course' ) ) {

	/**
	 * Function to check if single course is accessible to guest users.
	 *
	 * @since 1.6.13
	 *
	 * @param int $course_id Course ID.
	 *
	 * @return boolean
	 */
	function masteriyo_user_must_login_to_view_course( $course_id ) {
		$course    = masteriyo_get_course( $course_id );
		$is_public = CourseAccessMode::OPEN === $course->get_access_mode();

		return ! is_user_logged_in() && ! $is_public && masteriyo_is_course_visibility_enable();
	}
}

if ( ! function_exists( 'masteriyo_is_instructors_list_page' ) ) {

	/**
	 * Check if the current page is instructors list page.
	 *
	 * @since 1.6.16
	 *
	 * @return boolean
	 */
	function masteriyo_is_instructors_list_page() {
		global $post;

		$page_id = 0;
		$is_page = false;

		if ( $post instanceof \WP_Post ) {
			$page_id = masteriyo_get_page_id( 'instructors-list' );

			$is_page = $post->ID === $page_id;
		}

		/**
		 * Filters boolean: true if current page is instructors list page.
		 *
		 * @since 1.6.16
		 *
		 * @param boolean $is_page true if current page is instructors list page.
		 * @param integer|null $page_id Instructors list page ID.
		 */
		return apply_filters( 'masteriyo_is_instructors_list_page', $is_page, $page_id );
	}
}

if ( ! function_exists( 'masteriyo_is_single_page_contains_block' ) ) {
	/**
	 * Checks whether the current page contains masteriyo single page block or not.
	 *
	 * @since 1.12.2 [Free]
	 *
	 * @return bool
	 */
	function masteriyo_is_single_page_contains_block() {
		global $post;

		if ( isset( $post->post_content ) ) {
			$blocks = parse_blocks( $post->post_content );

			foreach ( $blocks as $block ) {
				if ( isset( $block['blockName'] ) && strpos( $block['blockName'], 'masteriyo/' ) === 0 ) {
					return true;
				}
			}
		}

		return false;
	}

}

/**
 * Function to check if the current page is the categories page.
 *
 * @since 1.12.0 [Free]
 *
 * @return boolean True if the current page is the categories page, false otherwise.
 */
function masteriyo_is_categories_page() {
	global $post;

	if ( ( $post && isset( $post->post_content ) && has_shortcode( $post->post_content, 'masteriyo_course_categories' ) ) ) {
		return true;
	}

	return false;
}

if ( ! function_exists( 'masteriyo_is_current_user_has_masteriyo_role' ) ) {
	/**
	 * Function to check if the current page is the tags page.
	 *
	 * @since 2.14.3
	 *
	 * @return boolean True if the current page is the tags page, false otherwise.
	 */
	function masteriyo_is_current_user_has_masteriyo_role() {
		$user = wp_get_current_user();

		/**
		 * Filters the roles that are considered as masteriyo roles.
		 *
		 * @since 2.14.3
		 * @param array $roles Array of roles.
		 * @param WP_User $user User object.
		 * @return array User roles.
		 */
		$roles = apply_filters(
			'masteriyo_current_user_roles',
			array(
				'administrator',
				'masteriyo_manager',
				'masteriyo_instructor',
				'masteriyo_student',
			),
			$user
		);

		if ( array_intersect( $roles, $user->roles ) ) {
			return true;
		}

		return false;
	}
}



/**
 * Determines if the current page contains any Masteriyo blocks.
 *
 * This function checks the current post's content for blocks whose names start with 'masteriyo/'.
 * It returns true if at least one such block is found, otherwise false.
 *
 * Requirements:
 * - The functions 'parse_blocks' and 'get_post' must exist.
 * - The current post must have non-empty content.
 *
 * @since 2.30.0
 *
 * @return bool True if a Masteriyo block is present, false otherwise.
 */
function is_masteriyo_block() {

	if ( is_admin() ) {
		return false;
	}
	/**
	 * Check if the current page has any Masteriyo block (e.g., masteriyo/*).
	 *
	 * @since 2.30.0
	 *
	 * @return bool
	 */
	if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'get_post' ) ) {
		return false;
	}

	$post = get_post();
	if ( ! $post || empty( $post->post_content ) ) {
		return false;
	}

	$blocks = parse_blocks( $post->post_content );

	foreach ( $blocks as $block ) {
		if ( isset( $block['blockName'] ) && strpos( $block['blockName'], 'masteriyo/' ) === 0 ) {
			return true;
		}
	}

	return false;
}

if ( ! function_exists( 'masteriyo_post_has_masteriyo_content' ) ) {
	/**
	 * Check whether a post's content contains any Masteriyo block or shortcode.
	 *
	 * Uses two strpos() calls instead of has_block() / has_shortcode() because:
	 * - has_block() invokes the full Gutenberg block parser (parse_blocks)
	 * - has_shortcode() runs a preg_match for every registered shortcode
	 * - strpos() is a single C-level Boyer-Moore search — 10-50x faster
	 *
	 * Block storage format:  "<!-- wp:masteriyo/..."
	 * Shortcode storage format: "[masteriyo_..."
	 * Both prefixes are unique to Masteriyo and collision-free.
	 *
	 * @param \WP_Post $post The post object to inspect.
	 *
	 * @return bool True if the post contains Masteriyo content.
	 */
	function masteriyo_post_has_masteriyo_content( \WP_Post $post ): bool {
		$content = $post->post_content;

		$has_content = false;

		if ( ! empty( $content ) ) {
			$has_content = (
				false !== strpos( $content, '<!-- wp:masteriyo/' ) ||
				false !== strpos( $content, '[masteriyo_' )
			);
		}

		// Fallback: Check Page Builder Data where post_content might be bypassed.
		if ( ! $has_content ) {
			/**
			 * Filters the list of post meta keys to check for Masteriyo content.
			 *
			 * @param array $meta_keys List of meta keys.
			 */
			$builder_meta_keys = apply_filters(
				'masteriyo_post_has_content_meta_keys',
				array(
					'_elementor_data',        // Elementor.
					'_bricks_page_content_2',  // Bricks.
					'_ct_builder_json',        // Oxygen (JSON).
					'_ct_builder_shortcodes',  // Oxygen (Shortcodes).
					'_fl_builder_data',        // Beaver Builder (published).
					'_fl_builder_draft',       // Beaver Builder (draft/unpublished).
					'_et_pb_old_content',      // Divi.
				)
			);

			foreach ( $builder_meta_keys as $key ) {
				$data = get_post_meta( $post->ID, $key, true );

				if ( empty( $data ) ) {
					continue;
				}

				if ( is_string( $data ) ) {
					if ( false !== stripos( $data, 'masteriyo' ) ) {
						$has_content = true;
						break;
					}
				} elseif ( is_array( $data ) || is_object( $data ) ) {
					// Some builders (e.g. Beaver Builder) return a deserialized PHP object.
					// wp_json_encode() handles both arrays and objects and is only called
					// when post_content contains no Masteriyo content.
					// Guard against wp_json_encode() returning false on corrupt meta (PHP 8 TypeError safety).
					$encoded = wp_json_encode( $data );
					if ( false !== $encoded && false !== stripos( $encoded, 'masteriyo' ) ) {
						$has_content = true;
						break;
					}
				}
			}
		}

		return $has_content;
	}
}

if ( ! function_exists( 'masteriyo_is_masteriyo_public_page' ) ) {
	/**
	 * Determine whether the current page requires Masteriyo public styles.
	 *
	 * Uses a four-tier detection strategy for maximum performance:
	 *
	 * Tier 0 — Preview / editor detection (zero DB, pure PHP booleans):
	 *   Handles WP Customizer preview iframe and native post preview. Note:
	 *   is_admin() is intentionally absent — wp_enqueue_scripts never fires on
	 *   admin requests, so that check would be permanently dead code and would
	 *   return a semantically wrong answer (true = "enqueue public CSS") if this
	 *   function were ever called directly in an admin context. Page-builder
	 *   editor contexts (Elementor, Bricks, etc.) are handled explicitly below.
	 *
	 * Tier 1 — Static WP conditionals (zero DB, pure PHP):
	 *   Handles all Masteriyo CPT pages and taxonomy archives.
	 *
	 * Tier 2 — Post-meta O(1) lookup (zero extra DB on singular pages):
	 *   Handles arbitrary pages containing Masteriyo shortcodes or blocks.
	 *   The meta flag (_masteriyo_has_content) is written once at save_post time
	 *   via ScriptStyle::mark_page_masteriyo_content(). For posts saved before
	 *   that hook shipped, a lazy one-time scan runs on first frontend visit and
	 *   the result is persisted asynchronously on shutdown.
	 *
	 * Tier 3 — Extensibility filter:
	 *   Covers PRO addon pages, headless setups, and any edge case not covered by Tiers 0-2.
	 *
	 * @return bool True if Masteriyo public styles should be enqueued.
	 */
	function masteriyo_is_masteriyo_public_page(): bool {

		// Emergency opt-out: define MASTERIYO_ALWAYS_LOAD_PUBLIC_CSS in wp-config.php
		// to unconditionally enqueue public styles on every page. Use this on sites
		// where the tier detection misses a custom setup (headless, heavily customised
		// FSE template, proprietary page builder, etc.).
		if ( defined( 'MASTERIYO_ALWAYS_LOAD_PUBLIC_CSS' ) && MASTERIYO_ALWAYS_LOAD_PUBLIC_CSS ) {
			return true;
		}

		// ── TIER 0: Editor / preview detection (zero DB) ────────────────────────
		// WP Customizer preview iframe and native post preview both fire
		// wp_enqueue_scripts in a frontend context and need public styles.
		if ( is_customize_preview() || is_preview() ) {
			return true;
		}

		// Elementor: ?elementor-preview param identifies the editor's preview iframe.
		// Kept as a cheap fast-path before the class-based check below.
		if ( isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		// Elementor: official API covers both the editor canvas and the preview iframe.
		// Null-check $instance first — the class can be auto-loaded before Elementor's
		// own bootstrap runs, leaving $instance as null and causing a fatal on ->editor.
		if (
			class_exists( '\Elementor\Plugin' ) &&
			null !== \Elementor\Plugin::$instance &&
			isset( \Elementor\Plugin::$instance->editor ) &&
			isset( \Elementor\Plugin::$instance->preview ) &&
			(
				\Elementor\Plugin::$instance->editor->is_edit_mode() ||
				\Elementor\Plugin::$instance->preview->is_preview_mode()
			)
		) {
			return true;
		}

		// Bricks: official bricks_is_builder() covers both editor iframe and preview.
		if ( function_exists( 'bricks_is_builder' ) && bricks_is_builder() ) {
			return true;
		}

		// Oxygen: SHOW_CT_BUILDER constant is defined by Oxygen when it renders any
		// editor/iframe request. The GET param covers early-bootstrap requests before
		// the constant is set.
		if (
			defined( 'SHOW_CT_BUILDER' ) ||
			isset( $_GET['ct_builder'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		) {
			return true;
		}

		// Beaver Builder: FLBuilderModel::is_builder_active() is the official API for
		// detecting the frontend editor mode (?fl_builder).
		if ( class_exists( 'FLBuilderModel' ) && FLBuilderModel::is_builder_active() ) {
			return true;
		}

		// Divi: no official PHP function; $_GET['et_fb'] is the documented signal for
		// the visual builder being active. Gate on a Divi class so an arbitrary ?et_fb
		// query string on a non-Divi site cannot force-enqueue styles.
		if ( isset( $_GET['et_fb'] ) && ( class_exists( 'ET_Builder_Plugin' ) || class_exists( 'ET_Builder_Element' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		// ── TIER 1: Static WP conditionals (zero DB, pure PHP booleans) ──────────
		if (
			masteriyo_is_single_course_page() ||
			masteriyo_is_courses_page() ||
			masteriyo_is_learn_page() ||
			masteriyo_is_account_page() ||
			masteriyo_is_checkout_page() ||
			masteriyo_is_instructor_registration_page() ||
			is_tax( array( 'course_cat', 'course_tag', 'course_difficulty', 'course_visibility' ) )
		) {
			return true;
		}

		// ── TIER 2 guard: post-meta lookup is only meaningful on singular pages ────
		// On archives, blog index, search, and 404 pages WordPress populates the
		// global $post with the first post in the loop as a side-effect, meaning
		// $post can be non-null even when the current page is not about that post.
		// Using that incidental $post->ID for a meta lookup would cause a false
		// positive (public styles enqueued on a blog index just because the first
		// post happens to contain a Masteriyo shortcode). Guard with is_singular().
		if ( ! is_singular() ) {
			return (bool) apply_filters( 'masteriyo_enqueue_public_styles', false );
		}

		global $post;

		if ( ! $post ) {
			// is_singular() returned true but $post is null — should not happen in
			// normal WP execution, but guard defensively.
			return (bool) apply_filters( 'masteriyo_enqueue_public_styles', false );
		}

		// ── TIER 2: Post-meta lookup (object-cache hit on singular pages) ────────
		// On singular pages WP_Query pre-loads all post meta in a single SELECT,
		// so get_post_meta() never hits the DB here — it's always a cache hit.
		$meta = get_post_meta( $post->ID, '_masteriyo_has_content', true );

		if ( '1' === $meta ) {
			return true;
		}

		// Lazy migration path: post was saved before the save_post hook shipped.
		// '' means the meta key has never been written (get_post_meta returns '' when
		// the key does not exist with $single=true).
		// Scan once now, defer the DB write to shutdown so enqueue is not blocked.
		// The static map prevents adding duplicate shutdown callbacks if this function
		// is called more than once per request for the same post.
		if ( '' === $meta ) {
			static $shutdown_scheduled = array();

			$has = \masteriyo_post_has_masteriyo_content( $post );

			if ( empty( $shutdown_scheduled[ $post->ID ] ) ) {
				$shutdown_scheduled[ $post->ID ] = true;
				add_action(
					'shutdown',
					static function () use ( $post, $has ) {
						if ( $post && $post->ID ) {
							update_post_meta( $post->ID, '_masteriyo_has_content', $has ? '1' : '0' );
						}
					}
				);
			}

			if ( $has ) {
				return true;
			}
		}

		// '0' === $meta → explicitly marked at save time as having no Masteriyo content.

		// ── TIER 3: Extensibility filter ─────────────────────────────────────────
		/**
		 * Force-enable Masteriyo public styles on the current page.
		 *
		 * Use this for: Custom page templates, headless setups, or PRO addon pages
		 * not covered by Tier 1-2.
		 *
		 * @param bool $enqueue Whether to enqueue public styles. Default false.
		 */
		return (bool) apply_filters( 'masteriyo_enqueue_public_styles', false );
	}
}
