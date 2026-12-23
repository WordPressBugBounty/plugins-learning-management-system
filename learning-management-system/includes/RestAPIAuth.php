<?php
/**
 * RestAPIAuth class.
 *
 * @package Masteriyo
 *
 * @since 1.16.0 [Free]
 */

namespace Masteriyo;

use Masteriyo\Enums\RestAuthPermissionType;
use Masteriyo\Helper\RestAuth;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST API authentication class.
 *
 * @class RestAPIAuth
 */
class RestAPIAuth {

	/**
	 * Authentication error.
	 *
	 * @since 1.16.0 [Free]
	 *
	 * @var WP_Error
	 */
	protected $error = null;

	/**
	 * Logged in user data.
	 *
	 * @since 1.16.0 [Free]
	 *
	 * @var array
	 */
	protected $user = null;

	/**
	 * Current auth method.
	 *
	 * @since 1.16.0 [Free]
	 *
	 * @var string
	 */
	protected $auth_method = '';

	/**
	 * Initialize the class instance
	 *
	 * @since 1.16.0 [Free]
	 */
	public function init() {
		$this->init_hooks();
	}

	/**
	 * Initialize hooks
	 *
	 * @since 1.16.0 [Free]
	 */
	protected function init_hooks() {
		add_filter( 'determine_current_user', array( $this, 'authenticate' ) );
		add_filter( 'rest_authentication_errors', array( $this, 'log_in_dispatched_key_owner' ), 1 );
		add_filter( 'rest_post_dispatch', array( $this, 'send_unauthorized_headers' ), 50 );
		add_filter( 'rest_pre_dispatch', array( $this, 'check_user_permissions' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( $this, 'redact_credentials' ), 100, 3 );
	}

	/**
	 * API auth.
	 *
	 * @since 1.16.0 [Free]
	 *
	 * @param int|false $user_id user id.
	 *
	 * @return int|false
	 */
	public function authenticate( $user_id ) {
		if ( ! empty( $user_id ) || ! self::is_masteriyo_api_request() ) {
			return $user_id;
		}

		if ( ! wp_is_application_passwords_available() ) {
			return $user_id;
		}

		if ( ! isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ) {
			return $user_id;
		}

		$this->auth_method = 'basic_auth';

		$api_key    = $_SERVER['PHP_AUTH_USER']; // WPCS: CSRF ok, sanitization ok.
		$api_secret = $_SERVER['PHP_AUTH_PW']; // WPCS: CSRF ok, sanitization ok.
		$record     = RestAuth::validate_api_key_secret( $api_key, $api_secret, true );

		if ( $record && isset( $record['user_id'] ) ) {
			// The key is only recognised here. Its owner becomes the current user
			// in log_in_dispatched_key_owner(), once WordPress serves a REST request.
			$this->user = $record;
		}

		// Only report an auth error when the API key was recognised but the secret
		// was wrong (false).  When the key is not found at all (null) the supplied
		// credentials are not intended for Masteriyo – they may belong to a
		// site-wide HTTP Basic Auth layer – so we leave WordPress auth untouched.
		if ( false === $record ) {
			$this->set_error( new WP_Error( 'masteriyo_rest_authentication_error', 'Consumer secret is invalid.', array( 'status' => 401 ) ) );
		}

		return $user_id;
	}

	/**
	 * Make the owner of a recognised key the current user, for a REST request only.
	 *
	 * WordPress runs rest_authentication_errors only while it serves a REST route.
	 * A page request whose path merely looks like a Masteriyo route (an empty
	 * rest_route, or pretty links off) never reaches it, so it stays logged out.
	 *
	 * @param mixed $result Authentication result of earlier callbacks.
	 * @return mixed
	 */
	public function log_in_dispatched_key_owner( $result ) {
		if ( ! $this->user || empty( $this->user['user_id'] ) ) {
			return $result;
		}

		$route = $GLOBALS['wp']->query_vars['rest_route'] ?? '';

		// WordPress matches routes case-insensitively.
		if ( is_string( $route ) && 0 === strpos( strtolower( $route ), '/masteriyo/' ) ) {
			wp_set_current_user( (int) $this->user['user_id'] );
		}

		return $result;
	}

	/**
	 * Is request is masteriyo rest api.
	 *
	 * @since 1.16.0 [Free]
	 *
	 * @return boolean
	 */
	public static function is_masteriyo_api_request() {
		$request_uri = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );

		// Only the path decides. A query string or fragment such as
		// "?x=/wp-json/masteriyo/" must never make a request look like a Masteriyo one.
		// WordPress matches the path case-insensitively, so compare in lower case.
		$path = strtolower( rawurldecode( (string) wp_parse_url( $request_uri, PHP_URL_PATH ) ) );

		// A path that climbs out of the namespace is not a Masteriyo route.
		if ( in_array( '..', explode( '/', $path ), true ) ) {
			return false;
		}

		$home_path = strtolower( trailingslashit( rawurldecode( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) ) );
		$bases     = array( $home_path );

		global $wp_rewrite;

		// Index permalinks (/index.php/%postname%/) serve the REST API under index.php/.
		if ( $wp_rewrite && $wp_rewrite->using_index_permalinks() ) {
			$bases[] = $home_path . 'index.php/';
		}

		// The request path is decoded above, so the prefix is decoded too (the rest_url_prefix filter may return any string).
		$rest_path = strtolower( trailingslashit( rawurldecode( rest_get_url_prefix() ) ) ) . 'masteriyo/';

		foreach ( $bases as $base ) {
			if ( 0 === strpos( $path, $base . $rest_path ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Sends unauthorized headers for basic authentication.
	 *
	 * @since 1.16.0 [Free]
	 *
	 * @param WP_REST_Response $response The response object.
	 * @return WP_REST_Response The modified response object with authentication headers.
	 */
	public function send_unauthorized_headers( $response ) {
		if ( is_wp_error( $this->get_error() ) && 'basic_auth' === $this->auth_method ) {
			$auth_message = __( 'Masteriyo API. Use a API key in the username field and a API secret in the password field.', 'learning-management-system' );
			$response->header( 'WWW-Authenticate', 'Basic realm="' . $auth_message . '"', true );
		}

		return $response;
	}

	/**
	 * Check for user permissions.
	 *
	 * @since 1.16.0 [Free]
	 *
	 * @param mixed           $result  Response to replace the requested version with.
	 * @param WP_REST_Server  $server  Server instance.
	 * @param WP_REST_Request $request Request used to generate the response.
	 * @return mixed
	 */
	public function check_user_permissions( $result, $server, $request ) {
		if ( $this->user ) {
			// WordPress matches routes case-insensitively, so every comparison is too.
			$route  = strtolower( (string) $request->get_route() );
			$method = strtoupper( $request->get_method() );

			// A key is a Masteriyo credential. It never reaches another namespace,
			// whatever the request URI looked like when it was authenticated.
			if ( 0 !== strpos( $route, '/masteriyo/' ) ) {
				return new WP_Error( 'masteriyo_rest_authentication_error', __( 'The API key provided can only be used with Masteriyo routes.', 'learning-management-system' ), array( 'status' => 403 ) );
			}

			if ( $this->is_denied_for_keys( $route, $method, $request ) ) {
				return new WP_Error( 'masteriyo_rest_authentication_error', __( 'This route cannot be used with an API key.', 'learning-management-system' ), array( 'status' => 403 ) );
			}

			$allowed = $this->check_permissions( $request->get_method() );

			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
		}

		return $result;
	}

	/**
	 * Whether a response key names a stored credential.
	 *
	 * Matches on the key's own name, at any depth, so it does not depend on where a
	 * credential sits in a response: a settings group fetched with ?name=, a webhook
	 * or an addon route all follow the same rule.
	 *
	 * @param string|int $key Array key.
	 * @return bool
	 */
	public static function is_credential_key( $key ) {
		if ( ! is_string( $key ) ) {
			return false;
		}

		$pattern = '/(^|_)(secret|secret_key|api_key|apikey|access_token|refresh_token|client_secret|webhook_secret|webhook_action_token|identity_token|private_key|api_password|api_signature|password|passphrase|license_key|start_url)$/i';

		/**
		 * Filters the regular expression naming response keys that never reach an API key.
		 *
		 * @param string $pattern Regular expression matched against each response key.
		 */
		$pattern = apply_filters( 'masteriyo_rest_api_key_credential_key_pattern', $pattern );

		return (bool) preg_match( $pattern, $key );
	}

	/**
	 * Removes stored credentials from any Masteriyo response sent to an API key.
	 *
	 * Cookie and nonce sessions are untouched, so the admin screen still shows them.
	 *
	 * @param WP_REST_Response|mixed $response Response.
	 * @param WP_REST_Server         $server   Server.
	 * @param WP_REST_Request        $request  Request.
	 * @return WP_REST_Response|mixed
	 */
	public function redact_credentials( $response, $server, $request ) {
		if ( ! $this->user || ! ( $response instanceof WP_REST_Response ) ) {
			return $response;
		}

		if ( 0 !== strpos( strtolower( (string) $request->get_route() ), '/masteriyo/' ) ) {
			return $response;
		}

		$data = $response->get_data();

		if ( is_array( $data ) ) {
			$response->set_data( self::redact_credential_keys( $data ) );
		}

		return $response;
	}

	/**
	 * Recursively drops credential-named keys from an array.
	 *
	 * @param array $data Data.
	 * @return array
	 */
	private static function redact_credential_keys( array $data ) {
		foreach ( $data as $key => $value ) {
			if ( self::is_credential_key( $key ) ) {
				unset( $data[ $key ] );
			} elseif ( is_array( $value ) ) {
				$data[ $key ] = self::redact_credential_keys( $value );
			}
		}

		return $data;
	}

	/**
	 * Whether request parameters, at any depth, carry a credential-named key.
	 *
	 * @param array $params Request parameters.
	 * @return bool
	 */
	private static function has_credential_param( array $params ) {
		foreach ( $params as $key => $value ) {
			// A dotted name ("payments.paypal.identity_token") is a path some handlers expand.
			foreach ( is_string( $key ) ? explode( '.', $key ) : array() as $segment ) {
				if ( 'password' !== strtolower( $segment ) && self::is_credential_key( $segment ) ) {
					return true;
				}
			}

			// meta_data is a list of name/value pairs ({"key": "secret", "value": "..."}) that
			// handlers store under "key", so a credential is named by a value there. Other
			// lists (question answers, for one) carry content in "name" and are not checked.
			if ( is_array( $value ) ) {
				if ( 'meta_data' === $key ) {
					foreach ( $value as $entry ) {
						if ( is_array( $entry ) && isset( $entry['key'] ) && is_string( $entry['key'] )
							&& 'password' !== strtolower( $entry['key'] ) && self::is_credential_key( $entry['key'] ) ) {
							return true;
						}
					}
				}

				if ( self::has_credential_param( $value ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether a key-authenticated request targets a route that hands out or changes credentials.
	 *
	 * A leaked key must not be able to read or mint other keys, hijack or reset an
	 * account, read stored third-party credentials, or grant roles.
	 *
	 * @param string          $route   Lower-cased route.
	 * @param string          $method  Upper-cased HTTP method.
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private function is_denied_for_keys( $route, $method, $request ) {
		// Default-deny for writes: a key may change learning content and orders, never
		// configuration. Everything below only narrows what this lets through.
		if ( ! $this->is_write_in_key_scope( $route, $method ) ) {
			return true;
		}

		/**
		 * Filters the route patterns (regular expressions, matched against the
		 * lower-cased route) that an API key may not call.
		 *
		 * @param string[] $patterns Route patterns.
		 */
		$patterns = apply_filters(
			'masteriyo_rest_api_key_denied_routes',
			array(
				'#^/masteriyo/(pro/)?v1/rest-api(/|$)#',
				'#^/masteriyo/(pro/)?v1/users(/instructors)?/(qr-login|session-update|logout|delete)(/|$)#',
				'#^/masteriyo/(pro/)?v1/users(/instructors)?/account(/|$)#',
				'#^/masteriyo/(pro/)?v1/users(/instructors)?/\d+/(preview-link|start-preview)$#',
				'#^/masteriyo/(pro/)?v1/google-(meet|classroom)/settings(/|$)#',
				'#^/masteriyo/(pro/)?v1/zooms/settings(/|$)#',
				'#^/masteriyo/(pro/)?v1/settings/(export|import)(/|$)#',
				'#^/masteriyo/(pro/)?v1/users(/instructors)?/import(/|$)#',
				'#^/masteriyo/.+/disconnect(/|$)#',
				'#^/masteriyo/(pro/)?v1/site/(export|import)(/|$)#',
			)
		);

		foreach ( (array) $patterns as $pattern ) {
			if ( preg_match( $pattern, $route ) ) {
				return true;
			}
		}

		// DELETE on settings resets stored gateway and integration credentials, and
		// deleting an account removes its keys.
		if ( 'DELETE' === $method
			&& preg_match( '#^/masteriyo/(pro/)?v1/(settings|users(/instructors)?/(\\d+|me))/?$#', $route ) ) {
			return true;
		}

		// A write that carries a stored credential, at any depth, replaces or sets one
		// (a payment gateway password, an integration key). A bare "password" is left
		// out: it is a content field on courses, and user passwords are refused above.
		if ( ! in_array( $method, array( 'GET', 'HEAD', 'OPTIONS' ), true )
			&& self::has_credential_param( (array) $request->get_params() ) ) {
			return true;
		}

		// A webhook client authenticates with the stored action token, so replacing it
		// locks every existing client out; the license key is likewise set and cleared here.
		if ( ! in_array( $method, array( 'GET', 'HEAD', 'OPTIONS' ), true )
			&& preg_match( '#^/masteriyo/(v1/webhooks/settings|pro/(activate|deactivate))(/|$)#', $route ) ) {
			return true;
		}

		// A key may create or edit a user's profile, but not take over an account.
		if ( ! in_array( $method, array( 'GET', 'HEAD', 'OPTIONS' ), true )
			&& preg_match( '#^/masteriyo/(pro/)?v1/users(/instructors)?(/(\\d+|me))?$#', $route, $matches ) ) {
			$denied = array( 'password', 'old_password', 'roles', 'role', 'activation_key' );

			foreach ( $denied as $param ) {
				if ( null !== $request->get_param( $param ) ) {
					return true;
				}
			}

			// On an existing account only named profile fields may change, so a field
			// added to the controller later (the e-mail is the default password-reset
			// recipient, activation_key is a reset token) is refused until listed here.
			if ( ! empty( $matches[3] ) ) {
				$allowed = array(
					'nicename',
					'url',
					'status',
					'display_name',
					'nickname',
					'first_name',
					'last_name',
					'description',
					'rich_editing',
					'syntax_highlighting',
					'comment_shortcuts',
					'use_ssl',
					'show_admin_bar_front',
					'locale',
					'profile_image',
					'billing',
					'public_profile',
				);

				$params = array_merge(
					(array) $request->get_query_params(),
					(array) $request->get_body_params(),
					(array) $request->get_json_params()
				);

				foreach ( array_keys( $params ) as $param ) {
					$param = strtolower( (string) $param );

					if ( 'id' === $param || 0 === strpos( $param, '_' ) || 'context' === $param ) {
						continue;
					}

					if ( ! in_array( $param, $allowed, true ) ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * Whether a write belongs to a resource family an API key may change.
	 *
	 * Credentials sit in settings, integrations, licensing and onboarding handlers, and
	 * those handlers keep changing. Listing the places that must be refused has to be
	 * redone with every new route, so writes are refused unless the route is a content
	 * or order resource. Reads are never refused here; they are redacted instead.
	 *
	 * @param string $route  Lower-cased route.
	 * @param string $method Upper-cased HTTP method.
	 * @return bool True when the request is a read, or a write to an allowed family.
	 */
	private function is_write_in_key_scope( $route, $method ) {
		if ( in_array( $method, array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) {
			return true;
		}

		// "/masteriyo/v1/courses/5" and "/masteriyo/pro/v1/zooms" both reduce to "courses/5" and "zooms".
		$resource = preg_replace( '#^/masteriyo/(pro/)?v\d+/#', '', $route, 1, $count );

		if ( ! $count ) {
			return false;
		}

		$family = strtok( $resource, '/' );

		/**
		 * Filters the resource families (the first path segment after the version) that an
		 * API key with write permission may change.
		 *
		 * @param string[] $families Resource families.
		 */
		$families = apply_filters(
			'masteriyo_rest_api_key_writable_families',
			array(
				'courses',
				'course-bundles',
				'course-faqs',
				'course-announcement',
				'course-progress',
				'coursebuilder',
				'lessons',
				'sections',
				'quizes',
				'quizbuilder',
				'questions',
				'assignments',
				'certificates',
				'coupons',
				'groups',
				'orders',
				'order-items',
				'enrollments',
				'subscriptions',
				'withdraws',
				'grades',
				'grade-results',
				'assignment',
				'h5p-contents',
				'h5p-quizzes',
				'h5p-quiz-attempts',
				'notifications',
				'wishlist-items',
				'users',
				'webhooks',
				'zooms',
			)
		);

		return false !== $family && in_array( $family, (array) $families, true );
	}

	/**
	 * Check that the API keys provided have the proper key-specific permissions to either read or write API resources.
	 *
	 * @since 2.17.0
	 *
	 * @param string $method Request method.
	 * @return bool|WP_Error
	 */
	private function check_permissions( $method ) {
		$permissions = $this->user['permissions'];

		switch ( $method ) {
			case 'HEAD':
			case 'GET':
				if ( RestAuthPermissionType::READ !== $permissions && RestAuthPermissionType::READ_WRITE !== $permissions ) {
					return new WP_Error( 'masteriyo_rest_authentication_error', __( 'The API key provided does not have read permissions.', 'learning-management-system' ), array( 'status' => 401 ) );
				}
				break;
			case 'POST':
			case 'PUT':
			case 'PATCH':
			case 'DELETE':
				if ( RestAuthPermissionType::WRITE !== $permissions && RestAuthPermissionType::READ_WRITE !== $permissions ) {
					return new WP_Error( 'masteriyo_rest_authentication_error', __( 'The API key provided does not have write permissions.', 'learning-management-system' ), array( 'status' => 401 ) );
				}
				break;
			case 'OPTIONS':
				return true;

			default:
				return new WP_Error( 'masteriyo_rest_authentication_error', __( 'Unknown request method.', 'learning-management-system' ), array( 'status' => 401 ) );
		}

		return true;
	}

	/**
	 * Set authentication error.
	 *
	 * @since 2.17.0
	 *
	 * @param WP_Error $error Authentication error data.
	 */
	protected function set_error( $error ) {
		$this->user = null;

		$this->error = $error;
	}

	/**
	 * Get authentication error.
	 *
	 * @since 2.17.0
	 *
	 * @return WP_Error|null.
	 */
	protected function get_error() {
		return $this->error;
	}
}
