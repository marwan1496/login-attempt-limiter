<?php
/**
 * Admin UI.
 *
 * @package Login_Attempt_Limiter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page, lockout list, privacy text.
 */
class LALIM_Admin {

	const SLUG = 'login-attempt-limiter';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'privacy_content' ) );
		add_action( 'admin_post_lalim_unlock', array( $this, 'handle_unlock' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LALIM_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Page URL.
	 *
	 * @param array $args Extra args.
	 * @return string
	 */
	private function page_url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'options-general.php?page=' . self::SLUG ) );
	}

	/**
	 * Settings link.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( $this->page_url() ) . '">' . esc_html__( 'Settings', 'login-attempt-limiter' ) . '</a>' );
		return $links;
	}

	/**
	 * Menu entry.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_options_page(
			__( 'Login Limiter', 'login-attempt-limiter' ),
			__( 'Login Limiter', 'login-attempt-limiter' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register option.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'lalim_settings_group',
			LALIM_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'LALIM_Settings', 'sanitize' ),
				'default'           => LALIM_Settings::defaults(),
			)
		);
	}

	/**
	 * Stylesheet.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public function assets( $hook ) {
		if ( 'settings_page_' . self::SLUG === $hook ) {
			wp_enqueue_style( 'lalim-admin', LALIM_URL . 'assets/css/admin.css', array(), LALIM_VERSION );
		}
	}

	/**
	 * Suggested privacy policy text.
	 *
	 * @return void
	 */
	public function privacy_content() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				__( 'Login Attempt Limiter', 'login-attempt-limiter' ),
				wp_kses_post( '<p class="privacy-policy-tutorial">' . __( 'This plugin stores the IP address of visitors who fail to log in, together with the number and time of the attempts. Entries are deleted automatically after the configured time window or lockout has expired. Attempted usernames and passwords are never stored.', 'login-attempt-limiter' ) . '</p>' )
			);
		}
	}

	/**
	 * Unlock one IP or all.
	 *
	 * @return void
	 */
	public function handle_unlock() {
		check_admin_referer( 'lalim_unlock' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'login-attempt-limiter' ), 403 );
		}
		$ip = isset( $_POST['ip'] ) ? sanitize_text_field( wp_unslash( $_POST['ip'] ) ) : '';
		if ( 'all' === $ip ) {
			LALIM_Database::reset_all_locks();
		} else {
			$ip = LALIM_Limiter::normalize_ip( $ip );
			if ( $ip ) {
				LALIM_Database::reset( $ip );
			}
		}
		wp_safe_redirect( $this->page_url( array( 'lalim_unlocked' => 1 ) ) );
		exit;
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s      = LALIM_Settings::all();
		$stats  = LALIM_Database::stats();
		$locked = LALIM_Database::locked();
		$name   = LALIM_Settings::OPTION;
		$my_ip  = LALIM_Limiter::client_ip();
		// Display-only flag after redirect.
		$unlocked = isset( $_GET['lalim_unlocked'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap lalim-wrap">
			<h1><?php esc_html_e( 'Login Limiter', 'login-attempt-limiter' ); ?></h1>
			<?php settings_errors(); ?>
			<?php if ( $unlocked ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Lockout cleared.', 'login-attempt-limiter' ); ?></p></div>
			<?php endif; ?>

			<div class="lalim-stats">
				<div class="lalim-stat <?php echo $stats['locked_now'] ? 'is-alert' : ''; ?>">
					<span class="lalim-num"><?php echo esc_html( number_format_i18n( $stats['locked_now'] ) ); ?></span>
					<span class="lalim-label"><?php esc_html_e( 'IPs locked now', 'login-attempt-limiter' ); ?></span>
				</div>
				<div class="lalim-stat">
					<span class="lalim-num"><?php echo esc_html( number_format_i18n( $stats['lockouts_24h'] ) ); ?></span>
					<span class="lalim-label"><?php esc_html_e( 'Lockouts, last 24 hours', 'login-attempt-limiter' ); ?></span>
				</div>
				<div class="lalim-stat">
					<span class="lalim-num"><?php echo esc_html( number_format_i18n( $stats['failed_24h'] ) ); ?></span>
					<span class="lalim-label"><?php esc_html_e( 'Failed attempts, last 24 hours', 'login-attempt-limiter' ); ?></span>
				</div>
			</div>

			<div class="lalim-card">
				<h2><?php esc_html_e( 'Locked IP addresses', 'login-attempt-limiter' ); ?></h2>
				<?php if ( ! $locked ) : ?>
					<p class="lalim-empty"><?php esc_html_e( 'No IP addresses are locked right now.', 'login-attempt-limiter' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead><tr>
							<th scope="col"><?php esc_html_e( 'IP address', 'login-attempt-limiter' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Failed attempts', 'login-attempt-limiter' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Unlocks in', 'login-attempt-limiter' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'login-attempt-limiter' ); ?></span></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $locked as $row ) : ?>
							<tr>
								<td><code><?php echo esc_html( $row->ip ); ?></code></td>
								<td><?php echo esc_html( number_format_i18n( (int) $row->attempts ) ); ?></td>
								<td><?php echo esc_html( human_time_diff( time(), (int) $row->locked_until ) ); ?></td>
								<td class="lalim-actions"><?php $this->unlock_form( $row->ip, __( 'Unlock', 'login-attempt-limiter' ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p><?php $this->unlock_form( 'all', __( 'Unlock all', 'login-attempt-limiter' ), 'button-link-delete' ); ?></p>
				<?php endif; ?>
			</div>

			<form method="post" action="options.php" class="lalim-card">
				<?php settings_fields( 'lalim_settings_group' ); ?>
				<h2><?php esc_html_e( 'Rules', 'login-attempt-limiter' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="lalim-max"><?php esc_html_e( 'Allowed failed attempts', 'login-attempt-limiter' ); ?></label></th>
						<td><input type="number" id="lalim-max" class="small-text" min="1" max="100" name="<?php echo esc_attr( $name ); ?>[max_attempts]" value="<?php echo esc_attr( (string) $s['max_attempts'] ); ?>">
						<p class="description"><?php esc_html_e( 'The IP is locked once it reaches this many failed logins.', 'login-attempt-limiter' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="lalim-window"><?php esc_html_e( 'Counting window (minutes)', 'login-attempt-limiter' ); ?></label></th>
						<td><input type="number" id="lalim-window" class="small-text" min="1" max="10080" name="<?php echo esc_attr( $name ); ?>[window_minutes]" value="<?php echo esc_attr( (string) $s['window_minutes'] ); ?>">
						<p class="description"><?php esc_html_e( 'Failures older than this are forgotten.', 'login-attempt-limiter' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="lalim-lock"><?php esc_html_e( 'Lockout length (minutes)', 'login-attempt-limiter' ); ?></label></th>
						<td><input type="number" id="lalim-lock" class="small-text" min="1" max="43200" name="<?php echo esc_attr( $name ); ?>[lockout_minutes]" value="<?php echo esc_attr( (string) $s['lockout_minutes'] ); ?>"></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Visitor IP', 'login-attempt-limiter' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="lalim-source"><?php esc_html_e( 'Detect IP from', 'login-attempt-limiter' ); ?></label></th>
						<td>
							<select id="lalim-source" name="<?php echo esc_attr( $name ); ?>[ip_source]">
								<?php foreach ( LALIM_Settings::ip_sources() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['ip_source'], $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: IP address. */
										__( 'Your current IP as detected: %s. Only change the source if your site sits behind a proxy you control; headers can be forged otherwise.', 'login-attempt-limiter' ),
										'' !== $my_ip ? $my_ip : __( 'unknown', 'login-attempt-limiter' )
									)
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="lalim-allow"><?php esc_html_e( 'Never block these IPs', 'login-attempt-limiter' ); ?></label></th>
						<td>
							<textarea id="lalim-allow" class="large-text code" rows="4" name="<?php echo esc_attr( $name ); ?>[allowlist]"><?php echo esc_textarea( $s['allowlist'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One IPv4 or IPv6 address per line. Add your own IP to make sure you can never lock yourself out.', 'login-attempt-limiter' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Small POST form for unlocking.
	 *
	 * @param string $ip    IP or "all".
	 * @param string $label Button text.
	 * @param string $btn_class Button class.
	 * @return void
	 */
	private function unlock_form( $ip, $label, $btn_class = 'button button-small' ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="lalim_unlock">
			<input type="hidden" name="ip" value="<?php echo esc_attr( $ip ); ?>">
			<?php wp_nonce_field( 'lalim_unlock' ); ?>
			<button type="submit" class="<?php echo esc_attr( $btn_class ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}
}
