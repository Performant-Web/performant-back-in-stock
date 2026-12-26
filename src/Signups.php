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

	/**
	 * How many of a product's rows are waiting, in one query. 0 when the table is missing.
	 *
	 * @param int $product_id Product or variation ID.
	 */
	public static function waiting_count( int $product_id ): int {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$count      = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE product_id = %d AND state = %s', self::table(), $product_id, 'waiting' )
		);
		$wpdb->suppress_errors( $suppressed );
		return (int) $count;
	}

	/**
	 * Make a product's oldest waiting rows due, at most $limit of them, in two queries.
	 * Oldest is by consent time, then id. Rows already due or sending are left alone.
	 *
	 * @param int $product_id Product or variation ID (the column's value).
	 * @param int $limit      Most rows to make due.
	 * @return int Rows changed.
	 */
	public static function make_due_oldest( int $product_id, int $limit ): int {
		global $wpdb;
		if ( $limit < 1 ) {
			return 0;
		}
		$suppressed = $wpdb->suppress_errors( true );
		$ids        = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->prepare(
				'SELECT id FROM %i WHERE product_id = %d AND state = %s ORDER BY consent_at ASC, id ASC LIMIT %d',
				self::table(),
				$product_id,
				'waiting',
				$limit
			)
		);
		$changed    = 0;
		if ( is_array( $ids ) && $ids ) {
			$marks   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$sql     = "UPDATE %i SET state = %s, next_try_at = %s WHERE state = %s AND id IN ($marks)"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only.
			$args    = array_merge( array( self::table(), 'due', current_time( 'mysql', true ), 'waiting' ), array_map( 'intval', $ids ) );
			$changed = $wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB -- our own table; the placeholders are built above.
		}
		$wpdb->suppress_errors( $suppressed );
		return is_int( $changed ) ? $changed : 0;
	}

	/**
	 * Release claims older than the cutoff back to due, in one query.
	 *
	 * @param int $older_than_seconds Age of a claim, in seconds.
	 * @return int Rows released.
	 */
	public static function release_stale( int $older_than_seconds = 600 ): int {
		global $wpdb;
		$changed = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->prepare(
				'UPDATE %i SET state = %s, claimed_at = NULL WHERE state = %s AND claimed_at < %s',
				self::table(),
				'due',
				'sending',
				gmdate( 'Y-m-d H:i:s', time() - $older_than_seconds )
			)
		);
		return is_int( $changed ) ? $changed : 0;
	}

	/**
	 * Claim the oldest due row. The UPDATE succeeds for one caller only, so a row lost to another run
	 * makes this look at the next one.
	 *
	 * @return array{id: int, product_id: int, parent_id: int, email: string, tries: int}|null
	 */
	public static function claim_next(): ?array {
		global $wpdb;
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$now = gmdate( 'Y-m-d H:i:s' );
			$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
				$wpdb->prepare(
					'SELECT id, product_id, parent_id, email, tries FROM %i WHERE state = %s AND next_try_at <= %s ORDER BY next_try_at, id LIMIT 1',
					self::table(),
					'due',
					$now
				),
				ARRAY_A
			);
			if ( ! is_array( $row ) ) {
				return null;
			}
			$won = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
				$wpdb->prepare(
					'UPDATE %i SET state = %s, claimed_at = %s WHERE id = %d AND state = %s',
					self::table(),
					'sending',
					$now,
					(int) $row['id'],
					'due'
				)
			);
			if ( 1 === $won ) {
				return array(
					'id'         => (int) $row['id'],
					'product_id' => (int) $row['product_id'],
					'parent_id'  => (int) $row['parent_id'],
					'email'      => (string) $row['email'],
					'tries'      => (int) $row['tries'],
				);
			}
		}
		return null;
	}

	/**
	 * Delete a row.
	 *
	 * @param int $id Row ID.
	 */
	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
	}

	/**
	 * Put a claimed row back to waiting (the product is out of stock again).
	 *
	 * @param int $id Row ID.
	 */
	public static function release( int $id ): void {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->prepare( 'UPDATE %i SET state = %s, claimed_at = NULL, next_try_at = NULL WHERE id = %d', self::table(), 'waiting', $id )
		);
	}

	/**
	 * A send failed: count it and try again later, or delete the row after the third failure.
	 *
	 * @param int $id Row ID.
	 * @return bool True when the row will be tried again, false when it was deleted.
	 */
	public static function retry_later( int $id ): bool {
		global $wpdb;
		$tries = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT tries FROM %i WHERE id = %d', self::table(), $id ) ) + 1; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
		if ( $tries >= 3 ) {
			self::delete( $id );
			return false;
		}
		$delay = 1 === $tries ? HOUR_IN_SECONDS : DAY_IN_SECONDS;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->prepare(
				'UPDATE %i SET state = %s, claimed_at = NULL, tries = %d, next_try_at = %s WHERE id = %d',
				self::table(),
				'due',
				$tries,
				gmdate( 'Y-m-d H:i:s', time() + $delay ),
				$id
			)
		);
		return true;
	}

	/**
	 * Rows to act on now, in one query: due rows, plus stale claims when asked.
	 *
	 * @param bool $with_stale Also count claims older than 10 minutes.
	 */
	public static function due_count( bool $with_stale = false ): int {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( $with_stale ) {
			$count = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE ( state = %s AND next_try_at <= %s ) OR ( state = %s AND claimed_at < %s )',
					self::table(),
					'due',
					$now,
					'sending',
					gmdate( 'Y-m-d H:i:s', time() - 600 )
				)
			);
			return (int) $count;
		}
		$count = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE state = %s AND next_try_at <= %s', self::table(), 'due', $now )
		);
		return (int) $count;
	}

	/**
	 * Row counts by state, in one query.
	 *
	 * @return array<string, int>|null State => rows; null when the query fails (no table).
	 */
	public static function state_counts(): ?array {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table, a live count.
			$wpdb->prepare( 'SELECT state, COUNT(*) AS n FROM %i GROUP BY state', self::table() ),
			ARRAY_A
		);
		$failed     = '' !== $wpdb->last_error;
		$wpdb->suppress_errors( $suppressed );
		if ( $failed || ! is_array( $rows ) ) {
			return null;
		}
		return array_map( 'intval', array_column( $rows, 'n', 'state' ) );
	}

	/**
	 * Due rows whose time came more than the given seconds ago.
	 *
	 * @param int $seconds Age in seconds.
	 */
	public static function overdue_count( int $seconds ): int {
		global $wpdb;
		$count = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE state = %s AND next_try_at < %s', self::table(), 'due', gmdate( 'Y-m-d H:i:s', time() - $seconds ) )
		);
		return (int) $count;
	}

	/**
	 * The earliest time a due row will be tried, when that is in the future.
	 *
	 * @return int|null Unix time.
	 */
	public static function next_try_time(): ?int {
		global $wpdb;
		$at = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->prepare( 'SELECT MIN(next_try_at) FROM %i WHERE state = %s AND next_try_at > %s', self::table(), 'due', gmdate( 'Y-m-d H:i:s' ) )
		);
		return $at ? (int) strtotime( $at . ' UTC' ) : null;
	}

	/**
	 * One page of an address's rows, oldest first, for the privacy exporter (SPEC F7).
	 *
	 * @param string $email_key Result of email_key().
	 * @param int    $limit     Rows per page.
	 * @param int    $offset    Rows to skip.
	 * @return array<int, array{product_id: string, email: string, consent_at: string, consent_version: string}>
	 */
	public static function for_address( string $email_key, int $limit, int $offset ): array {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table, a live read.
			$wpdb->prepare(
				'SELECT product_id, email, consent_at, consent_version FROM %i WHERE email_key = %s ORDER BY id LIMIT %d OFFSET %d',
				self::table(),
				$email_key,
				$limit,
				$offset
			),
			ARRAY_A
		);
		$wpdb->suppress_errors( $suppressed );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete up to $limit rows consented before the cutoff, oldest first (SPEC F5, §6 3). A row being
	 * sent is left alone: SendJob owns it and holds it for at most 10 minutes.
	 *
	 * @param string $utc_cutoff Mysql time, UTC.
	 * @param int    $limit      Most rows to delete in this query.
	 * @return int Rows deleted.
	 */
	public static function delete_older_than( string $utc_cutoff, int $limit ): int {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$deleted    = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->prepare(
				'DELETE FROM %i WHERE consent_at < %s AND state <> %s ORDER BY consent_at LIMIT %d',
				self::table(),
				$utc_cutoff,
				'sending',
				$limit
			)
		);
		$wpdb->suppress_errors( $suppressed );
		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * Delete every row of an address, in one query, whatever its state (SPEC F7).
	 *
	 * @param string $email_key Result of email_key().
	 * @return int Rows deleted.
	 */
	public static function delete_for_address( string $email_key ): int {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$deleted    = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->prepare( 'DELETE FROM %i WHERE email_key = %s', self::table(), $email_key )
		);
		$wpdb->suppress_errors( $suppressed );
		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * One page of the products people wait for, in one grouped query (SPEC F6). Every state counts:
	 * a due or sending row is still someone waiting. Never returns an address.
	 *
	 * @param int $per_page Groups per page.
	 * @param int $page     Page, from 1.
	 * @return array<int, array{product_id: int, parent_id: int, waiting: int, oldest: string}>|null Null when the query fails (no table).
	 */
	public static function waiting_by_product( int $per_page, int $page ): ?array {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table, a live read.
			$wpdb->prepare(
				'SELECT product_id, parent_id, COUNT(*) AS waiting, MIN(consent_at) AS oldest FROM %i GROUP BY product_id, parent_id ORDER BY waiting DESC, oldest ASC, product_id ASC LIMIT %d OFFSET %d',
				self::table(),
				$per_page,
				max( 0, $page - 1 ) * $per_page
			),
			ARRAY_A
		);
		$failed     = '' !== $wpdb->last_error;
		$wpdb->suppress_errors( $suppressed );
		if ( $failed || ! is_array( $rows ) ) {
			return null;
		}
		return array_map(
			static function ( $row ) {
				return array(
					'product_id' => (int) $row['product_id'],
					'parent_id'  => (int) $row['parent_id'],
					'waiting'    => (int) $row['waiting'],
					'oldest'     => (string) $row['oldest'],
				);
			},
			$rows
		);
	}

	/**
	 * How many product groups have rows, for paging (SPEC F6).
	 *
	 * @return int Groups, or -1 when the query fails (no table).
	 */
	public static function product_groups(): int {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$count      = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table, a live count.
			$wpdb->prepare( 'SELECT COUNT(*) FROM ( SELECT 1 FROM %i GROUP BY product_id, parent_id ) AS perfbis_groups', self::table() )
		);
		$failed     = '' !== $wpdb->last_error;
		$wpdb->suppress_errors( $suppressed );
		return $failed || null === $count ? -1 : (int) $count;
	}

	/**
	 * The grouped rows joined to WooCommerce's lookup table, as a subquery (SPEC F13). Read only.
	 * "Waiting" for a view means rows in state waiting; the lookup has one row per product.
	 */
	private static function grouped_with_stock(): string {
		global $wpdb;
		return $wpdb->prepare(
			"SELECT s.product_id, s.parent_id, COUNT(*) AS waiting, SUM(s.state = 'waiting') AS rows_waiting, MIN(s.consent_at) AS oldest, l.stock_status AS stock_status, l.stock_quantity AS stock_quantity FROM %i s LEFT JOIN %i l ON l.product_id = s.product_id GROUP BY s.product_id, s.parent_id, l.stock_status, l.stock_quantity", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders
			self::table(),
			$wpdb->prefix . 'wc_product_meta_lookup'
		);
	}

	/**
	 * The condition each view puts on a grouped row (fixed strings, never user input).
	 *
	 * @param string $view all, soldout, instock or short.
	 */
	private static function view_condition( string $view ): string {
		$conditions = array(
			'all'     => '1=1',
			'soldout' => "stock_status = 'outofstock'",
			'instock' => "stock_status = 'instock' AND rows_waiting >= 1",
			'short'   => "stock_status = 'instock' AND rows_waiting >= 1 AND stock_quantity IS NOT NULL AND stock_quantity < rows_waiting",
		);
		return $conditions[ $view ] ?? '1=1';
	}

	/**
	 * One page of a stock view, in one query, in v0.1's order (SPEC F13). Never returns an address.
	 *
	 * @param string $view     all, soldout, instock or short.
	 * @param int    $per_page Groups per page.
	 * @param int    $page     Page, from 1.
	 * @return array<int, array{product_id: int, parent_id: int, waiting: int, oldest: string}>|null Null when the query fails.
	 */
	public static function waiting_by_product_in_view( string $view, int $per_page, int $page ): ?array {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		// The subquery is prepared already; the view condition is a fixed string and the limits are integers.
		$sql    = 'SELECT product_id, parent_id, waiting, oldest FROM ( ' . self::grouped_with_stock() . ' ) AS perfbis_groups WHERE ' . self::view_condition( $view ) . ' ORDER BY waiting DESC, oldest ASC, product_id ASC LIMIT ' . max( 1, $per_page ) . ' OFFSET ' . ( max( 0, $page - 1 ) * max( 1, $per_page ) );
		$rows   = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- our own table, the parts are prepared or fixed.
		$failed = '' !== $wpdb->last_error;
		$wpdb->suppress_errors( $suppressed );
		if ( $failed || ! is_array( $rows ) ) {
			return null;
		}
		return array_map(
			static function ( $row ) {
				return array(
					'product_id' => (int) $row['product_id'],
					'parent_id'  => (int) $row['parent_id'],
					'waiting'    => (int) $row['waiting'],
					'oldest'     => (string) $row['oldest'],
				);
			},
			$rows
		);
	}

	/**
	 * The size of every view, in one query (SPEC F13); also the paging total.
	 *
	 * @return array{all: int, soldout: int, instock: int, short: int}|null Null when the query fails.
	 */
	public static function view_counts(): ?array {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$select     = 'SELECT COUNT(*) AS c_all';
		foreach ( array( 'soldout', 'instock', 'short' ) as $view ) {
			$select .= ', COALESCE(SUM(CASE WHEN ' . self::view_condition( $view ) . ' THEN 1 ELSE 0 END), 0) AS c_' . $view;
		}
		$row    = $wpdb->get_row( $select . ' FROM ( ' . self::grouped_with_stock() . ' ) AS perfbis_groups', ARRAY_A ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- our own table, the parts are prepared or fixed.
		$failed = '' !== $wpdb->last_error;
		$wpdb->suppress_errors( $suppressed );
		if ( $failed || ! is_array( $row ) ) {
			return null;
		}
		return array(
			'all'     => (int) $row['c_all'],
			'soldout' => (int) $row['c_soldout'],
			'instock' => (int) $row['c_instock'],
			'short'   => (int) $row['c_short'],
		);
	}

	/**
	 * Delete every row of a product, in one query, whatever its state (SPEC F6 "Remove all waiting").
	 *
	 * @param int $product_id Product or variation ID (the column's value).
	 * @return int Rows deleted.
	 */
	public static function delete_for_product( int $product_id ): int {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$deleted    = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$wpdb->prepare( 'DELETE FROM %i WHERE product_id = %d', self::table(), $product_id )
		);
		$wpdb->suppress_errors( $suppressed );
		return is_int( $deleted ) ? $deleted : 0;
	}
}
