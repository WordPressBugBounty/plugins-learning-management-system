<?php
/**
 * CommentController class.
 *
 * @since 1.0.0
 *
 * @package Masteriyo\RestApi\Controllers\Version1;
 */

namespace Masteriyo\RestApi\Controllers\Version1;

defined( 'ABSPATH' ) || exit;

use Masteriyo\Enums\CommentStatus;
use Masteriyo\Helper\Utils;
use Masteriyo\Helper\Permission;
use Masteriyo\Roles;

/**
 * Main class for CommentController.
 */
class CourseQuestionAnswersController extends CommentsController {
	/**
	 * Endpoint namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'masteriyo/v1';

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'courses/questions-answers';

	/**
	 * Post Type.
	 *
	 * @var string
	 */
	protected $object_type = 'mto_course_qa';

	/**
	 * Comment Type.
	 *
	 * @since 1.6.0
	 *
	 * @var string
	 */
	protected $comment_type = 'mto_course_qa';

	/**
	 * If object is hierarchial.
	 *
	 * @var bool
	 */
	protected $hierarchial = false;

	/**
	 * Permission class.
	 *
	 * @since 1.0.0
	 *
	 * @var Masteriyo\Helper\Permission;
	 */
	protected $permission = null;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Permission $permission Permission instance.
	 */
	public function __construct( ?Permission $permission = null ) {
		$this->permission = $permission;
	}

	/**
	 * Register Routes.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => $this->get_collection_params(),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
					'args'                => $this->get_endpoint_args_for_item_schema( \WP_REST_Server::CREATABLE ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)',
			array(
				'args'   => array(
					'id' => array(
						'description' => 'Unique identifier for the resource.',
						'type'        => 'integer',
					),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => array(
						'context' => $this->get_context_param(
							array(
								'default' => 'view',
							)
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'update_item_permissions_check' ),
					'args'                => $this->get_endpoint_args_for_item_schema( \WP_REST_Server::EDITABLE ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'delete_item_permissions_check' ),
					'args'                => array(
						'force_delete' => array(
							'default'     => false,
							'type'        => 'boolean',
							'description' => 'Required to be true, as the resource does not support trashing.',
						),
						'children'     => array(
							'default'     => false,
							'description' => 'Whether to delete the children(replies) under the Q&A.',
							'type'        => 'boolean',
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/restore',
			array(
				'args' => array(
					'id' => array(
						'description' => 'Unique identifier for the resource.',
						'type'        => 'integer',
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'restore_item' ),
					'permission_callback' => array( $this, 'delete_item_permissions_check' ),
					'args'                => array(
						'context' => $this->get_context_param(
							array(
								'default' => 'view',
							)
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/delete',
			array(
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_items' ),
					'permission_callback' => array( $this, 'delete_items_permissions_check' ),
					'args'                => array(
						'ids'   => array(
							'required'    => true,
							'description' => 'Question & Answers IDs.',
							'type'        => 'array',
						),
						'force' => array(
							'default'     => false,
							'description' => 'Whether to bypass trash and force deletion.',
							'type'        => 'boolean',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/restore',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'restore_items' ),
					'permission_callback' => array( $this, 'delete_items_permissions_check' ),
					'args'                => array(
						'ids' => array(
							'required'    => true,
							'description' => 'Question & Answers IDs.',
							'type'        => 'array',
						),
					),
				),
			)
		);
	}

	/**
	 * Get the query params for collections of attachments.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function get_collection_params() {
		$params = parent::get_collection_params();

		// Remove the post argument.
		unset( $params['post'] );

		// Add course argument.
		$params['course_id'] = array(
			'default'     => array(),
			'description' => 'Limit result set to comments assigned to specific course IDs.',
			'type'        => 'array',
			'items'       => array(
				'type' => 'integer',
			),
		);

		$params['answered'] = array(
			'description'       => 'Limit result set to questions that are answered or unanswered.',
			'type'              => 'string',
			'enum'              => array( 'yes', 'no' ),
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $params;
	}

	/**
	 * Get object.
	 *
	 * @since 1.0.0
	 *
	 * @param  int|WP_Comment|Model $object Object ID or WP_Comment or Model.
	 *
	 * @return object Model object or WP_Error object.
	 */
	protected function get_object( $object ) {
		try {
			if ( is_int( $object ) ) {
				$id = $object;
			} else {
				$id = is_a( $object, '\WP_Comment' ) ? $object->comment_ID : $object->get_id();
			}

			$mto_course_qa = masteriyo( 'course-qa' );
			$mto_course_qa->set_id( $id );
			$mto_course_qa_repo = masteriyo( 'course-qa.store' );
			$mto_course_qa_repo->read( $mto_course_qa );
		} catch ( \Exception $e ) {
			return false;
		}

		return $mto_course_qa;
	}

