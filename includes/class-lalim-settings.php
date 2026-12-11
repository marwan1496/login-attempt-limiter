<?php
/**
 * Settings storage.
 *
 * @package Login_Attempt_Limiter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and sanitizes settings.
 */
class LALIM_Settings {

	const OPTION = 'lalim_settings';

	/**
	 * Allowed IP sources (server variables).
	 *
	 * @return array Key => label.
	 */
	public static function ip_sources() {
		return array(
			'REMOTE_ADDR'           => __( 'Direct connection (REMOTE_ADDR) — recommended', 'login-attempt-limiter' ),
			'HTTP_X_FORWARDED_FOR'  => __( 'Reverse proxy (X-Forwarded-For)', 'login-attempt-limiter' ),
			'HTTP_CF_CONNECTING_IP' => __( 'Cloudflare (CF-Connecting-IP)', 'login-attempt-limiter' ),
			'HTTP_X_REAL_IP'        => __( 'Nginx proxy (X-Real-IP)', 'login-attempt-limiter' ),
		);
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'max_attempts'    => 5,
			'lockout_minutes' => 20,
			'window_minutes'  => 60,
			'ip_source'       => 'REMOTE_ADDR',
			'allowlist'       => '',
		);
	}

	/**
	 * All settings.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Allowlisted IPs as an array.
	 *
	 * @return string[]
	 */
	public static function allowlist() {
		$lines = preg_split( '/\R/', (string) self::all()['allowlist'] );
		return array_values( array_filter( array_map( 'trim', $lines ) ) );
	}

	/**
	 * Sanitize callback.
	 *
	 * @param mixed $input Unslashed input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$out      = array();

		$clamp = static function ( $value, $min, $max, $fallback ) {
			$value = absint( $value );
			return 0 === $value ? $fallback : min( max( $value, $min ), $max );
		};

		$out['max_attempts']    = $clamp( isset( $input['max_attempts'] ) ? $input['max_attempts'] : 0, 1, 100, $defaults['max_attempts'] );
		$out['lockout_minutes'] = $clamp( isset( $input['lockout_minutes'] ) ? $input['lockout_minutes'] : 0, 1, 43200, $defaults['lockout_minutes'] );
		$out['window_minutes']  = $clamp( isset( $input['window_minutes'] ) ? $input['window_minutes'] : 0, 1, 10080, $defaults['window_minutes'] );

		$source           = isset( $input['ip_source'] ) ? sanitize_text_field( $input['ip_source'] ) : '';
		$out['ip_source'] = array_key_exists( $source, self::ip_sources() ) ? $source : $defaults['ip_source'];

		$valid = array();
		$lines = isset( $input['allowlist'] ) ? preg_split( '/\R/', (string) $input['allowlist'] ) : array();
		foreach ( $lines as $line ) {
			$ip = LALIM_Limiter::normalize_ip( trim( $line ) );
			if ( $ip ) {
				$valid[ $ip ] = $ip;
			}
		}
		$out['allowlist'] = implode( "\n", $valid );

		return $out;
	}
}
