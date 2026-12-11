<?php
/**
 * Plugin Name:       Login Attempt Limiter
 * Plugin URI:        https://github.com/marwan1496/login-attempt-limiter
 * Description:       Temporarily block an IP address after too many failed login attempts.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Marwan Shokry
 * Author URI:        https://github.com/marwan1496
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       login-attempt-limiter
 *
 * @package Login_Attempt_Limiter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LALIM_VERSION', '1.0.0' );
define( 'LALIM_FILE', __FILE__ );
define( 'LALIM_DIR', plugin_dir_path( __FILE__ ) );
define( 'LALIM_URL', plugin_dir_url( __FILE__ ) );

require_once LALIM_DIR . 'includes/class-lalim-settings.php';
require_once LALIM_DIR . 'includes/class-lalim-database.php';
require_once LALIM_DIR . 'includes/class-lalim-limiter.php';
require_once LALIM_DIR . 'includes/class-lalim-admin.php';

register_activation_hook( __FILE__, array( 'LALIM_Database', 'install' ) );
register_deactivation_hook( __FILE__, array( 'LALIM_Database', 'unschedule' ) );

/**
 * Boots the plugin.
 *
 * @return void
 */
function lalim_run() {
	LALIM_Database::maybe_upgrade();
	( new LALIM_Limiter() )->init();
	if ( is_admin() ) {
		( new LALIM_Admin() )->init();
	}
}
add_action( 'plugins_loaded', 'lalim_run' );
