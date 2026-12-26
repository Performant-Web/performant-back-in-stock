<?php
/**
 * The signups table: the signup side (SPEC F3, §6, §9).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock;

/**
 * Static methods over $wpdb. Never logs or returns an address.
 */
final class Signups {

	/**
	 * The signups table of the current site.
	 */
	public static function table(): string {
		return Lifecycle::table_name();
	}

	/**
	 * Keyed hash of an address, so lookups never need the address itself.
	 *
	 * @param string $email Address.
	 */
	public static function email_key( string $email ): string {
		return hash_hmac( 'sha256', strtolower( trim( $email ) ), (string) get_option( 'perfbis_secret', '' ) );
	}

	/**
	 * Add a waiting signup. The unique (product_id, email_key) index decides duplicates, so
	 * concurrent identical posts still make one row.
	 *
	 * @param int    $product_id      Variation ID, or product ID for a simple product.
	 * @param int    $parent_id       Product ID.
	 * @param string $email           Sanitized address.
	 * @param int    $consent_version Consent-line version shown.
	 * @return bool True when a row was inserted.
	 */
	public static function add( int $product_id, int $parent_id, string $email, int $consent_version ): bool {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true ); // A missing table must not print; false is the answer.
		$inserted   = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (product_id, parent_id, email, email_key, state, tries, consent_at, consent_version) VALUES (%d, %d, %s, %s, %s, 0, %s, %d)',
				self::table(),
				$product_id,
				$parent_id,
				$email,
				self::email_key( $email ),
				'waiting',
				current_time( 'mysql', true ),
				$consent_version
			)
		);
		$wpdb->suppress_errors( $suppressed );
		return 1 === $inserted;
	}

	/**
	 * What Form\Guard needs, in one query: whether the row exists, rows for the product, rows in
	 * total, rows for the address. All states count.
	 *
	 * @param int    $product_id Product or variation ID.
	 * @param string $email_key  Result of email_key().
	 * @return array{exists: bool, product: int, total: int, address: int}
	 */
	public static function guard_counts( int $product_id, string $email_key ): array {
		global $wpdb;
		$table      = self::table();
		$suppressed = $wpdb->suppress_errors( true );
		$row        = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table, a live count.
			$wpdb->prepare(
				'SELECT EXISTS( SELECT 1 FROM %i WHERE product_id = %d AND email_key = %s ) AS row_exists,
				( SELECT COUNT(*) FROM %i WHERE product_id = %d ) AS product_rows,
				( SELECT COUNT(*) FROM %i ) AS total_rows,
				( SELECT COUNT(*) FROM %i WHERE email_key = %s ) AS address_rows',
				$table,
				$product_id,
				$email_key,
				$table,
				$product_id,
				$table,
				$table,
				$email_key
			),
			ARRAY_A
		);
		$wpdb->suppress_errors( $suppressed );
		if ( ! is_array( $row ) ) {
			return array(
				'exists'  => false,
				'product' => 0,
				'total'   => 0,
				'address' => 0,
			);
		}
		return array(
			'exists'  => '1' === (string) $row['row_exists'],
			'product' => (int) $row['product_rows'],
			'total'   => (int) $row['total_rows'],
			'address' => (int) $row['address_rows'],
		);
	}

	/**
	 * Make a product's waiting rows due, in one query. Rows already due or sending are left alone.
	 *
	 * @param int $product_id Product or variation ID (the column's value).
	 * @return int Rows changed.
	 */
	public static function make_due( int $product_id ): int {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$changed    = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->prepare(
				'UPDATE %i SET state = %s, next_try_at = %s WHERE product_id = %d AND state = %s',
				self::table(),
				'due',
				current_time( 'mysql', true ),
				$product_id,
				'waiting'
			)
		);
		$wpdb->suppress_errors( $suppressed );
		return is_int( $changed ) ? $changed : 0;
	}
}