	/**
	 * Course IDs the current user manages as an instructor, including
	 * courses assigned to them as an additional author. Resolved once per user per process.
	 *
	 * @return int[]
	 */
	protected function get_current_instructor_course_ids() {
		static $ids = array();

		$user_id = get_current_user_id();

		if ( ! isset( $ids[ $user_id ] ) ) {
			// Every status: an instructor moderates the Q&A of their private and
			// draft courses too, not only the published ones.
			$ids[ $user_id ] = array_map( 'absint', masteriyo_get_instructor_course_ids( null, 'any' ) );
		}

		return $ids[ $user_id ];
	}

	/**
	 * Restrict a set of requested course IDs to the ones the current user may
	 * read Q&A for: their own and enrolled courses. An empty result falls back
	 * to a non-matching ID so the query returns nothing rather than everything.
	 *
	 * @param int|int[] $requested_course_ids Requested course IDs, if any.
	 * @return int[]
	 */
	protected function get_scoped_course_ids( $requested_course_ids ) {
		$allowed_course_ids = array_values(
			array_unique(
				array_merge(
					$this->get_current_instructor_course_ids(),
					// Not masteriyo_get_user_active_enrolled_course_ids(): that one keeps
					// published courses only, and a student can be enrolled in a private one.
					array_map( 'absint', masteriyo_get_all_user_course_ids( get_current_user_id() ) )
				)
			)
		);

		$requested_course_ids = array_filter( array_map( 'absint', (array) $requested_course_ids ) );

		if ( ! empty( $requested_course_ids ) ) {
			$allowed_course_ids = array_values( array_intersect( $allowed_course_ids, $requested_course_ids ) );
		}

		return empty( $allowed_course_ids ) ? array( 0 ) : $allowed_course_ids;
	}

	/**
	 * Get objects.
	 *
	 * @since  1.0.0
	 * @param  array $query_args Query args.
	 * @return array
	 */
	protected function get_objects( $query_args ) {
		if ( ! masteriyo_is_current_user_admin() && ! masteriyo_is_current_user_manager() ) {
			$query_args['post__in'] = $this->get_scoped_course_ids( $query_args['post__in'] ?? array() );

			// A learner reads the discussion, not the moderation queue: no
			// status=all on someone else's pending question.
			if ( $this->reads_as_learner_only( $query_args['post__in'] ) ) {
				$query_args['status'] = CommentStatus::APPROVE_STR;
			}
		}

		if ( isset( $query_args['answered'] ) ) {
			$query_args = $this->apply_answered_filter( $query_args );
		}

		$mto_course_qas = new \WP_Comment_Query( $query_args );
		$mto_course_qas = $mto_course_qas->comments;

		$total_posts = count( $mto_course_qas );

		if ( $total_posts < 1 ) {
			// Out-of-bounds, run the query again without LIMIT for total count.
			unset( $query_args['paged'] );
			$mto_course_qas = new \WP_Comment_Query( $query_args );
			$mto_course_qas = $mto_course_qas->comments;
			$total_posts    = count( $mto_course_qas );
		}

		return array(
			'objects' => array_filter( array_map( array( $this, 'get_object' ), $mto_course_qas ) ),
			'total'   => (int) $total_posts,
			'pages'   => (int) ceil( $total_posts / (int) 10 ),
		);
	}

