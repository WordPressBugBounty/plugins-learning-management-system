<?php
/**
 * Which review a reply may answer.
 *
 * @package Masteriyo\Traits
 */

namespace Masteriyo\Traits;

defined( 'ABSPATH' ) || exit;

/**
 * Trait ReviewParent.
 *
 * Used by the review REST controllers. A reply answers another review of the
 * same kind about the same course, lesson or quiz.
 */
trait ReviewParent {

	/**
	 * The ID of the course, lesson or quiz a review is about.
	 *
	 * @param \Masteriyo\Models\CourseReview|\Masteriyo\Models\LessonReview|\Masteriyo\Models\QuizReview $review Review model.
	 * @return int
	 */
	abstract protected function get_review_target_id( $review );

	/**
	 * Check the parent a request names for a review.
	 *
	 * @param int|string $parent_id The requested parent ID. 0 means the review is not a reply.
	 * @param int        $target_id The course, lesson or quiz the review is about.
	 * @param int        $self_id   The ID of the review being updated, 0 on create.
	 * @return true|\WP_Error
	 */
	protected function check_review_parent( $parent_id, $target_id, $self_id = 0 ) {
		$parent_id = absint( $parent_id );

		if ( 0 === $parent_id ) {
			return true;
		}

		$parent = $parent_id === absint( $self_id ) ? false : $this->get_object( $parent_id );

		if ( ! is_object( $parent ) || ! $parent->get_id() || $this->get_review_target_id( $parent ) !== absint( $target_id ) ) {
			return new \WP_Error(
				'masteriyo_rest_invalid_parent',
				__( 'The review you reply to does not exist here.', 'learning-management-system' ),
				array( 'status' => 400 )
			);
		}

		return true;
	}
}
