<?php
/**
 * Database handler for Scheduling & Submission Limits for Contact Form 7.
 *
 * @package SLCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database handler for submission logs.
 */
class SLCF7_DB {

	/**
	 * Returns the custom logs table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'slcf7_logs';
	}

	/**
	 * Creates or updates the custom logs table.
	 */
	public static function create_table() {
		global $wpdb;

		$table_name      = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ip_hash varchar(64) NOT NULL DEFAULT '',
			email varchar(191) NOT NULL DEFAULT '',
			slot varchar(191) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY form_created (form_id, created_at),
			KEY form_ip_created (form_id, ip_hash, created_at),
			KEY form_email_created (form_id, email, created_at),
			KEY form_user_created (form_id, user_id, created_at),
			KEY form_slot (form_id, slot)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Hashes an IP address using site auth salt for privacy-preserving rate limiting.
	 *
	 * @param string $ip Raw IP address.
	 * @return string
	 */
	public static function hash_ip( $ip ) {
		$ip = trim( (string) $ip );
		if ( '' === $ip ) {
			return '';
		}
		return hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
	}

	/**
	 * Detects the client IP address safely.
	 *
	 * @return string
	 */
	public static function get_client_ip() {
		$candidates = array(
			'HTTP_CF_CONNECTING_IP',
			'HTTP_X_REAL_IP',
			'HTTP_X_FORWARDED_FOR',
			'REMOTE_ADDR',
		);

		foreach ( $candidates as $key ) {
			if ( empty( $_SERVER[ $key ] ) ) {
				continue;
			}
			$raw = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
			if ( false !== strpos( $raw, ',' ) ) {
				$parts = explode( ',', $raw );
				$raw   = trim( $parts[0] );
			}
			$validated = filter_var( $raw, FILTER_VALIDATE_IP );
			if ( false !== $validated ) {
				return $validated;
			}
		}

		return '';
	}

	/**
	 * Returns the current cache version for log queries.
	 *
	 * @return string
	 */
	private static function get_cache_version() {
		$ver = wp_cache_get( 'slcf7_logs_ver', 'slcf7_logs' );
		if ( ! is_string( $ver ) || '' === $ver ) {
			$ver = '1';
			wp_cache_set( 'slcf7_logs_ver', $ver, 'slcf7_logs' );
		}
		return $ver;
	}

	/**
	 * Bumps the cache version when log data changes.
	 */
	private static function bump_cache_version() {
		wp_cache_set( 'slcf7_logs_ver', (string) microtime( true ), 'slcf7_logs' );
	}

	/**
	 * Returns the WordPress database connection.
	 *
	 * @return wpdb
	 */
	private static function db() {
		global $wpdb;
		return $wpdb;
	}

	/**
	 * Wrapper for wpdb::prepare.
	 *
	 * @param string $query   SQL query with placeholders.
	 * @param mixed  ...$args Placeholder values.
	 * @return string
	 */
	private static function db_prepare( $query, ...$args ) {
		return (string) call_user_func_array(
			array( self::db(), 'prepare' ),
			array_merge( array( (string) $query ), $args )
		);
	}

	/**
	 * Wrapper for wpdb::insert.
	 *
	 * @param string $table  Table name.
	 * @param array  $data   Row data.
	 * @param array  $format Data formats.
	 * @return int|false
	 */
	private static function db_insert( $table, $data, $format ) {
		return call_user_func( array( self::db(), 'insert' ), $table, $data, $format );
	}

	/**
	 * Wrapper for wpdb::get_var.
	 *
	 * @param string $query SQL query.
	 * @return string|null
	 */
	private static function db_get_var( $query ) {
		return call_user_func( array( self::db(), 'get_var' ), (string) $query );
	}

	/**
	 * Wrapper for wpdb::get_results.
	 *
	 * @param string $query  SQL query.
	 * @param string $output Output type.
	 * @return array
	 */
	private static function db_get_results( $query, $output = ARRAY_A ) {
		$rows = call_user_func( array( self::db(), 'get_results' ), (string) $query, $output );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Drops the custom logs table.
	 */
	public static function drop_table() {
		wp_cache_delete( 'slcf7_logs_ver', 'slcf7_logs' );
		$sql = self::db_prepare( 'DROP TABLE IF EXISTS %i', self::table_name() );
		call_user_func( array( self::db(), 'query' ), $sql );
	}

	/**
	 * Inserts a submission log entry.
	 *
	 * @param int    $form_id Form ID.
	 * @param int    $user_id User ID (0 if guest).
	 * @param string $ip_hash Hashed IP.
	 * @param string $email   Submitted email.
	 * @param string $slot    Selected slot label.
	 * @return int|false Inserted row ID or false on failure.
	 */
	public static function insert_log( $form_id, $user_id, $ip_hash, $email, $slot ) {
		$inserted = self::db_insert(
			self::table_name(),
			array(
				'form_id'    => absint( $form_id ),
				'user_id'    => absint( $user_id ),
				'ip_hash'    => sanitize_text_field( (string) $ip_hash ),
				'email'      => sanitize_email( (string) $email ),
				'slot'       => sanitize_text_field( (string) $slot ),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		if ( $inserted ) {
			self::bump_cache_version();
			return (int) self::db()->insert_id;
		}

		return false;
	}

	/**
	 * Counts recent submissions by IP hash since a given MySQL datetime.
	 *
	 * @param int    $form_id     Form ID.
	 * @param string $ip_hash     Hashed IP.
	 * @param string $since_mysql MySQL datetime string (local WP time).
	 * @return int
	 */
	public static function count_recent_by_ip( $form_id, $ip_hash, $since_mysql ) {
		if ( '' === $ip_hash ) {
			return 0;
		}

		$form_id   = absint( $form_id );
		$cache_key = 'ip_' . self::get_cache_version() . '_' . md5( $form_id . '|' . $ip_hash . '|' . $since_mysql );
		$cached    = wp_cache_get( $cache_key, 'slcf7_logs' );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$sql   = self::db_prepare(
			'SELECT COUNT(*) FROM %i WHERE form_id = %d AND ip_hash = %s AND created_at >= %s',
			self::table_name(),
			$form_id,
			$ip_hash,
			$since_mysql
		);
		$count = (int) self::db_get_var( $sql );

		wp_cache_set( $cache_key, $count, 'slcf7_logs', MINUTE_IN_SECONDS );
		return $count;
	}

	/**
	 * Counts recent submissions by email since a given MySQL datetime.
	 *
	 * @param int    $form_id     Form ID.
	 * @param string $email       Email address.
	 * @param string $since_mysql MySQL datetime string.
	 * @return int
	 */
	public static function count_recent_by_email( $form_id, $email, $since_mysql ) {
		$email = strtolower( sanitize_email( (string) $email ) );
		if ( '' === $email ) {
			return 0;
		}

		$form_id   = absint( $form_id );
		$cache_key = 'email_' . self::get_cache_version() . '_' . md5( $form_id . '|' . $email . '|' . $since_mysql );
		$cached    = wp_cache_get( $cache_key, 'slcf7_logs' );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$sql   = self::db_prepare(
			'SELECT COUNT(*) FROM %i WHERE form_id = %d AND LOWER(email) = %s AND created_at >= %s',
			self::table_name(),
			$form_id,
			$email,
			$since_mysql
		);
		$count = (int) self::db_get_var( $sql );

		wp_cache_set( $cache_key, $count, 'slcf7_logs', MINUTE_IN_SECONDS );
		return $count;
	}

	/**
	 * Counts recent submissions by user ID since a given MySQL datetime.
	 *
	 * @param int    $form_id     Form ID.
	 * @param int    $user_id     User ID.
	 * @param string $since_mysql MySQL datetime string.
	 * @return int
	 */
	public static function count_recent_by_user( $form_id, $user_id, $since_mysql = '' ) {
		$user_id = absint( $user_id );
		if ( 0 === $user_id ) {
			return 0;
		}

		$form_id   = absint( $form_id );
		$cache_key = 'user_' . self::get_cache_version() . '_' . md5( $form_id . '|' . $user_id . '|' . $since_mysql );
		$cached    = wp_cache_get( $cache_key, 'slcf7_logs' );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$table = self::table_name();
		if ( '' === $since_mysql ) {
			$sql = self::db_prepare(
				'SELECT COUNT(*) FROM %i WHERE form_id = %d AND user_id = %d',
				$table,
				$form_id,
				$user_id
			);
		} else {
			$sql = self::db_prepare(
				'SELECT COUNT(*) FROM %i WHERE form_id = %d AND user_id = %d AND created_at >= %s',
				$table,
				$form_id,
				$user_id,
				$since_mysql
			);
		}
		$count = (int) self::db_get_var( $sql );

		wp_cache_set( $cache_key, $count, 'slcf7_logs', MINUTE_IN_SECONDS );
		return $count;
	}

	/**
	 * Returns associative array of slot => submission count for a form.
	 *
	 * @param int $form_id Form ID.
	 * @return array<string, int>
	 */
	public static function get_slot_counts( $form_id ) {
		$form_id   = absint( $form_id );
		$cache_key = 'slots_' . self::get_cache_version() . '_' . $form_id;
		$cached    = wp_cache_get( $cache_key, 'slcf7_logs' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$sql  = self::db_prepare(
			"SELECT slot, COUNT(*) AS cnt FROM %i WHERE form_id = %d AND slot <> '' GROUP BY slot",
			self::table_name(),
			$form_id
		);
		$rows = self::db_get_results( $sql, ARRAY_A );

		$counts = array();
		foreach ( $rows as $row ) {
			$counts[ $row['slot'] ] = (int) $row['cnt'];
		}

		wp_cache_set( $cache_key, $counts, 'slcf7_logs', MINUTE_IN_SECONDS );
		return $counts;
	}

	/**
	 * Fetches paginated logs for the admin viewer.
	 *
	 * @param array $args Query arguments: form_id, search, limit, offset.
	 * @return array
	 */
	public static function get_logs( $args = array() ) {
		$defaults = array(
			'form_id' => 0,
			'search'  => '',
			'limit'   => 25,
			'offset'  => 0,
		);
		$args     = wp_parse_args( $args, $defaults );

		$table   = self::table_name();
		$form_id = absint( $args['form_id'] );
		$search  = sanitize_text_field( (string) $args['search'] );
		$limit   = max( 1, absint( $args['limit'] ) );
		$offset  = max( 0, absint( $args['offset'] ) );

		$cache_key = 'logs_' . self::get_cache_version() . '_' . md5( $form_id . '|' . $search . '|' . $limit . '|' . $offset );
		$cached    = wp_cache_get( $cache_key, 'slcf7_logs' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		if ( $form_id > 0 && '' !== $search ) {
			$like = '%' . self::db()->esc_like( $search ) . '%';
			$sql  = self::db_prepare(
				'SELECT id, form_id, user_id, ip_hash, email, slot, created_at FROM %i WHERE form_id = %d AND (email LIKE %s OR slot LIKE %s OR ip_hash LIKE %s) ORDER BY id DESC LIMIT %d OFFSET %d',
				$table,
				$form_id,
				$like,
				$like,
				$like,
				$limit,
				$offset
			);
		} elseif ( $form_id > 0 ) {
			$sql = self::db_prepare(
				'SELECT id, form_id, user_id, ip_hash, email, slot, created_at FROM %i WHERE form_id = %d ORDER BY id DESC LIMIT %d OFFSET %d',
				$table,
				$form_id,
				$limit,
				$offset
			);
		} elseif ( '' !== $search ) {
			$like = '%' . self::db()->esc_like( $search ) . '%';
			$sql  = self::db_prepare(
				'SELECT id, form_id, user_id, ip_hash, email, slot, created_at FROM %i WHERE (email LIKE %s OR slot LIKE %s OR ip_hash LIKE %s) ORDER BY id DESC LIMIT %d OFFSET %d',
				$table,
				$like,
				$like,
				$like,
				$limit,
				$offset
			);
		} else {
			$sql = self::db_prepare(
				'SELECT id, form_id, user_id, ip_hash, email, slot, created_at FROM %i ORDER BY id DESC LIMIT %d OFFSET %d',
				$table,
				$limit,
				$offset
			);
		}

		$results = self::db_get_results( $sql, ARRAY_A );
		wp_cache_set( $cache_key, $results, 'slcf7_logs', MINUTE_IN_SECONDS );
		return $results;
	}

	/**
	 * Counts total logs matching filter criteria.
	 *
	 * @param array $args Query arguments: form_id, search.
	 * @return int
	 */
	public static function count_logs( $args = array() ) {
		$defaults = array(
			'form_id' => 0,
			'search'  => '',
		);
		$args     = wp_parse_args( $args, $defaults );

		$table   = self::table_name();
		$form_id = absint( $args['form_id'] );
		$search  = sanitize_text_field( (string) $args['search'] );

		$cache_key = 'count_' . self::get_cache_version() . '_' . md5( $form_id . '|' . $search );
		$cached    = wp_cache_get( $cache_key, 'slcf7_logs' );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		if ( $form_id > 0 && '' !== $search ) {
			$like = '%' . self::db()->esc_like( $search ) . '%';
			$sql  = self::db_prepare(
				'SELECT COUNT(*) FROM %i WHERE form_id = %d AND (email LIKE %s OR slot LIKE %s OR ip_hash LIKE %s)',
				$table,
				$form_id,
				$like,
				$like,
				$like
			);
		} elseif ( $form_id > 0 ) {
			$sql = self::db_prepare(
				'SELECT COUNT(*) FROM %i WHERE form_id = %d',
				$table,
				$form_id
			);
		} elseif ( '' !== $search ) {
			$like = '%' . self::db()->esc_like( $search ) . '%';
			$sql  = self::db_prepare(
				'SELECT COUNT(*) FROM %i WHERE (email LIKE %s OR slot LIKE %s OR ip_hash LIKE %s)',
				$table,
				$like,
				$like,
				$like
			);
		} else {
			$sql = self::db_prepare(
				'SELECT COUNT(*) FROM %i',
				$table
			);
		}

		$count = (int) self::db_get_var( $sql );
		wp_cache_set( $cache_key, $count, 'slcf7_logs', MINUTE_IN_SECONDS );
		return $count;
	}

	/**
	 * Fetches all logs for CSV export (optionally filtered by form_id).
	 *
	 * @param int $form_id Optional form ID.
	 * @return array
	 */
	public static function get_logs_for_export( $form_id = 0 ) {
		$form_id = absint( $form_id );
		$table   = self::table_name();
		if ( $form_id > 0 ) {
			$sql = self::db_prepare(
				'SELECT id, form_id, user_id, ip_hash, email, slot, created_at FROM %i WHERE form_id = %d ORDER BY id DESC',
				$table,
				$form_id
			);
		} else {
			$sql = self::db_prepare(
				'SELECT id, form_id, user_id, ip_hash, email, slot, created_at FROM %i ORDER BY id DESC',
				$table
			);
		}

		return self::db_get_results( $sql, ARRAY_A );
	}
}