	/**
	 * Prepares the object for the REST response.
	 *
	 * @since  1.0.0
	 *
	 * @param  Masteriyo\Database\Model $object  Model object.
	 * @param  WP_REST_Request $request Request object.
	 *
	 * @return WP_Error|WP_REST_Response Response object on success, or WP_Error object on failure.
	 */
	protected function prepare_object_for_response( $object, $request ) {
		$context  = ! empty( $request['context'] ) ? $request['context'] : 'view';
		$data     = $this->get_course_qa_data( $object, $context );
		$data     = $this->add_additional_fields_to_object( $data, $request );
		$data     = $this->filter_response_by_context( $data, $context );
		$response = rest_ensure_response( $data );
		$response->add_links( $this->prepare_links( $object, $request ) );

		/**
		 * Filter the data for a response.
		 *
		 * The dynamic portion of the hook name, $this->object_type,
		 * refers to object type being prepared for the response.
		 *
		 * @since 1.0.0
		 *
		 * @param WP_REST_Response $response The response object.
		 * @param Masteriyo\Database\Model $object   Object data.
		 * @param WP_REST_Request  $request  Request object.
		 */
		return apply_filters( "masteriyo_rest_prepare_{$this->object_type}_object", $response, $object, $request );
	}

	/**
	 * Whether the current user instructs none of the given courses, so they
	 * read them purely as an enrolled learner.
	 *
	 * @param int[] $course_ids Scoped course IDs.
	 * @return bool
	 */
	protected function reads_as_learner_only( $course_ids ) {
		return empty( array_intersect( array_map( 'absint', (array) $course_ids ), $this->get_current_instructor_course_ids() ) );
	}

	/**
	 * Whether the current user may read one Q&A record.
	 *
	 * Admins and managers are handled before this is called.
	 *
	 * @param \Masteriyo\Models\CourseQuestionAnswer $question_answer Q&A.
	 * @return bool
	 */
	protected function current_user_can_read_course_qa( $question_answer ) {
		if ( $question_answer->is_created_by_current_user() || $this->can_view_contact_info( $question_answer ) ) {
			return true;
		}

		$status      = $question_answer->get_status();
		$is_approved = in_array( $status, array( CommentStatus::APPROVE_STR, CommentStatus::APPROVE ), true );

		return $is_approved && masteriyo_is_current_user_enrolled_in_course( $question_answer->get_course_id() );
	}

	/**
	 * Whether the current user may see a question-answerer's contact details.
	 *
	 * Restricted to admins, managers and the course's instructors, as for reviews.
	 * The author reads their own question through `current_user_can_read_course_qa()`,
	 * which is a separate check.
	 *
	 * @param \Masteriyo\Models\CourseQuestionAnswer $course_qa Course question-answer instance.
	 *
	 * @return bool
	 */
	protected function can_view_contact_info( $course_qa ) {
		if ( masteriyo_is_current_user_admin() || masteriyo_is_current_user_manager() ) {
			return true;
		}

		return in_array( absint( $course_qa->get_course_id() ), $this->get_current_instructor_course_ids(), true );
	}

