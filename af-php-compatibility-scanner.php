<?php
/**
 * Plugin Name:       AF PHP Compatibility Scanner
 * Plugin URI:        https://applyfilters.com/
 * Description:       Check your plugins and themes before a PHP upgrade. Scans for code that breaks or is deprecated on PHP 8.1 to 8.6, without hanging your site.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.2
 * Author:            ApplyFilters
 * Author URI:        https://applyfilters.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       af-php-compatibility-scanner
 *
 * @package AF_PHP_Compatibility_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AFPCS_VERSION', '0.1.0' );
define( 'AFPCS_DIR', __DIR__ );
define( 'AFPCS_FILE', __FILE__ );

require_once AFPCS_DIR . '/includes/class-afpcs-rules.php';
require_once AFPCS_DIR . '/includes/class-afpcs-file-scanner.php';
require_once AFPCS_DIR . '/includes/class-afpcs-file-collector.php';
require_once AFPCS_DIR . '/includes/class-afpcs-scan-runner.php';
require_once AFPCS_DIR . '/includes/class-afpcs-report.php';
require_once AFPCS_DIR . '/includes/class-afpcs-option-store.php';
require_once AFPCS_DIR . '/includes/class-afpcs-components.php';
require_once AFPCS_DIR . '/includes/class-afpcs-service.php';
require_once AFPCS_DIR . '/includes/class-afpcs-abilities.php';
require_once AFPCS_DIR . '/includes/class-afpcs-background.php';

// Abilities for AI agents and the REST API (WordPress 6.9 and newer only).
AFPCS_Abilities::register();

// Scans carry on with WP-Cron after the admin screen is closed.
AFPCS_Background::register();
register_deactivation_hook( __FILE__, array( 'AFPCS_Background', 'unschedule' ) );

if ( is_admin() ) {
	require_once AFPCS_DIR . '/includes/class-afpcs-admin.php';
	( new AFPCS_Admin() )->register();
}

/**
 * Build the scan runner with WordPress storage.
 *
 * @return AFPCS_Scan_Runner
 */
function afpcs_runner() {
	static $runner = null;
	if ( null === $runner ) {
		$rules  = afpcs_rules();
		$runner = new AFPCS_Scan_Runner(
			new AFPCS_Option_Store(),
			new AFPCS_File_Scanner( $rules->all() ),
			new AFPCS_File_Collector(),
			$rules->version()
		);
	}
	return $runner;
}

/**
 * Rules lookup.
 *
 * @return AFPCS_Rules
 */
function afpcs_rules() {
	static $rules = null;
	if ( null === $rules ) {
		$rules = new AFPCS_Rules();
	}
	return $rules;
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once AFPCS_DIR . '/includes/class-afpcs-cli.php';
	WP_CLI::add_command( 'af-php-scan', 'AFPCS_CLI' );
}
