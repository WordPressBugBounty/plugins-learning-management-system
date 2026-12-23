<?php
/**
 * REST Auth helper functions.
 *
 * @since 1.16.0 [Free]
 * @package Masteriyo\Helper
 */

namespace Masteriyo\Helper;

use WP_Error;

//As this files autoload from composer.
if ( ! defined( 'ABSPATH' ) ) {
	return;
}


/**
 * REST Auth helper class
 *
 * @since 1.16.0 [Free]
 *
 * @phpstan-type RestApiKeyRecord array{apiKey: string, permissions: string, description: string, secret?: string, secret_hash?: string, secret_salt?: string, user_id?: int|string}
 * @phpstan-type RestApiKeyPublicRecord array{apiKey: string, permissions: string, description: string, user_id?: int|string}
 */
class RestAuth {

	/**
	 * Keys user meta key.
	 *
	 * @since 1.16.0 [Free]
	 * @var string
	 */
	const KEYS_USER_META_KEY = 'masteriyo_rest_api_key_secret';

	/**
	 * Checks if the incoming request has valid authentication credentials.
	 *
	 * This function extracts and validates the API key and secret from the
	 * 'Authorization' header of the request. It supports Basic authentication
	 * scheme where the credentials are base64 encoded.
	 *
	 * @since 1.16.0 [Free]
	 *
	 * @param \WP_REST_Request $request Full details about the incoming REST API request.
	 *
	 * @return boolean True if the request has valid authentication credentials, false otherwise.
	 */

	public static function rest_auth_permissions_check( $request ) {

		$authorization_header = self::get_authorization_header();

		if ( empty( $authorization_header ) ) {
			return new WP_Error( 'rest_invalid_header', 'Missing Authorization header.', array( 'status' => 401 ) );
		}

		$base_64_credentials = str_replace( 'Basic ', '', $authorization_header );
    $credentials         = base64_decode( $base_64_credentials ); //phpcs:ignore

		list($api_key, $api_secret) = explode( ':', $credentials );

		if ( self::validate_api_key_secret( $api_key, $api_secret ) ) {
			return true;
		}

		return new WP_Error( 'rest_invalid_credentials', 'Invalid API key or secret.', array( 'status' => 401 ) );
	}

	/**
	 * Retrieves the 'Authorization' header from the incoming request.
	 *
	 * This function attempts to fetch the 'Authorization' header from
	 * the server's HTTP headers. It first checks the 'HTTP_AUTHORIZATION'
	 * server variable and then falls back to using the getallheaders()
	 * function if available. Returns an empty string if the header is not found.
	 *
	 * @since 1.16.0 [Free]
	 *
	 * @return string The value of the 'Authorization' header or an empty string if not found.
	 */

	public static function get_authorization_header() {
		if ( ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			return wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ); // WPCS: sanitization ok.
		}

		if ( function_exists( 'getallheaders' ) ) {
			$headers = getallheaders();
			foreach ( $headers as $key => $value ) {

				if ( 'authorization' === strtolower( $key ) ) {
					return $value;
				}
			}
		}