	/**
	 * Get course question-answer data.
	 *
	 * @param \Masteriyo\Models\CourseQuestionAnswer $course_qa Course question-answer instance.
	 * @param string       $context Request context.
	 *                             Options: 'view' and 'edit'.
	 *
	 * @return array
	 */
	protected function get_course_qa_data( $course_qa, $context = 'view' ) {
		$can_view_contact_info = $this->can_view_contact_info( $course_qa );

		$data = array(
			'id'              => $course_qa->get_id(),
			'course_id'       => $course_qa->get_course_id(),
			'course_name'     => '',
			'user_name'       => $course_qa->get_user_name( $context ),
			'user_email'      => $can_view_contact_info ? $course_qa->get_user_email( $context ) : '',
			'user_url'        => $course_qa->get_user_url( $context ),
			'user_avatar'     => $course_qa->get_avatar_url( $context ),
			'ip_address'      => $can_view_contact_info ? $course_qa->get_ip_address( $context ) : '',
			'created_at'      => masteriyo_rest_prepare_date_response( $course_qa->get_created_at( $context ) ),
			'content'         => $course_qa->get_content( $context ),
			'status'          => $course_qa->get_status( $context ),
			'agent'           => $can_view_contact_info ? $course_qa->get_agent( $context ) : '',
			'parent'          => $course_qa->get_parent( $context ),
			'user_id'         => $can_view_contact_info ? $course_qa->get_user_id( $context ) : 0,
			'by_current_user' => $course_qa->is_created_by_current_user(),
			'sender'          => $course_qa->is_created_by_student() ? 'student' : 'instructor',
		);

		if ( 0 === $course_qa->get_parent( $context ) ) {
			$data['answers_count'] = $course_qa->get_answers_count();
		}

		$course = $course_qa->get_course();

		if ( $course ) {
			$data['course_name'] = $course->get_name();
		}

		/**
		 * Filter course question answer rest response data.
		 *
		 * @since 1.4.10
		 *
		 * @param array $data Course question answer data.
		 * @param Masteriyo\Models\CourseQuestionAnswer $course_qa Course question answer object.
		 * @param string $context What the value is for. Valid values are view and edit.
		 * @param Masteriyo\RestApi\Controllers\Version1\CoursesController $controller REST course question answer controller object.
		 */
		return apply_filters( "masteriyo_rest_response_{$this->object_type}_data", $data, $course_qa, $context, $this );
	}

	/**
	 * Prepare objects query.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 *
	 * @since  1.6.0
	 *
	 * @return array
	 */
	protected function prepare_objects_query( $request ) {
		$args = parent::prepare_objects_query( $request );

		$args['post__in'] = $request['course_id'];

		if ( isset( $request['answered'] ) ) {
			$args['answered'] = $request['answered'];
		}

		return $args;
	}


