<?php

defined( 'ABSPATH' ) || exit;

use Masteriyo\Database\Migration;
use Masteriyo\Helper\RestAuth;

/**
 * Replace the plaintext secret of every stored REST API key with a salted hash.
 *
 * Keys keep working, because authentication hashes the supplied secret the same way.
 * Their secrets can no longer be displayed; only a key created afterwards shows its
 * secret, once, in the create response.
 */
class HashRestApiKeySecrets extends Migration {

	/**
	 * Run the migration.
	 *
	 * An unfinished run needs no retry limit: it waits only for a usermeta read or update
	 * to succeed, which WordPress itself depends on.
	 *
	 * @return void|false False while a usable key may still hold its plain secret, so the
	 *                    migrator runs this again on the next request.
	 */
	public function up() {
		global $wpdb;

		$finished = true;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT umeta_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s",
				RestAuth::KEYS_USER_META_KEY
			)
		);

		// A failed read returns no rows, which must not pass for "nothing to hash".
		if ( '' !== $wpdb->last_error ) {
			return false;
		}

		foreach ( (array) $rows as $row ) {
			$item = json_decode( $row->meta_value, true );

			if ( ! is_array( $item ) || ! isset( $item['secret'] ) ) {
				continue;
			}

			if ( ! RestAuth::harden_record( (int) $row->umeta_id ) ) {
				$finished = false;
			}
		}

		if ( ! $finished ) {
			return false;
		}
	}

	/**
	 * Reverse the migration. A hash cannot be turned back into the secret.
	 */
	public function down() {
	}
}
