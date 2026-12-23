<?php
/**
 * Abstract Rest Posts Controller Class
 *
 * @class PostsController
 * @package Masteriyo/RestApi
 */

namespace Masteriyo\RestApi\Controllers\Version1;

use Masteriyo\Enums\CourseAccessMode;
use Masteriyo\Enums\CourseChildrenPostType;
use Masteriyo\Enums\PostStatus;
use Masteriyo\PostType\PostType;
use Masteriyo\Exceptions\RestException;
use Masteriyo\ModelException;
use Masteriyo\AddonsFramework\Addons;

defined( 'ABSPATH' ) || exit;

/**
 * PostsController
 *
 * @package Masteriyo/RestApi
 * @version  1.0.0
 */
abstract class PostsController extends CrudController {

	/**
	 * Post type.
	 *
	 * @var string
	 */
	protected $post_type = '';

	/**
	 * Checks if a given request has access to get a specific item.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return boolean|WP_Error True if the request has read access for the item, WP_Error object otherwise.
	 */
	public function get_item_permissions_check( $request ) {
		if ( is_null( $this->permission ) ) {
			return new \WP_Error(
				'masteriyo_null_permission',
				__( 'Sorry, the permission object for this resource is null.', 'learning-management-system' )
			);
		}

		$post = get_post( (int) $request['id'] );

		if ( ! $post ) {
			return $this->invalid_id_error( "masteriyo_rest_{$this->post_type}_invalid_id" );
		}

		// Allow to get the items for open courses.
		if ( $post && in_array( $post->post_type, array_merge( CourseChildrenPostType::all(), array( PostType::QUESTION ) ), true ) ) {
			$course_id = get_post_meta( $post->ID, '_course_id', true );
			$course    = masteriyo_get_course( $course_id );

			if ( is_null( $course ) ) {
				return new \WP_Error(
					'masteriyo_rest_invalid_course_id',
					__( 'Invalid course ID.', 'learning-management-system' ),
					array(
						'status' => rest_authorization_required_code(),
					)
				);
			}

			// Restrict access to other course content while a quiz attempt is in progress.
			// Placed before the open-access/instructor/preview short-circuits so it always applies.
			$restriction = masteriyo_check_content_restriction_during_quiz( $course, $post );
			if ( is_wp_error( $restriction ) ) {
				return $restriction;
			}

			if ( $this->current_user_co_instructs( $course_id ) ) {
				return true;
			}

			// Status and password rules come before the open-course and preview shortcuts.
			$readable = array( PostStatus::PUBLISH, PostStatus::PVT );
			if ( ! user_can( get_current_user_id(), 'edit_course', $course->get_id() ) && ( ! in_array( $course->get_status(), $readable, true ) || ! in_array( $post->post_status, $readable, true ) || post_password_required( get_post( $course->get_id() ) ) ) ) {
				return new \WP_Error(
					'masteriyo_rest_cannot_read',
					__( 'Sorry, you are not allowed to read resources.', 'learning-management-system' ),
					array(
						'status' => rest_authorization_required_code(),
					)
				);
			}

			if ( CourseAccessMode::OPEN === $course->get_access_mode() ) {
				return true;
			}

			if ( masteriyo_course_has_previewable_lessons( $course_id ) ) {
				return true;
			}

			if ( is_user_logged_in() && ! masteriyo_is_current_user_admin() && ! masteriyo_is_current_user_instructor() && ! masteriyo_can_start_course( $course ) ) {
				return new \WP_Error(
					'masteriyo_rest_cannot_start_course',
					__( 'Sorry, you have not bought the course.', 'learning-management-system' ),
					array(
						'status' => rest_authorization_required_code(),
					)
				);
			}
		}

		if ( $post && ! $this->permission->rest_check_post_permissions( $this->post_type, 'read', $request['id'] ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_read',
				__( 'Sorry, you are not allowed to read resources.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		return true;
	}

	/**
	 * Check if the current user is an instructor who co-teaches the course.
	 *
	 * @param int $course_id Course ID.
	 *
	 * @return bool
	 */
	protected function current_user_co_instructs( int $course_id ): bool {
		return ( new Addons() )->is_active( 'multiple-instructors' ) && masteriyo_is_current_user_instructor() && masteriyo_is_instructor_or_additional_instructor( $course_id );
	}

	/**
	 * Check if the current user can read a course item, judged by the course and item status.
	 *
	 * @param \Masteriyo\Models\Course $course Course.
	 * @param \Masteriyo\Models\Lesson|\Masteriyo\Models\Quiz $item Lesson or quiz.
	 *
	 * @return bool
	 */
	protected function can_read_course_item( \Masteriyo\Models\Course $course, $item ): bool {
		$readable = array( PostStatus::PUBLISH, PostStatus::PVT );

		return user_can( get_current_user_id(), 'edit_course', $course->get_id() )
			|| ( in_array( $course->get_status(), $readable, true ) && in_array( $item->get_status(), $readable, true ) && ! post_password_required( get_post( $course->get_id() ) ) );
	}

	/**
	 * Apply the single-item access rules before serializing section, lesson and quiz collections.
	 *
	 * @param string $post_type Post type.
	 * @param string $context Permission context.
	 * @param int    $object_id Post ID.
	 * @return bool
	 */
	protected function check_item_permission( $post_type, $context = 'read', $object_id = 0 ) {
		if ( 'read' === $context && $this->is_course_content_controller() ) {
			if ( isset( $this->readable_ids[ $object_id ] ) ) {
				return true;
			}

			$request       = new \WP_REST_Request( 'GET' );
			$request['id'] = $object_id;

			return true === $this->get_item_permissions_check( $request );
		}

		return parent::check_item_permission( $post_type, $context, $object_id );
	}

	/**
	 * Whether this controller lists sections, lessons or quizzes.
	 *
	 * @return bool
	 */
	protected function is_course_content_controller() {
		return in_array( $this->post_type, array( PostType::SECTION, PostType::LESSON, PostType::QUIZ ), true );
	}

	/**
	 * Whether the current user can edit this controller's post type.
	 *
	 * @return bool
	 */
	protected function current_user_edits_post_type() {
		return current_user_can( get_post_type_object( $this->post_type )->cap->edit_posts );
	}

	/**
	 * Whether the course's own access rules could let the current user read its items.
	 *
	 * Course-level only: callers must admit lesson-level grants such as `_enable_preview` themselves.
	 *
	 * @param int $course_id Course ID.
	 * @return bool
	 */
	protected function course_may_grant_read( $course_id ) {
		$course = masteriyo_get_course( $course_id );

		if ( is_null( $course ) ) {
			return false;
		}

		if ( $this->current_user_co_instructs( $course->get_id() ) || user_can( get_current_user_id(), 'edit_course', $course->get_id() ) ) {
			return true;
		}

		if ( ! in_array( $course->get_status(), array( PostStatus::PUBLISH, PostStatus::PVT ), true ) || post_password_required( get_post( $course->get_id() ) ) ) {
			return false;
		}

		return CourseAccessMode::OPEN === $course->get_access_mode()
			|| ! is_user_logged_in()
			|| masteriyo_is_current_user_admin()
			|| masteriyo_is_current_user_instructor()
			|| masteriyo_course_has_previewable_lessons( $course->get_id() )
			|| masteriyo_can_start_course( $course );
	}

	/**
	 * IDs that passed the read check while paging a filtered collection, keyed by ID.
	 *
	 * @var array<int, true>
	 */
	protected $readable_ids = array();

	/**
	 * Page learners over the items they can read, so totals and pages do not count hidden content.
	 *
	 * @param array<string, mixed> $query_args WP_Query arguments.
	 * @return array{objects: array<int, object>, total: int, pages: int}
	 */
	protected function get_objects( $query_args ) {
		$this->readable_ids = array();

		if ( ! $this->is_course_content_controller() || $this->current_user_edits_post_type() ) {
			return parent::get_objects( $query_args );
		}

		$id_query = new \WP_Query();
		$ids      = $id_query->query(
			array_merge(
				$query_args,
				array(
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'paged'          => 1,
					'offset'         => 0,
					'no_found_rows'  => true,
				)
			)
		);

		update_meta_cache( 'post', $ids );

		$courses  = array();
		$readable = array();
		foreach ( $ids as $id ) {
			$id        = (int) $id;
			$course_id = (int) get_post_meta( $id, '_course_id', true );

			if ( ! isset( $courses[ $course_id ] ) ) {
				$courses[ $course_id ] = $this->course_may_grant_read( $course_id );
			}

			// A preview lesson can open in a course the learner has not bought.
			$preview = PostType::LESSON === $this->post_type && ! empty( get_post_meta( $id, '_enable_preview', true ) );

			if ( ( $courses[ $course_id ] || $preview ) && $this->check_item_permission( $this->post_type, 'read', $id ) ) {
				$readable[] = $id;
			}
		}
		$this->readable_ids = array_fill_keys( $readable, true );

		$per_page = max( 1, (int) $query_args['posts_per_page'] );
		// WP_Query gives a numeric offset, zero included, precedence over paged.
		$offset   = isset( $query_args['offset'] ) && is_numeric( $query_args['offset'] ) ? absint( $query_args['offset'] ) : ( max( 1, (int) $query_args['paged'] ) - 1 ) * $per_page;
		$page_ids = array_slice( $readable, $offset, $per_page );

		return array(
			'objects' => array_filter( array_map( array( $this, 'get_object' ), $page_ids ) ),
			'total'   => count( $readable ),
			'pages'   => (int) ceil( count( $readable ) / $per_page ),
		);
	}

	/**
	 * Get a single item.
	 *
	 * Course content (lessons, quizzes, questions, sections) is per-user learning material and must
	 * never be stored by page/REST caches — otherwise a cached response could be replayed to another
	 * tab/user and bypass access checks such as "Restrict Content During Quiz". Force no-cache headers
	 * on these responses as defense-in-depth so the permission gate always runs against fresh state.
	 *
	 * @param  WP_REST_Request $request Full details about the request.
	 * @return WP_Error|WP_REST_Response
	 */
	public function get_item( $request ) {
		$response = parent::get_item( $request );

		if (
			! is_wp_error( $response ) &&
			in_array( $this->post_type, array_merge( CourseChildrenPostType::all(), array( PostType::QUESTION ) ), true )
		) {
			nocache_headers();
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		}

		return $response;
	}

	/**
	 * Refuses an instructor who is not approved on a list that shows the current
	 * user their own items. Authorship alone would hand those items back.
	 *
	 * @return true|\WP_Error
	 */
	protected function check_own_items_list_approval() {
		if ( ! masteriyo_is_current_user_unapproved_instructor() ) {
			return true;
		}

		return new \WP_Error(
			'masteriyo_rest_cannot_read',
			__( 'Sorry, you cannot list resources.', 'learning-management-system' ),
			array(
				'status' => rest_authorization_required_code(),
			)
		);
	}

	/**
	 * Check if a given request has access to read items.
	 *
	 * @since 1.0.0
	 *
	 * @param  \WP_REST_Request $request Full details about the request.
	 * @return WP_Error|boolean
	 */
	public function get_items_permissions_check( $request ) {
		if ( is_null( $this->permission ) ) {
			return new \WP_Error(
				'masteriyo_null_permission',
				__( 'Sorry, the permission object for this resource is null.', 'learning-management-system' )
			);
		}

		if ( ! $this->permission->rest_check_post_permissions( $this->post_type, 'read' ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_read',
				__( 'Sorry, you cannot list resources.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		if ( in_array( $this->post_type, array( PostType::COURSE, PostType::LESSON, PostType::QUIZ ), true ) && ! $this->current_user_edits_post_type() ) {
			// Keep the editor's default of "any", but default learner requests to published content.
			$defaults           = $request->get_default_params();
			$defaults['status'] = PostStatus::PUBLISH;
			$request->set_default_params( $defaults );

			if ( PostStatus::PUBLISH !== $request['status'] ) {
				return new \WP_Error(
					'masteriyo_rest_cannot_read_status',
					__( 'Sorry, you cannot list resources with this status.', 'learning-management-system' ),
					array( 'status' => rest_authorization_required_code() )
				);
			}
		}

		return true;
	}

	/**
	 * Check if a given request has access to create an item.
	 *
	 * @since 1.0.0
	 *
	 * @param  WP_REST_Request $request Full details about the request.
	 * @return WP_Error|boolean
	 */
	public function create_item_permissions_check( $request ) {
		if ( is_null( $this->permission ) ) {
			return new \WP_Error(
				'masteriyo_null_permission',
				__( 'Sorry, the permission object for this resource is null.', 'learning-management-system' )
			);
		}

		$instructor = masteriyo_get_current_instructor();
		if ( $instructor && ! $instructor->is_active() ) {
			return new \WP_Error(
				'masteriyo_rest_user_not_approved',
				__( 'Sorry, you are not approved by the manager.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		if ( ! $this->permission->rest_check_post_permissions( $this->post_type, 'create' ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_create',
				__( 'Sorry, you are not allowed to create resources.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		return true;
	}

	/**
	 * Deny the request unless the current user may add content to the given course.
	 *
	 * Users who may edit other authors' courses may add to any course; everyone else must be the course
	 * author or one of its additional instructors.
	 *
	 * @param int $course_id Course ID.
	 *
	 * @return true|\WP_Error
	 */
	protected function check_course_ownership( $course_id ) {
		// Capability, not role slug: a network super admin has no role on the site.
		if ( current_user_can( 'edit_others_courses' ) ) {
			return true;
		}

		if ( $course_id && masteriyo_is_current_user_post_author( $course_id ) ) {
			return true;
		}

		return new \WP_Error(
			'masteriyo_rest_cannot_create',
			__( 'Sorry, you are not allowed to create resources in this course.', 'learning-management-system' ),
			array(
				'status' => rest_authorization_required_code(),
			)
		);
	}

	/**
	 * Deny the request unless the parent is the course itself or one of its sections.
	 *
	 * @param int $parent_id Parent ID.
	 * @param int $course_id Course ID.
	 *
	 * @return true|\WP_Error
	 */
	protected function check_section_parent( $parent_id, $course_id ) {
		if ( $parent_id === $course_id ) {
			return true;
		}

		if ( PostType::SECTION === get_post_type( $parent_id ) && absint( get_post_meta( $parent_id, '_course_id', true ) ) === $course_id ) {
			return true;
		}

		return new \WP_Error(
			"masteriyo_rest_{$this->post_type}_invalid_parent",
			__( 'The section does not belong to this course.', 'learning-management-system' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Check if a given request has access to delete an item.
	 *
	 * @since 1.0.0
	 *
	 * @param  WP_REST_Request $request Full details about the request.
	 * @return WP_Error|boolean
	 */
	public function delete_item_permissions_check( $request ) {
		if ( is_null( $this->permission ) ) {
			return new \WP_Error(
				'masteriyo_null_permission',
				__( 'Sorry, the permission object for this resource is null.', 'learning-management-system' )
			);
		}

		$instructor = masteriyo_get_current_instructor();
		if ( $instructor && ! $instructor->is_active() ) {
			return new \WP_Error(
				'masteriyo_rest_user_not_approved',
				__( 'Sorry, you are not approved by the manager.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		$post = get_post( (int) $request['id'] );

		if ( ! $post ) {
			return $this->invalid_id_error( "masteriyo_rest_{$this->post_type}_invalid_id" );
		}

		if ( $post && $this->post_type !== $post->post_type ) {
			return new \WP_Error(
				"masteriyo_rest_{$this->post_type}_invalid_id",
				__( 'Invalid ID.', 'learning-management-system' ),
				array(
					'status' => 404,
				)
			);
		}

		if ( $post && in_array( $post->post_type, array_merge( CourseChildrenPostType::all(), array( PostType::QUESTION ) ), true ) ) {

			$course_id = get_post_meta( $post->ID, '_course_id', true );
			$course    = masteriyo_get_course( $course_id );

			if ( is_null( $course ) ) {
				return new \WP_Error(
					'masteriyo_rest_invalid_course_id',
					__( 'Invalid course ID.', 'learning-management-system' ),
					array(
						'status' => rest_authorization_required_code(),
					)
				);
			}

			if ( ( new Addons() )->is_active( 'multiple-instructors' ) ) {
				if ( masteriyo_is_instructor_or_additional_instructor( $course_id ) ) {
					return true;
				}
			}
		}

		if ( $post && ! $this->permission->rest_check_post_permissions( $this->post_type, 'delete', $post->ID ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_delete',
				__( 'Sorry, you are not allowed to delete resources.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		return true;
	}

	/**
	 * Check if a given request has access to delete items.
	 *
	 * @since 1.6.0
	 *
	 * @param  \WP_REST_Request $request Full details about the request.
	 * @return \WP_Error|boolean
	 */
	public function delete_items_permissions_check( $request ) {
		if ( is_null( $this->permission ) ) {
			return new \WP_Error(
				'masteriyo_null_permission',
				__( 'Sorry, the permission object for this resource is null.', 'learning-management-system' )
			);
		}

		$instructor = masteriyo_get_current_instructor();
		if ( $instructor && ! $instructor->is_active() ) {
			return new \WP_Error(
				'masteriyo_rest_user_not_approved',
				__( 'Sorry, you are not approved by the manager.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		if ( ! $this->permission->rest_check_post_permissions( $this->post_type, 'batch' ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_read',
				__( 'Sorry, you are not allowed to delete resources.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		return true;
	}

	/**
	 * Check if a given request has access to update an item.
	 *
	 * @since 1.0.0
	 *
	 * @param  WP_REST_Request $request Full details about the request.
	 * @return WP_Error|boolean
	 */
	public function update_item_permissions_check( $request ) {
		if ( is_null( $this->permission ) ) {
			return new \WP_Error(
				'masteriyo_null_permission',
				__( 'Sorry, the permission object for this resource is null.', 'learning-management-system' )
			);
		}

		$instructor = masteriyo_get_current_instructor();
		if ( $instructor && ! $instructor->is_active() ) {
			return new \WP_Error(
				'masteriyo_rest_user_not_approved',
				__( 'Sorry, you are not approved by the manager.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		$post = get_post( (int) $request['id'] );

		if ( ! $post ) {
			return $this->invalid_id_error( "masteriyo_rest_{$this->post_type}_invalid_id" );
		}

		if ( $post && $this->post_type !== $post->post_type ) {
			return new \WP_Error(
				"masteriyo_rest_{$this->post_type}_invalid_id",
				__( 'Invalid ID.', 'learning-management-system' ),
				array(
					'status' => 404,
				)
			);
		}

		if ( $post && in_array( $post->post_type, array_merge( CourseChildrenPostType::all(), array( PostType::QUESTION ) ), true ) ) {

			$course_id = get_post_meta( $post->ID, '_course_id', true );
			$course    = masteriyo_get_course( $course_id );

			if ( is_null( $course ) ) {
				return new \WP_Error(
					'masteriyo_rest_invalid_course_id',
					__( 'Invalid course ID.', 'learning-management-system' ),
					array(
						'status' => rest_authorization_required_code(),
					)
				);
			}

			if ( ( new Addons() )->is_active( 'multiple-instructors' ) ) {
				if ( masteriyo_is_instructor_or_additional_instructor( $course_id ) ) {
					return true;
				}
			}
		}

		if ( $post && ! $this->permission->rest_check_post_permissions( $this->post_type, 'update', $post->ID ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_update',
				__( 'Sorry, you are not allowed to update resources.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		return true;
	}


	/**
	 * Get previous and next links for the request.
	 *
	 * @since 1.0.0
	 *
	 * @param Model           $object  Object data.
	 * @return array                   Links for the given post.
	 */
	protected function get_navigation_objects( $object ) {
		$previous = '';
		$next     = '';

		$course_contents = masteriyo_get_course_contents( $object->get_course_id() );
		$course_contents = array_filter(
			$course_contents,
			function( $course_content ) {
				return PostType::SECTION !== $course_content->get_post_type();
			}
		);
		$course_contents = array_values( $course_contents );

		try {
			foreach ( $course_contents as $index => $content ) {
				if ( $content->get_id() === $object->get_id() ) {
					$previous = ( $index - 1 ) > -1 ? $course_contents[ $index - 1 ] : '';
					$next     = ( $index + 1 ) < count( $course_contents ) ? $course_contents[ $index + 1 ] : '';
				}
			}
		} catch ( \Exception $error ) {
			// TODO Error log
			$error = $error->getErrorMessage();
		}

		return array(
			'previous' => $previous,
			'next'     => $next,
		);
	}

	/**
	 * Get previous and next links for the request.
	 *
	 * @since 1.0.0
	 *
	 * @param Model           $object  Object data.
	 * @return array                   Links for the given post.
	 */
	protected function get_navigation_links( $object ) {
		$navigation = $this->get_navigation_objects( $object );

		$links['previous'] = array(
			'href' => $this->get_navigation_link( $navigation['previous'] ),
		);

		$links['next'] = array(
			'href' => $this->get_navigation_link( $navigation['next'] ),
		);

		return $links;
	}

	/**
	 * Get navigation link.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Post $object Post object.
	 * @return string
	 */
	protected function get_navigation_link( $object ) {
		if ( empty( $object ) ) {
			return '';
		}

		$object_type = $object instanceof \WP_Post ? str_replace( 'mto-', '', $object->post_type ) : $object->get_object_type();
		$object_id   = $object instanceof \WP_Post ? $object->ID : $object->get_id();
		$object_rest = masteriyo( "{$object_type}.rest" );
		$link        = rest_url( sprintf( '/%s/%s/%d', $object_rest->namespace, $object_rest->rest_base, $object_id ) );

		return $link;
	}

	/**
	 * Get navigation items.
	 *
	 * @since 1.0.0
	 *
	 * @param \Masteriyo\Database\Model $object Model object.
	 * @param string $context Request context.
	 *                        Options: 'view' and 'edit'.
	 *
	 * @return array
	 */
	protected function get_navigation_items( $object, $context = 'view' ) {
		$navigation = $this->get_navigation_objects( $object );

		return array(
			'previous' => $this->get_navigation_item( $navigation['previous'] ),
			'next'     => $this->get_navigation_item( $navigation['next'] ),
		);
	}

	/**
	 * Get navigation item.
	 *
	 * @since 1.0.0
	 *
	 * @param \Masteriyo\Database\Model $object Model object.
	 * @param string $context Request context.
	 *                        Options: 'view' and 'edit'.
	 *
	 * @return array
	 */
	protected function get_navigation_item( $object, $context = 'view' ) {
		if ( empty( $object ) ) {
			return '';
		}
		$previous_parent = get_post( $object->get_parent_id() );
		$video           = get_post_meta( $object->get_id(), '_video_source_url', true );

		$previous = array(
			'id'                => $object->get_id(),
			'name'              => wp_specialchars_decode( $object->get_name() ),
			'type'              => $object->get_object_type(),
			'video'             => ! empty( trim( $video ) ),
			'google_meeting_id' => $object->get_post_type() === 'mto-google-meet' ? $object->get_meeting_id() : '',
			'parent'            => is_null( $previous_parent ) ? null : array(
				'id'   => $previous_parent->ID,
				'name' => $previous_parent->post_title,
			),
		);

		return $previous;
	}

	/**
	 * Prepare objects query.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 *
	 * @since  1.0.0
	 * @return array
	 */
	protected function prepare_objects_query( $request ) {
		$args = parent::prepare_objects_query( $request );

		/**
		 * Filters list of object types to hide from instructor.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $object_types The list of object types to hide from instructor.
		 */
		$object_types = apply_filters(
			'masteriyo_rest_hide_object_types_from_instructor',
			array(
				'course',
				'lesson',
				'quiz',
				'section',
			)
		);

		// A pending instructor lists courses like a student: all published ones, no drafts.
		$own_only = 'course' === $this->object_type ? masteriyo_is_current_user_instructor() : masteriyo_current_user_has_instructor_role();

		if ( $own_only && in_array( $this->object_type, $object_types, true ) ) {
			$args['author__in'] = array( 'author' => get_current_user_id() );
		}

		return $args;
	}


	/**
	 * Get posts count by status.
	 *
	 * @since 1.4.12
	 * @since 1.5.0 Filter post counts by post authors.
	 *
	 * @return array
	 */
	protected function get_posts_count() {
		if ( current_user_can( 'manage_masteriyo_settings' ) ) {
			$post_count = (array) wp_count_posts( $this->post_type );
		} else {
			$post_count = (array) masteriyo_count_posts( $this->post_type, get_current_user_id() );
		}

		$post_count        = array_map( 'absint', $post_count );
		$post_count['any'] = array_sum( masteriyo_array_except( $post_count, PostStatus::TRASH ) );

		/**
		 * Filters the post counts.
		 *
		 * @since 1.5.12
		 *
		 * @param array $post_count Posts count.
		 * @param \Masteriyo\RestApi\Controllers\Version1\PostsController $controller Posts Controller.
		 */
		return apply_filters( "masteriyo_rest_{$this->object_type}_count", $post_count, $this );
	}

	/**
	 * Create new post title based on previous old post title.
	 *
	 * @since 2.3.7
	 * @since 2.5.7 Second parameter is string which contains new post title
	 *
	 * @param WP_Post $old_post Old post.
	 * @param string $post_title New post title.
	 *
	 * @return string
	 */
	protected function create_new_post_title( $old_post, $post_title = '' ) {
		$new_title   = empty( trim( $old_post->post_title ) ) ? __( 'Untitled', 'learning-management-system' ) : $old_post->post_title;
		$total_count = masteriyo_array_get( $this->get_posts_count(), 'any', 0 );
		$new_title   = "{$new_title} - Copy({$total_count})";

		$new_title = empty( $post_title ) ? $new_title : $post_title;
		$new_title = sanitize_text_field( $new_title );

		/**
		 * Filter new clone post title.
		 *
		 * @since 2.3.7
		 *
		 * @param string $new_title New post title.
		 * @param WP_Post $old_post Old post.
		 * @param string $post_title Passed new post title.
		 */
		return apply_filters( "masteriyo_pro_rest_{$this->object_type}_new_clone_post_title", $new_title, $old_post, $post_title );
	}

	/**
	 * Clone a WP Post object.
	 *
	 * @since 2.5.7
	 *
	 * @param \WP_Post $post_id WP Post ID.
	 * @param string[] $args New post content args.
	 * @return WP_Post|null New cloned post
	 */
	public function clone( $post_id, $args = '' ) {
		$old_post = get_post( $post_id );

		if ( null === $old_post ) {
			return null;
		}

		$new_post_arr = array(
			'post_author'           => $old_post->post_author,
			'post_content'          => $old_post->post_content,
			'post_title'            => $old_post->post_title,
			'post_excerpt'          => $old_post->post_excerpt,
			'post_status'           => $old_post->post_status,
			'comment_status'        => $old_post->comment_status,
			'ping_status'           => $old_post->ping_status,
			'post_password'         => $old_post->post_password,
			'to_ping'               => $old_post->to_ping,
			'pinged'                => $old_post->pinged,
			'post_content_filtered' => $old_post->post_content_filtered,
			'post_parent'           => $old_post->post_parent,
			'menu_order'            => $old_post->menu_order,
			'post_type'             => $old_post->post_type,
			'post_mime_type'        => $old_post->post_mime_type,
			'post_date'             => current_time( 'mysql' ),
			'post_date_gmt'         => current_time( 'mysql', true ),
		);

		$new_post_arr = wp_parse_args( $args, $new_post_arr );
		$new_post_id  = wp_insert_post( $new_post_arr );

		$a = get_post( $new_post_id );

		if ( 0 === $new_post_id || is_wp_error( $new_post_id ) ) {
			return null;
		}

		// Clone all the meta data.
		$meta_data = get_post_meta( absint( $post_id ) );
		foreach ( $meta_data as $meta_key => $meta_value ) {
			update_post_meta( $new_post_id, $meta_key, maybe_unserialize( $meta_value[0] ) );
		}

		// Clone all the taxonomies.
		$taxonomies = get_object_taxonomies( $old_post->post_type );
		foreach ( $taxonomies as $taxonomy ) {
			$terms = wp_get_object_terms( $old_post->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
				wp_set_object_terms( $new_post_id, $terms, $taxonomy );
			}
		}

		return get_post( $new_post_id );
	}

	/**
	 * Clone one item/post from the collection.
	 *
	 * @since 2.3.7
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function clone_item( $request ) {
		$old_post       = get_post( absint( $request['id'] ) );
		$new_post_title = isset( $request['title'] ) ? $request['title'] : '';
		$new_post_title = empty( trim( $new_post_title ) ) ? $this->create_new_post_title( $old_post, $new_post_title ) : $new_post_title;
		$new_post_id    = $this->clone(
			$request['id'],
			array(
				'post_title'  => $new_post_title,
				'post_status' => PostStatus::DRAFT,
			)
		);

		if ( is_null( $new_post_id ) ) {
			return new \WP_Error(
				"masteriyo_rest_{$this->object_type}_cannot_clone",
				__( 'Unable to clone', 'learning-management-system' ),
				array( 'status' => 400 )
			);
		}

		// Read the new object.
		$object = $this->get_object( $new_post_id );

		if ( ! $object || 0 === $object->get_id() ) {
			return new \WP_Error(
				"masteriyo_rest_{$this->object_type}_invalid_id",
				__( 'Invalid ID.', 'learning-management-system' ),
				array( 'status' => 404 )
			);
		}

		$data     = $this->prepare_object_for_response( $object, $request );
		$response = rest_ensure_response( $data );

		if ( $this->public ) {
			$response->link_header( 'alternate', $this->get_permalink( $object ), array( 'type' => 'text/html' ) );
		}

		/**
		 * Filter the data for a response.
		 *
		 * The dynamic portion of the hook name, $this->object_type,
		 * refers to object type being prepared for the response.
		 *
		 * @since 2.3.7
		 * @since 2.5.7 Removed the second parameter called $old_post.
		 *
		 * @param WP_REST_Response $response The response object.
		 * @param \Masteriyo\Database\Model  $object New object
		 * @param WP_REST_Request  $request  Request object.
		 */
		return apply_filters( "masteriyo_rest_clone_prepare_{$this->object_type}_object", $response, $object, $request );
	}

	/**
	 * Check if a given request has access to clone an item.
	 *
	 * @since 1.0.0
	 *
	 * @param  WP_REST_Request $request Full details about the request.
	 * @return WP_Error|boolean
	 */
	public function clone_item_permissions_check( $request ) {
		if ( is_null( $this->permission ) ) {
			return new \WP_Error(
				'masteriyo_null_permission',
				__( 'Sorry, the permission object for this resource is null.', 'learning-management-system' )
			);
		}

		$post = get_post( (int) $request['id'] );

		if ( ! $post ) {
			return $this->invalid_id_error( "masteriyo_rest_{$this->post_type}_invalid_id" );
		}

		if ( $post && $this->post_type !== $post->post_type ) {
			return new \WP_Error(
				"masteriyo_rest_{$this->post_type}_invalid_id",
				__( 'Invalid ID.', 'learning-management-system' ),
				array(
					'status' => 404,
				)
			);
		}
		if ( $post && ! $this->permission->rest_check_post_permissions( $this->post_type, 'update', $post->ID ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_clone',
				__( 'Sorry, you are not allowed to clone resources.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		return true;
	}

	/**
	 * Restore courses.
	 *
	 * @since 1.6.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 *
	 * @return WP_Error|WP_REST_Response
	 */
	public function restore_items( $request ) {
		$restored_objects = array();

		$objects = $this->get_objects(
			array(
				'post_status'    => PostStatus::TRASH,
				'post_type'      => $this->post_type,
				'post__in'       => $request['ids'],
				'posts_per_page' => -1,
			)
		);

		$objects = isset( $objects['objects'] ) ? $objects['objects'] : array();

		foreach ( $objects as $object ) {
			if ( ! $this->check_item_permission( $this->post_type, 'delete', $object->get_id() ) ) {
				continue;
			}

			wp_untrash_post( $object->get_id() );

			// Read object again.
			$object->set_status( PostStatus::DRAFT );

			$data               = $this->prepare_object_for_response( $object, $request );
			$restored_objects[] = $this->prepare_response_for_collection( $data );
		}

		return rest_ensure_response( $restored_objects );
	}

	/**
	 * Prepare objects query for batch.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 *
	 * @since  1.6.5
	 * @return array
	 */
	protected function prepare_objects_query_for_batch( $request ) {
		$query_args = array(
			'post_status'    => PostStatus::all(),
			'post_type'      => $this->post_type,
			'post__in'       => wp_parse_id_list( $request['ids'] ),
			'posts_per_page' => -1,
		);

		/**
		 * Filters objects query for batch operation.
		 *
		 * @since 1.6.5
		 *
		 * @param array $query_args Query arguments.
		 * @param WP_REST_Request $request
		 * @param \Masteriyo\RestApi\Controllers\Version1\PostsController $controller
		 */
		return apply_filters( 'masteriyo_rest_objects_query_for_batch', $query_args, $request, $this );
	}

	/**
	 * Delete multiple items.
	 *
	 * @since 1.6.0
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_items( $request ) {
		$force           = isset( $request['force'] ) ? (bool) $request['force'] : true;
		$deleted_objects = array();

		$request->set_param( 'context', 'edit' );

		$objects = $this->get_objects( $this->prepare_objects_query_for_batch( $request ) );

		$objects = isset( $objects['objects'] ) ? $objects['objects'] : array();

		foreach ( $objects as $object ) {
			if ( ! $this->check_item_permission( $this->post_type, 'delete', $object->get_id() ) ) {
				continue;
			}

			$data           = $this->prepare_object_for_response( $object, $request );
			$supports_trash = EMPTY_TRASH_DAYS > 0 && is_callable( array( $object, 'get_status' ) );

			/**
			 * Filter whether an object is trashable.
			 *
			 * Return false to disable trash support for the object.
			 *
			 * @since 1.6.0
			 *
			 * @param boolean $supports_trash Whether the object type support trashing.
			 * @param Masteriyo\Database\Model $object The object being considered for trashing support.
			 */
			$supports_trash = apply_filters( "masteriyo_rest_{$this->object_type}_object_trashable", $supports_trash, $object );

			if ( $force ) {
				$object->delete( $force, $request->get_params() );

				if ( 0 === $object->get_id() ) {
					$deleted_objects[] = $this->prepare_response_for_collection( $data );
				}
			} else {
				if ( ! $supports_trash ) {
					continue;
				}

				if ( is_callable( array( $object, 'get_status' ) ) ) {
					if ( PostStatus::TRASH === $object->get_status() ) {
						continue;
					}

					$object->delete( $force, $request->get_params() );

					if ( PostStatus::TRASH === $object->get_status() ) {
						$deleted_objects[] = $this->prepare_response_for_collection( $data );
					}
				}
			}
		}

		if ( empty( $deleted_objects ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_bulk_delete',
				/* translators: %s: post type */
				sprintf( __( 'The %s cannot be bulk deleted.', 'learning-management-system' ), $this->object_type ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		/**
		 * Fires after a multiple objects is deleted or trashed via the REST API.
		 *
		 * @since 1.6.0
		 *
		 * @param array $deleted_objects Objects collection which are deleted.
		 * @param array $objects Objects which are supposed to be deleted.
		 * @param WP_REST_Request  $request  The request sent to the API.
		 */
		do_action( "masteriyo_rest_bulk_delete_{$this->object_type}_objects", $deleted_objects, $objects, $request );

		return rest_ensure_response( $deleted_objects );
	}
}