	/**
	 * Get the Course question-answer's schema, conforming to JSON Schema.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function get_item_schema() {
		$schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => $this->object_type,
			'type'       => 'object',
			'properties' => array(
				'id'              => array(
					'description' => 'Unique identifier for the resource.',
					'type'        => 'integer',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
				'course_id'       => array(
					'description' => 'Course ID',
					'type'        => 'integer',
					'required'    => true,
					'context'     => array( 'view', 'edit' ),
				),
				'name'            => array(
					'description' => 'Course question answerer user\'s name.',
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
				),
				'email'           => array(
					'description' => 'Course question-answerer user Email.',
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
				),
				'url'             => array(
					'description' => 'Course question answerer user URL.',
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
				),
				'ip_address'      => array(
					'description' => 'The IP address of the question answerer.',
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
				),
				'created_at'      => array(
					'description' => "The date the course was created, in the site's timezone.",
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
				),
				'content'         => array(
					'description' => 'Course question answer content.',
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
				),
				'status'          => array(
					'description' => 'Course question answer status.',
					'type'        => 'string',
					'default'     => 'approve',
					'enum'        => array( 'approve', 'hold', 'trash', 'spam' ),
					'context'     => array( 'view', 'edit' ),
				),
				'agent'           => array(
					'description' => 'Course question answer agent.',
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
				),
				'parent'          => array(
					'description' => 'Course question answer parent.',
					'type'        => 'integer',
					'context'     => array( 'view', 'edit' ),
				),
				'user_id'         => array(
					'description' => 'The user ID.',
					'type'        => 'integer',
					'context'     => array( 'view', 'edit' ),
				),
				'user_name'       => array(
					'description'       => 'Question answerer display name.',
					'type'              => 'string',
					'context'           => array( 'view', 'edit' ),
					'sanitize_callback' => 'sanitize_text_field',
					'validate_callback' => 'rest_validate_request_arg',
				),
				'user_email'      => array(
					'description'       => 'Question answerer email address.',
					'type'              => 'string',
					'context'           => array( 'view', 'edit' ),
					'sanitize_callback' => 'sanitize_email',
					'validate_callback' => 'rest_validate_request_arg',
				),
				'user_url'        => array(
					'description'       => 'Question answerer URL.',
					'type'              => 'string',
					'context'           => array( 'view', 'edit' ),
					'sanitize_callback' => 'esc_url_raw',
					'validate_callback' => 'rest_validate_request_arg',
				),
				'by_current_user' => array(
					'description' => 'True if this course qa belongs to the current user.',
					'type'        => 'integer',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $schema );
	}

	/**
	 * Prepare a single course question-answer object for create or update.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request object.
	 * @param bool            $creating If is creating a new object.
	 *
	 * @return WP_Error|Masteriyo\Models\CourseQuestionAnswer
	 */
	protected function prepare_object_for_database( $request, $creating = false ) {

		$id            = isset( $request['id'] ) ? absint( $request['id'] ) : 0;
		$mto_course_qa = masteriyo( 'course-qa' );

		if ( 0 !== $id ) {
			$mto_course_qa->set_id( $id );
			$mto_course_qa_repo = masteriyo( 'course-qa.store' );
			$mto_course_qa_repo->read( $mto_course_qa );
		}

		// Course question-answer user.
		if ( isset( $request['user_name'] ) ) {
			$mto_course_qa->set_user_name( $request['user_name'] );
		}

		// Course question-answer user Email.
		if ( isset( $request['user_email'] ) ) {
			$mto_course_qa->set_user_email( $request['user_email'] );
		}

		// Course question-answer user URL.
		if ( isset( $request['user_url'] ) ) {
			$mto_course_qa->set_user_url( $request['user_url'] );
		}

		// Course question-answer user IP.
		if ( isset( $request['ip_address'] ) ) {
			$mto_course_qa->set_ip_address( $request['ip_address'] );
		}

		// Course question-answer Date.
		if ( isset( $request['created_at'] ) ) {
			$mto_course_qa->set_created_at( $request['created_at'] );
		}

		// Course question-answer Content.
		if ( isset( $request['content'] ) ) {
			$mto_course_qa->set_content( wp_kses_post( $request['content'] ) );
		}

		// Course question-answer Approved.
		if ( isset( $request['status'] ) ) {
			$mto_course_qa->set_status( $request['status'] );
		}

		// Course question-answer Agent.
		if ( isset( $request['agent'] ) ) {
			$mto_course_qa->set_agent( $request['agent'] );
		}

		// Course ID.
		if ( isset( $request['course_id'] ) ) {
			$mto_course_qa->set_course_id( $request['course_id'] );
		}

		// Course question-answer Parent.
		if ( isset( $request['parent'] ) ) {
			$mto_course_qa->set_parent( $request['parent'] );
		}

		// The author is set on create; afterwards only an admin or a manager may change it.
		if ( isset( $request['user_id'] ) && ( $creating || masteriyo_is_current_user_admin() || masteriyo_is_current_user_manager() ) ) {
			$mto_course_qa->set_user_id( $request['user_id'] );
		}

		// Allow set meta_data.
		if ( isset( $request['meta_data'] ) && is_array( $request['meta_data'] ) ) {
			foreach ( $request['meta_data'] as $meta ) {
				$mto_course_qa->update_meta_data( $meta['key'], $meta['value'], isset( $meta['id'] ) ? $meta['id'] : '' );
			}
		}

		/**
		 * Filters an object before it is inserted via the REST API.
		 *
		 * The dynamic portion of the hook name, `$this->object_type`,
		 * refers to the object type slug.
		 *
		 * @since 1.0.0
		 *
		 * @param Masteriyo\Models\CourseQuestionAnswer $comment  Course question-answer object.
		 * @param WP_REST_Request $request  Request object.
		 * @param bool            $creating If is creating a new object.
		 */
		return apply_filters( "masteriyo_rest_pre_insert_{$this->object_type}_object", $mto_course_qa, $request, $creating );
	}

