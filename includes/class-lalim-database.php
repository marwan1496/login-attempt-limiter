<?php
/**
 * Database layer: one row per IP address.
 *
 * @package Login_Attempt_Limiter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attempts table and queries.
 *
 * Direct queries are intentional: this is custom-table data that must be read
 * fresh on every login attempt, so object caching would defeat its purpose.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery
 */
class LALIM_Database {

	const DB_VERSION = '1';
	const CRON_HOOK  = 'lalim_purge_expired';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'lalim_attempts';
	}

	/**
	 * Create the table and schedule cleanup.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = esc_sql( self::table() );
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
  ip varchar(45) NOT NULL,
  attempts int(10) unsigned NOT NULL default 0,
  first_attempt int(10) unsigned NOT NULL default 0,
  last_attempt int(10) unsigned NOT NULL default 0,
  locked_until int(10) unsigned NOT NULL default 0,
  PRIMARY KEY  (ip),
  KEY locked_until (locked_until)
) {$charset};"
		);
		update_option( 'lalim_db_version', self::DB_VERSION );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Install lazily (covers network activation and updates).
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'lalim_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
		add_action( self::CRON_HOOK, array( __CLASS__, 'purge' ) );
	}

	/**
	 * Remove the cleanup event.
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Seconds left on a lockout (0 if not locked).
	 *
	 * @param string $ip IP address.
	 * @return int
	 */
	public static function lock_remaining( $ip ) {
		global $wpdb;
		$table = esc_sql( self::table() );
		$until = (int) $wpdb->get_var( $wpdb->prepare( "SELECT locked_until FROM {$table} WHERE ip = %s", $ip ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is internal.
		return max( 0, $until - time() );
	}

	/**
	 * Record a failed attempt; lock the IP when the limit is reached.
	 *
	 * @param string $ip IP address.
	 * @return int Seconds locked for, or 0 if not (yet) locked.
	 */
	public static function record_failure( $ip ) {
		global $wpdb;
		$table    = esc_sql( self::table() );
		$settings = LALIM_Settings::all();
		$now      = time();

		// Forget stale windows and expired lockouts so counting starts fresh.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE ip = %s AND ( ( locked_until > 0 AND locked_until <= %d ) OR ( locked_until = 0 AND first_attempt < %d ) )", $ip, $now, $now - ( $settings['window_minutes'] * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Atomic upsert, safe under concurrent brute-force requests.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} ( ip, attempts, first_attempt, last_attempt ) VALUES ( %s, 1, %d, %d ) ON DUPLICATE KEY UPDATE attempts = attempts + 1, last_attempt = VALUES( last_attempt )", $ip, $now, $now ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT attempts, locked_until FROM {$table} WHERE ip = %s", $ip ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $row && (int) $row->attempts >= (int) $settings['max_attempts'] && 0 === (int) $row->locked_until ) {
			$duration = (int) $settings['lockout_minutes'] * MINUTE_IN_SECONDS;
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET locked_until = %d WHERE ip = %s", $now + $duration, $ip ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return $duration;
		}
		return 0;
	}

	/**
	 * Clear one IP.
	 *
	 * @param string $ip IP address.
	 * @return void
	 */
	public static function reset( $ip ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'ip' => $ip ), array( '%s' ) );
	}

	/**
	 * Clear all active lockouts.
	 *
	 * @return void
	 */
	public static function reset_all_locks() {
		global $wpdb;
		$table = esc_sql( self::table() );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE locked_until > %d", 0 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Currently locked IPs.
	 *
	 * @param int $limit Maximum rows.
	 * @return array
	 */
	public static function locked( $limit = 100 ) {
		global $wpdb;
		$table = esc_sql( self::table() );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT ip, attempts, locked_until FROM {$table} WHERE locked_until > %d ORDER BY locked_until DESC LIMIT %d", time(), $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Aggregate numbers for the dashboard cards.
	 *
	 * @return array
	 */
	public static function stats() {
		global $wpdb;
		$table = esc_sql( self::table() );
		$now   = time();
		$day   = $now - DAY_IN_SECONDS;
		return array(
			'locked_now'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE locked_until > %d", $now ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			'failed_24h'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE( SUM( attempts ), 0 ) FROM {$table} WHERE last_attempt > %d", $day ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			'lockouts_24h' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE locked_until > %d", $day ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * Delete expired rows (daily cron).
	 *
	 * @return void
	 */
	public static function purge() {
		global $wpdb;
		$table    = esc_sql( self::table() );
		$settings = LALIM_Settings::all();
		$now      = time();
		$cutoff   = $now - max( DAY_IN_SECONDS, $settings['window_minutes'] * MINUTE_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE ( locked_until > 0 AND locked_until < %d ) OR ( locked_until = 0 AND last_attempt < %d )", $now - DAY_IN_SECONDS, $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
