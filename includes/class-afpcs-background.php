<?php
/**
 * Keeps a scan going with WP-Cron after the admin screen is closed.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Background scanning.
 *
 * Each cron run scans in short steps for up to about 20 seconds, then books
 * the next run. On sites with normal WP-Cron the next run is started at once
 * with a loopback request; with DISABLE_WP_CRON the server's own cron picks it up.
 * When the admin screen is open, its requests and the cron runs share the work:
 * only one of them scans at a time.
 */
class AFPCS_Background {

	/**
	 * Cron hook.
	 */
	const HOOK = 'afpcs_background_scan';

	/**
	 * Seconds one cron run may scan by default.
	 */
	const RUN_SECONDS = 20;

	/**
	 * Hook into WordPress.
	 */
	public static function register() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Whether scans carry on in the background.
	 *
	 * @return bool
	 */
	public static function enabled() {
		/**
		 * Turn background scanning off. Scans then run only while the admin screen is open.
		 *
		 * @param bool $enabled Default true.
		 */
		// Not the cron hook's name: that would call run() from here, forever.
		return (bool) apply_filters( 'afpcs_background_enabled', true );
	}

	/**
	 * Book a cron run, and start it now if WP-Cron allows.
	 */
	public static function schedule() {
		if ( ! self::enabled() ) {
			return;
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}
		if ( ! defined( 'DOING_CRON' ) && ! self::cron_disabled() ) {
			spawn_cron();
		}
	}

	/**
	 * Remove any booked run.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Cron callback: scan for a while, then book the next run if work is left.
	 */
	public static function run() {
		if ( ! self::enabled() || 'running' !== afpcs_runner()->progress()['status'] ) {
			return;
		}

		/**
		 * Seconds one background run may scan.
		 *
		 * @param float $seconds Default 20.
		 */
		$seconds = (float) apply_filters( 'afpcs_background_seconds', self::RUN_SECONDS );
		$limit   = (int) ini_get( 'max_execution_time' );
		if ( $limit > 0 ) {
			$seconds = min( $seconds, max( 1, (int) floor( $limit / 2 ) ) );
		}
		$deadline = microtime( true ) + max( 1, $seconds );

		do {
			$progress = AFPCS_Service::step();
			if ( ! empty( $progress['waiting'] ) ) {
				// The admin screen is scanning right now. Let it, and check back later.
				break;
			}
		} while ( 'running' === $progress['status'] && microtime( true ) < $deadline );

		if ( 'running' !== afpcs_runner()->progress()['status'] ) {
			self::unschedule(); // Finished or stopped: drop any run booked meanwhile.
			return;
		}

		wp_schedule_single_event( time(), self::HOOK );
		if ( ! self::cron_disabled() ) {
			// wp-cron.php frees its lock at the end of the request, so start the next run after that.
			add_action( 'shutdown', array( __CLASS__, 'next_run' ) );
		}
	}

	/**
	 * Start the next cron run with a loopback request, the same way WordPress does.
	 */
	public static function next_run() {
		if ( get_transient( 'doing_cron' ) ) {
			return; // Another cron request is running; it will pick the run up.
		}

		$doing_wp_cron = sprintf( '%.22F', microtime( true ) );
		set_transient( 'doing_cron', $doing_wp_cron );

		/** This filter is documented in wp-includes/cron.php */
		$request = apply_filters(
			'cron_request', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook, applied the same way spawn_cron() does.
			array(
				'url'  => add_query_arg( 'doing_wp_cron', $doing_wp_cron, site_url( 'wp-cron.php' ) ),
				'key'  => $doing_wp_cron,
				'args' => array(
					'timeout'   => 0.01,
					'blocking'  => false,
					/** This filter is documented in wp-includes/class-wp-http-streams.php */
					'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
				),
			),
			$doing_wp_cron
		);

		wp_remote_post( $request['url'], $request['args'] );
	}

	/**
	 * Whether page loads never start WP-Cron (a server cron runs it instead).
	 *
	 * @return bool
	 */
	private static function cron_disabled() {
		return defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
	}
}