	/**
	 * Check if a given request has access to read items.
	 *
	 * @since 1.0.0
	 *
	 * @param  WP_REST_Request $request Full details about the request.
	 * @return WP_Error|boolean
	 */
	public function get_items_permissions_check( $request ) {
		if ( is_null( $this->permission ) ) {
			return new \WP_Error(
				'masteriyo_null_permission',
				__( 'Sorry, the permission object for this resource is null.', 'learning-management-system' )
			);
		}

		if ( ! is_user_logged_in() ) {
			return new \WP_Error(
				'masteriyo_user_not_logged_in',
				__( 'You must be logged in to ask question.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		if ( masteriyo_is_current_user_admin() || masteriyo_is_current_user_manager() ) {
			return true;
		}

		if ( ! $this->permission->rest_check_course_qas_permissions( 'read' ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_read',
				__( 'Sorry, you cannot list resources.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		return true;
	}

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

		$question_answer = $this->get_object( absint( $request['id'] ) );

		if ( ! is_object( $question_answer ) ) {
			return $this->invalid_id_error();
		}

		if ( masteriyo_is_current_user_admin() || masteriyo_is_current_user_manager() ) {
			return true;
		}

		if ( ! $this->permission->rest_check_course_qas_permissions( 'read', absint( $request['id'] ) ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_read',
				__( 'Sorry, you are not allowed to read resources.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		if ( ! $this->current_user_can_read_course_qa( $question_answer ) ) {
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

		$course = masteriyo_get_course( absint( $request['course_id'] ) );

		if ( ! $course ) {
			return new \WP_Error(
				'masteriyo_rest_invalid_course_id',
				__( 'Invalid course ID.', 'learning-management-system' ),
				array( 'status' => 404 )
			);
		}

		$parent_ok = $this->check_parent( $request['parent'], $course->get_id() );

		if ( true !== $parent_ok ) {
			return $parent_ok;
		}

		if ( masteriyo_is_current_user_admin() || masteriyo_is_current_user_manager() ) {
			return true;
		}

		if ( ! $this->permission->rest_check_course_qas_permissions( 'create' ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_create',
				__( 'Sorry, you are not allowed to create resources.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		if ( absint( $request['user_id'] ) && absint( $request['user_id'] ) !== get_current_user_id() ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_create',
				__( 'Sorry, you can only post as yourself.', 'learning-management-system' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		if ( ! in_array( $course->get_id(), $this->get_current_instructor_course_ids(), true ) && ! masteriyo_can_start_course( $course ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_create',
				__( 'Sorry, you cannot post in this course.', 'learning-management-system' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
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

		$question_answer = $this->get_object( absint( $request['id'] ) );

		if ( ! is_object( $question_answer ) ) {
			return $this->invalid_id_error();
		}

		if ( masteriyo_is_current_user_admin() || masteriyo_is_current_user_manager() ) {
			return true;
		}

		if ( get_current_user_id() !== $question_answer->get_user_id() ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_delete',
				__( 'Sorry, you are not allowed to delete this resource.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		if ( ! $this->permission->rest_check_course_qas_permissions( 'delete', absint( $request['id'] ) ) ) {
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

		$question_answer = $this->get_object( absint( $request['id'] ) );

		if ( ! is_object( $question_answer ) ) {
			return $this->invalid_id_error();
		}

		if ( ! $this->permission->rest_check_course_qas_permissions( 'edit', absint( $request['id'] ) ) ) {
			return new \WP_Error(
				'masteriyo_rest_cannot_update',
				__( 'Sorry, you are not allowed to update resources.', 'learning-management-system' ),
				array(
					'status' => rest_authorization_required_code(),
				)
			);
		}

		if ( isset( $request['parent'] ) && absint( $request['parent'] ) !== absint( $question_answer->get_parent( 'edit' ) ) ) {
			return $this->check_parent( $request['parent'], $question_answer->get_course_id( 'edit' ), $question_answer->get_id() );
		}

		return true;
	}

	/**
	 * Check permissions for an item.
	 *
	 * @since 1.0.0
	 *
	 * @param string $object_type Object type.
	 * @param string $context   Request context.
	 * @param int    $object_id Post ID.
	 *
	 * @return bool
	 */
	protected function check_item_permission( $object_type, $context = 'read', $object_id = 0 ) {
		return true;
	}

	/**
	 * Restore course questions and answers.
	 *
	 * @since 1.6.5
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_Error|\WP_REST_Response
	 */
	public function restore_item( $request ) {
		$course_review = $this->get_object( (int) $request['id'] );

		if ( ! $course_review || 0 === $course_review->get_id() ) {
			return new \WP_Error(
				"masteriyo_rest_{$this->comment_type}_invalid_id",
				__( 'Invalid ID.', 'learning-management-system' ),
				array( 'status' => 404 )
			);
		}

		wp_untrash_comment( $course_review->get_id() );

		// Read course review again.
		$course_review = $this->get_object( (int) $request['id'] );

		$data     = $this->prepare_object_for_response( $course_review, $request );
		$response = rest_ensure_response( $data );

		return $response;
	}

	/**
	 * Process objects collection.
	 *
	 * @since 1.6.7
	 *
	 * @param array $objects Courses data.
	 * @param array $query_args Query arguments.
	 * @param array $query_results Courses query result data.
	 *
	 * @return array
	 */
	protected function process_objects_collection( $objects, $query_args, $query_results ) {
		$request    = masteriyo_current_http_request();
		$course_id  = isset( $request['course_id'] ) ? $request['course_id'] : 0;
		$course_ids = array();

		if ( ! masteriyo_is_current_user_admin() && ! masteriyo_is_current_user_manager() ) {
			$course_ids = $this->get_scoped_course_ids( $course_id );
		}

		$counts = $this->get_comments_count( 0, $course_ids );

		// Same rule as the rows: a learner learns the approved count only.
		if ( ! empty( $course_ids ) && $this->reads_as_learner_only( $course_ids ) ) {
			$approved = $counts[ CommentStatus::APPROVE_STR ] ?? 0;
			$counts   = array_fill_keys( array_keys( $counts ), 0 );

			$counts[ CommentStatus::APPROVE_STR ] = $approved;
			$counts['all']                        = $approved;
			$counts['unanswered']                 = 0;
		} else {
			$counts['unanswered'] = $this->get_unanswered_count( $course_ids, $counts['all'] );
		}

		return array(
			'data' => $objects,
			'meta' => array(
				'total'            => $query_results['total'],
				'pages'            => $query_results['pages'],
				'current_page'     => $query_args['paged'],
				'per_page'         => $query_args['number'],
				'course_qas_count' => $counts,
			),
		);
	}

	/**
	 * Narrow the query to top-level questions with (`yes`) or without (`no`) a staff reply.
	 *
	 * @param array<string, mixed> $query_args WP_Comment_Query args with an `answered` key.
	 * @return array<string, mixed>
	 */
	protected function apply_answered_filter( array $query_args ): array {
		$answered_ids = array_keys( $this->get_staff_answered_questions( wp_parse_id_list( $query_args['post__in'] ?? array() ) ) );

		if ( 'yes' === $query_args['answered'] ) {
			$include = wp_parse_id_list( $query_args['comment__in'] ?? array() );
			$include = empty( $include ) ? $answered_ids : array_values( array_intersect( $include, $answered_ids ) );

			$query_args['comment__in'] = empty( $include ) ? array( 0 ) : $include;
		} else {
			$query_args['comment__not_in'] = array_merge( wp_parse_id_list( $query_args['comment__not_in'] ?? array() ), $answered_ids );
		}

		$query_args['parent__in'] = array( 0 );
		unset( $query_args['answered'] );

		return $query_args;
	}

	/**
	 * Top-level questions with a non-spam, non-trash reply by an instructor,
	 * manager or administrator.
	 *
	 * @param int[] $course_ids Course IDs to scope by, or empty for all.
	 * @return array<int, string> Question `comment_approved` value keyed by question ID.
	 */
	protected function get_staff_answered_questions( array $course_ids ): array {
		global $wpdb;

		// Serialized role keys are quoted, so match the whole key, not a substring.
		$role_patterns = array_map(
			function ( string $role ) use ( $wpdb ): string {
				return '%' . $wpdb->esc_like( '"' . $role . '"' ) . '%';
			},
			array( Roles::INSTRUCTOR, Roles::MANAGER, 'administrator' )
		);

		$course_ids = wp_parse_id_list( $course_ids );
		// A zero count disables the course scope.
		$scope = empty( $course_ids ) ? array( 0 ) : $course_ids;
		$args  = array_merge( array( $wpdb->get_blog_prefix() . 'capabilities', $this->comment_type, $this->comment_type ), $role_patterns, array( count( $course_ids ) ), $scope );

		// `reply.comment_parent > 0` keeps unscoped lookups on the reply index range.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT question.comment_ID, question.comment_approved FROM {$wpdb->comments} AS question
				INNER JOIN {$wpdb->comments} AS reply ON reply.comment_parent = question.comment_ID
				INNER JOIN {$wpdb->usermeta} AS um ON reply.user_id = um.user_id AND um.meta_key = %s
				WHERE question.comment_type = %s
					AND question.comment_parent = 0
					AND reply.comment_parent > 0
					AND reply.comment_type = %s
					AND reply.comment_approved NOT IN ('spam', 'trash', 'post-trashed')
					AND ( um.meta_value LIKE %s OR um.meta_value LIKE %s OR um.meta_value LIKE %s )
					AND ( %d = 0 OR question.comment_post_ID IN (" . implode( ',', array_fill( 0, count( $scope ), '%d' ) ) . ') )',
				$args
			)
		);

		return array_column( $rows, 'comment_approved', 'comment_ID' );
	}

	/**
	 * Count approved and pending top-level questions with no staff reply.
	 *
	 * @param int[] $course_ids Course IDs to scope by, or empty for all.
	 * @param int   $total      Approved and pending top-level questions in the same scope.
	 * @return int
	 */
	protected function get_unanswered_count( array $course_ids, int $total ): int {
		$active = array_intersect( $this->get_staff_answered_questions( $course_ids ), array( CommentStatus::APPROVE, CommentStatus::HOLD ) );

		return max( 0, $total - count( $active ) );
	}

	/**
	 * Check that a reply stays in the thread of its own course.
	 *
	 * @param mixed $parent_id Requested parent ID; 0 means no parent.
	 * @param int   $course_id Course the entry belongs to.
	 * @param int   $self_id   ID of the entry being edited, 0 on create.
	 * @return true|\WP_Error
	 */
	protected function check_parent( $parent_id, $course_id, $self_id = 0 ) {
		$parent_id = absint( $parent_id );

		if ( ! $parent_id ) {
			return true;
		}

		$parent = get_comment( $parent_id );

		if ( $parent_id === absint( $self_id ) || ! $parent || 'mto_course_qa' !== $parent->comment_type || absint( $parent->comment_post_ID ) !== absint( $course_id ) ) {
			return new \WP_Error(
				'masteriyo_rest_invalid_parent',
				__( 'The question does not belong to this course.', 'learning-management-system' ),
				array( 'status' => 400 )
			);
		}

		return true;
	}
}
