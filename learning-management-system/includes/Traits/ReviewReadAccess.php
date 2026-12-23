<?php
/**
 * Who may read one course, lesson or quiz review, and whose contact details it may carry.
 *
 * @package Masteriyo\Traits
 */

namespace Masteriyo\Traits;

use Masteriyo\Enums\CommentStatus;
use Masteriyo\Enums\UserCourseStatus;
use Masteriyo\Query\UserCourseQuery;

defined( 'ABSPATH' ) || exit;

/**
 * Trait ReviewReadAccess.
 *
 * Used by the review REST controllers. The `read_*_reviews` capability every
 * student holds says nothing about a particular review, so a read of one review
 * is allowed only to the people it belongs to: its author, the instructors of
 * its course, administrators and managers, and the students enrolled in its
 * course once it is approved. Only the people who moderate a review receive
 * the author's email address, IP address and user agent.
 */
trait ReviewReadAccess {

	/**
	 * The ID of the course a review belongs to.
	 *
	 * @param \Masteriyo\Models\CourseReview|\Masteriyo\Models\LessonReview|\Masteriyo\Models\QuizReview $review Review model.
	 * @return int
	 */
	abstract protected function get_review_course_id( $review );

	/**
	 * Whether the current user is the review's author.
	 *
	 * @param \Masteriyo\Models\CourseReview|\Masteriyo\Models\LessonReview|\Masteriyo\Models\QuizReview $review Review model.
	 * @return bool
	 */
	protected function is_review_author( $review ) {
		$user_id = get_current_user_id();

		return $user_id > 0 && absint( $review->get_author_id( 'edit' ) ) === $user_id;
	}

	/**
	 * Whether the current user moderates the review: an administrator, a
	 * manager, or an instructor (or additional instructor) of its course.
	 *
	 * @param \Masteriyo\Models\CourseReview|\Masteriyo\Models\LessonReview|\Masteriyo\Models\QuizReview $review Review model.
	 * @return bool
	 */
	protected function current_user_moderates_review( $review ) {
		if ( masteriyo_is_current_user_admin() || masteriyo_is_current_user_manager() ) {
			return true;
		}

		$course_id = $this->get_review_course_id( $review );

		return $course_id > 0 && masteriyo_is_current_user_post_author( $course_id );
	}

	/**
	 * Whether the current user's enrolment in the course still gives access to it.
	 *
	 * An enrolment row outlives its order: a cancelled or refunded order leaves it
	 * `inactive`, and that student can no longer open the course, so it is not
	 * enough to be enrolled.
	 *
	 * @param int $course_id Course ID.
	 * @return bool
	 */
	protected function current_user_has_active_enrolment( $course_id ) {
		$user_id   = get_current_user_id();
		$course_id = absint( $course_id );

		if ( $user_id < 1 || $course_id < 1 ) {
			return false;
		}

		// A site that has not finished de-duplicating enrolments can hold several rows
		// for one user and course, so any active row grants access, not just the newest.
		$query = new UserCourseQuery(
			array(
				'course_id' => $course_id,
				'user_id'   => $user_id,
				'per_page'  => -1, // Every row, whatever the posts-per-page option says.
			)
		);

		foreach ( $query->get_user_courses() as $user_course ) {
			if ( UserCourseStatus::ACTIVE === $user_course->get_status() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the current user may read the review.
	 *
	 * @param \Masteriyo\Models\CourseReview|\Masteriyo\Models\LessonReview|\Masteriyo\Models\QuizReview $review Review model.
	 * @return bool
	 */
	protected function current_user_can_read_review( $review ) {
		if ( $this->current_user_moderates_review( $review ) || $this->is_review_author( $review ) ) {
			return true;
		}

		$is_approved = in_array( $review->get_status( 'edit' ), array( CommentStatus::APPROVE_STR, CommentStatus::APPROVE ), true );

		return $is_approved && $this->current_user_has_active_enrolment( $this->get_review_course_id( $review ) );
	}

	/**
	 * Whether the response may carry the author's email address, IP address and user agent.
	 *
	 * Only a user who moderates the review. Its own author does not need them back.
	 *
	 * @param \Masteriyo\Models\CourseReview|\Masteriyo\Models\LessonReview|\Masteriyo\Models\QuizReview $review Review model.
	 * @return bool
	 */
	protected function can_view_review_contact_info( $review ) {
		return $this->current_user_moderates_review( $review );
	}

	/**
	 * Check that the current user may read the review a request names.
	 *
	 * The ID must belong to a review of this controller's own type: any other
	 * comment, such as a core comment or another kind of review, is "not found".
	 *
	 * @param \WP_REST_Request $request Request with an `id`.
	 * @return true|\WP_Error
	 */
	protected function check_review_read_access( $request ) {
		$review = $this->get_object( absint( $request['id'] ) );

		if ( ! is_object( $review ) || ! $review->get_id() ) {
			return new \WP_Error(
				"masteriyo_rest_{$this->object_type}_invalid_id",
				__( 'Invalid ID.', 'learning-management-system' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $this->current_user_can_read_review( $review ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_read',
				__( 'Sorry, you are not allowed to read resources.', 'learning-management-system' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}
}