		return '';
	}


	/**
	 * Validate API key and secret.
	 *
	 * @since 1.16.0 [Free]
	 *
	 * @param string $api_key     The API key to validate.
	 * @param string $api_secret  The API secret to validate.
	 * @param bool   $return_result If true, returns the record from the user meta table, false otherwise.
	 *
	 * @return bool|array|null True if valid, the record array if $return_result is true, false if the key matched but secret was wrong, null if the key was not found.
	 */
	public static function validate_api_key_secret( $api_key, $api_secret, $return_result = false ) {
		global $wpdb;

		$valid = null;

		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->usermeta} WHERE meta_key = %s",
				self::KEYS_USER_META_KEY
			),
			ARRAY_A
		);

		if ( ! $results || ! is_array( $results ) || ! count( $results ) ) {
			return $valid;
		}

		$api_secret = is_string( $api_secret ) ? $api_secret : '';

		foreach ( $results as $result ) {
			$item = json_decode( $result['meta_value'], true );

			if ( ! is_array( $item ) || ! isset( $item['apiKey'] ) || ! self::has_secret( $item ) ) {
				continue;
			}

			if ( $item['apiKey'] === $api_key ) {
				if ( self::secret_matches( $item, $api_secret ) ) {
					$valid = true;

					// A key created before secrets were hashed is hashed on its first use.
					if ( isset( $item['secret'] ) ) {
						self::harden_record( (int) $result['umeta_id'] );
					}

					$item            = self::public_record( $item );
					$item['user_id'] = $result['user_id'];

					if ( $return_result ) {
						$valid = $item;
					}
				} else {
					$valid = false;
				}

				break;
			}
		}

		return $valid;
	}

	/**
	 * Whether a stored record carries secret material, hashed or legacy plaintext.
	 *
	 * @param array $item Stored record.
	 * @return bool
	 */
	private static function has_secret( array $item ) {
		return isset( $item['secret_hash'], $item['secret_salt'] ) || isset( $item['secret'] );
	}

	/**
	 * Salted HMAC of a secret.
	 *
	 * Secrets are 256-bit random values, so a fast keyed hash is enough: there is nothing
	 * to brute-force, and the digest is not useful to anyone who reads the database.
	 *
	 * @param string $secret API secret.
	 * @param string $salt   Per-key salt.
	 * @return string
	 */
	public static function hash_secret( $secret, $salt ) {
		return hash_hmac( 'sha256', (string) $secret, (string) $salt );
	}

	/**
	 * Whether the supplied secret matches a stored record.
	 *
	 * @param array  $item   Stored record.
	 * @param string $secret Supplied secret.
	 * @return bool
	 */
	private static function secret_matches( array $item, $secret ) {
		if ( isset( $item['secret_hash'], $item['secret_salt'] ) ) {
			return hash_equals( (string) $item['secret_hash'], self::hash_secret( $secret, $item['secret_salt'] ) );
		}

		return hash_equals( (string) $item['secret'], $secret );
	}

	/**
	 * Replaces a plaintext secret with its salt and hash. A record that is already hashed is returned as is.
	 *
	 * @param array $item Record with a plaintext "secret" or an already hashed one.
	 * @return array
	 *
	 * @phpstan-param RestApiKeyRecord $item
	 * @phpstan-return RestApiKeyRecord
	 */
	public static function protect_record( array $item ) {
		if ( isset( $item['secret'] ) ) {
			$item['secret_salt'] = bin2hex( random_bytes( 16 ) );
			$item['secret_hash'] = self::hash_secret( $item['secret'], $item['secret_salt'] );
			unset( $item['secret'] );
		}

		return $item;
	}

	/**
	 * Strips every secret field from a record, so it is safe to send in a response.
	 *
	 * @param array $item Stored record.
	 * @return array
	 *
	 * @phpstan-param RestApiKeyRecord $item
	 * @phpstan-return RestApiKeyPublicRecord
	 */
	public static function public_record( array $item ) {
		unset( $item['secret'], $item['secret_hash'], $item['secret_salt'] );

		return $item;
	}

	/**
	 * Changes a stored record without losing a concurrent change to it.
	 *
	 * The record is read, changed and written back only if the row still holds exactly what
	 * was read; otherwise it is read again and the change is reapplied. A plaintext secret
	 * is never written back, and fields the caller does not touch are never overwritten with
	 * a stale copy (a key downgraded from read_write to read stays read).
	 *
	 * @param int      $meta_id     Usermeta row id.
	 * @param callable $change      Receives the current record, returns the changed record.
	 * @param int|null $new_user_id Reassigns the key to this user in the same write.
	 * @return array|false The stored record, or false when the row is gone or kept changing.
	 *
	 * @phpstan-param callable(RestApiKeyRecord): RestApiKeyRecord $change
	 * @phpstan-return RestApiKeyRecord|false
	 */
	public static function mutate_record( $meta_id, callable $change, $new_user_id = null ) {
		global $wpdb;

		$written = 0;

		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE umeta_id = %d AND meta_key = %s",
					$meta_id,
					self::KEYS_USER_META_KEY
				)
			);

			if ( ! $row ) {
				return false;
			}

			$item = json_decode( $row->meta_value, true );

			if ( ! is_array( $item ) ) {
				return false;
			}

			$new_item = self::protect_record( $change( $item ) );
			$new_json = wp_json_encode( $new_item );
			$owner    = null === $new_user_id ? (int) $row->user_id : (int) $new_user_id;

			if ( $new_json === $row->meta_value && (int) $row->user_id === $owner ) {
				return $new_item;
			}

			// WordPress logs a failed query whole, and this one can hold a plain secret.
			$suppressed = $wpdb->suppress_errors();

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$written = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->usermeta} SET user_id = %d, meta_value = %s WHERE umeta_id = %d AND meta_key = %s AND user_id = %d AND BINARY meta_value = %s",
					$owner,
					$new_json,
					$meta_id,
					self::KEYS_USER_META_KEY,
					$row->user_id,
					$row->meta_value
				)
			);
			// phpcs:enable

			$wpdb->suppress_errors( $suppressed );

			if ( 1 === $written ) {
				self::forget_cached_meta( (int) $row->user_id );
				self::forget_cached_meta( $owner );

				return $new_item;
			}
		}

		if ( false === $written ) {
			// Not the Masteriyo logger: it is off by default and has no handler while migrations run.
			error_log( sprintf( 'Masteriyo: the database refused to update the REST API key record %d.', $meta_id ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}

		return false;
	}

	/**
	 * Hashes the secret of a legacy record, touching nothing else in the row.
	 *
	 * @param int $meta_id Usermeta row id.
	 * @return bool Whether the row holds no plaintext secret afterwards.
	 */
	public static function harden_record( $meta_id ) {
		return false !== self::mutate_record(
			$meta_id,
			static function ( array $item ) {
				return $item;
			}
		);
	}

	/**
	 * Drops every cached copy of a user's meta, so none keeps serving a record from before a direct write.
	 *
	 * @param int $user_id User id.
	 * @return void
	 */
	private static function forget_cached_meta( $user_id ) {
		global $wpdb;

		wp_cache_delete( $user_id, 'user_meta' );

		// The repository keeps its own copy of a user's meta rows.
		if ( function_exists( 'masteriyo_cache' ) ) {
			masteriyo_cache()->delete( array( 'metadata', $wpdb->usermeta, 'user_id', $user_id ) );
		}
	}
}
