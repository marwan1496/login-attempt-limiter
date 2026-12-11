<?php
/**
 * Core login limiting logic.
 *
 * @package Login_Attempt_Limiter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks into the WordPress authentication flow.
 */
class LALIM_Limiter {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		// Late priority: overrides a successful result while the IP is locked.
		add_filter( 'authenticate', array( $this, 'enforce_lock' ), 100, 1 );
		add_action( 'wp_login_failed', array( $this, 'on_failure' ), 10, 2 );
		add_action( 'wp_login', array( $this, 'on_success' ), 10, 0 );
	}

	/**
	 * Normalize and validate an IP (compresses IPv6).
	 *
	 * @param string $ip Raw IP.
	 * @return string Empty string if invalid.
	 */
	public static function normalize_ip( $ip ) {
		$ip = trim( (string) $ip );
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$packed = inet_pton( $ip );
		return false === $packed ? '' : (string) inet_ntop( $packed );
	}

	/**
	 * Visitor IP according to the configured source.
	 *
	 * @return string Empty string if unknown.
	 */
	public static function client_ip() {
		$source = LALIM_Settings::all()['ip_source'];
		$raw    = '';
		if ( array_key_exists( $source, LALIM_Settings::ip_sources() ) && isset( $_SERVER[ $source ] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_SERVER[ $source ] ) );
		}
		if ( 'HTTP_X_FORWARDED_FOR' === $source && false !== strpos( $raw, ',' ) ) {
			// The proxy appends the address it saw, so the last entry cannot be forged by the client.
			$parts = explode( ',', $raw );
			$raw   = end( $parts );
		}
		$ip = self::normalize_ip( $raw );
		if ( '' === $ip && 'REMOTE_ADDR' !== $source && isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = self::normalize_ip( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) );
		}
		/**
		 * Filters the detected client IP.
		 *
		 * @param string $ip Client IP.
		 */
		return (string) apply_filters( 'lalim_client_ip', $ip );
	}

	/**
	 * Whether the IP is exempt from limiting.
	 *
	 * @param string $ip IP address.
	 * @return bool
	 */
	public static function is_allowlisted( $ip ) {
		return in_array( $ip, LALIM_Settings::allowlist(), true );
	}

	/**
	 * Whether limiting applies to the current request.
	 *
	 * @param string $ip Client IP.
	 * @return bool
	 */
	private function applies( $ip ) {
		return '' !== $ip && ! self::is_allowlisted( $ip );
	}

	/**
	 * Block authentication while the IP is locked.
	 *
	 * @param WP_User|WP_Error|null $user Result so far.
	 * @return WP_User|WP_Error|null
	 */
	public function enforce_lock( $user ) {
		$ip = self::client_ip();
		if ( ! $this->applies( $ip ) ) {
			return $user;
		}
		$remaining = LALIM_Database::lock_remaining( $ip );
		if ( $remaining > 0 ) {
			$minutes = (int) ceil( $remaining / MINUTE_IN_SECONDS );
			return new WP_Error(
				'lalim_locked',
				sprintf(
					/* translators: %d: minutes remaining. */
					_n(
						'<strong>Error:</strong> Too many failed login attempts. Please try again in %d minute.',
						'<strong>Error:</strong> Too many failed login attempts. Please try again in %d minutes.',
						$minutes,
						'login-attempt-limiter'
					),
					$minutes
				)
			);
		}
		return $user;
	}

	/**
	 * Count a failed login.
	 *
	 * @param string        $username Attempted username (never stored).
	 * @param WP_Error|null $error    Error that caused the failure.
	 * @return void
	 */
	public function on_failure( $username, $error = null ) {
		unset( $username );
		$countable = array( 'invalid_username', 'invalid_email', 'incorrect_password', 'authentication_failed' );
		if ( $error instanceof WP_Error && ! array_intersect( $countable, $error->get_error_codes() ) ) {
			return; // Empty fields, our own lockout error, etc.
		}
		$ip = self::client_ip();
		if ( $this->applies( $ip ) ) {
			LALIM_Database::record_failure( $ip );
		}
	}

	/**
	 * Clear the counter after a successful login.
	 *
	 * @return void
	 */
	public function on_success() {
		$ip = self::client_ip();
		if ( '' !== $ip && 0 === LALIM_Database::lock_remaining( $ip ) ) {
			LALIM_Database::reset( $ip );
		}
	}
}
