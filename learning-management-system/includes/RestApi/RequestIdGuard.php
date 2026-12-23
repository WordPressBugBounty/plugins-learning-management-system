<?php
/**
 * Request id validation.
 *
 * @package Masteriyo\RestApi
 */

namespace Masteriyo\RestApi;

defined( 'ABSPATH' ) || exit;

/**
 * Refuses a request whose id is malformed, or whose copies of the id differ.
 */
class RequestIdGuard {

	/**
	 * Route parameters that hold an object id.
	 */
	const ID_PARAMS = array( 'id', 'cid', 'course_id' );

	/**
	 * Hook into WordPress. The filter runs before the route's permission callback.
	 */
	public static function init() {
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'check' ), 5, 3 );
	}

	/**
	 * Check the ids of a Masteriyo request.
	 *
	 * @param mixed            $response Current response, or an error.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed The response unchanged, or an error when an id is not valid.
	 */
	public static function check( $response, $handler, $request ) {
		// WordPress matches routes case-insensitively, so this comparison is too.
		if ( is_wp_error( $response ) || 0 !== stripos( (string) $request->get_route(), '/masteriyo/' ) ) {
			return $response;
		}

		// For PUT, PATCH and DELETE, WordPress parses a form body only when a parameter is first read.
		$request->get_params();

		$url_params = (array) $request->get_url_params();

		// WordPress reads one copy of a parameter, but a request can carry one in each place.
		$sources = array(
			$url_params,
			(array) $request->get_json_params(),
			(array) $request->get_body_params(),
			(array) $request->get_query_params(),
		);

		foreach ( self::ID_PARAMS as $name ) {
			$in_url = isset( $url_params[ $name ] );

			// Only `id` always names the object. Elsewhere the others are ordinary filters.
			if ( ! $in_url && 'id' !== $name ) {
				continue;
			}

			$first = null;

			foreach ( $sources as $params ) {
				if ( ! isset( $params[ $name ] ) ) {
					continue;
				}

				$value = $params[ $name ];

				if ( null === $first ) {
					$first = $value;
				}

				$matches = is_scalar( $value ) && is_scalar( $first ) && (string) $value === (string) $first;

				// Not every id is a number: the Google Meet route also takes a calendar event id.
				if ( ! $matches || (int) $value < 0 || ( $in_url && ctype_digit( (string) $value ) && (int) $value < 1 ) ) {
					return new \WP_Error(
						'masteriyo_rest_invalid_id',
						__( 'Invalid ID.', 'learning-management-system' ),
						array( 'status' => 400 )
					);
				}
			}
		}

		return $response;
	}
}
