<?php
/**
 * Shared scan actions, used by the admin screen and by the abilities.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scan service.
 */
class AFPCS_Service {

	/**
	 * Seconds one scan step may work by default.
	 */
	const STEP_SECONDS = 5;

	/**
	 * Saved PHP version to check against. Default: the newest one.
	 *
	 * @return string
	 */
	public static function saved_target() {
		$targets = afpcs_rules()->targets();
		$saved   = (string) get_option( 'afpcs_target', '' );
		return in_array( $saved, $targets, true ) ? $saved : (string) end( $targets );
	}

	/**
	 * A valid PHP version from user input, or the saved one.
	 *
	 * @param mixed $target Requested version.
	 * @return string
	 */
	public static function target( $target ) {
		$target = is_string( $target ) ? trim( $target ) : '';
		return in_array( $target, afpcs_rules()->targets(), true ) ? $target : self::saved_target();
	}

	/**
	 * Start a scan.
	 *
	 * @param string[] $ids   Component ids. Empty: use $scope.
	 * @param string   $scope "active" or "all", used when $ids is empty.
	 * @return array|WP_Error Progress, or an error when nothing matches.
	 */
	public static function start( array $ids, $scope = 'active' ) {
		$all    = AFPCS_Components::all();
		$chosen = array();

		foreach ( $all as $component ) {
			if ( $ids ) {
				if ( in_array( $component['id'], $ids, true ) ) {
					$chosen[] = $component;
				}
			} elseif ( 'all' === $scope || ! empty( $component['active'] ) ) {
				$chosen[] = $component;
			}
		}

		if ( ! $chosen ) {
			return new WP_Error( 'afpcs_nothing_to_scan', __( 'Choose at least one plugin or theme.', 'applyfilters-php-upgrade-readiness' ) );
		}

		delete_transient( 'afpcs_lock' );
		$progress = afpcs_runner()->start( $chosen );
		AFPCS_Background::schedule();
		return $progress;
	}

	/**
	 * Continue a stopped scan, also in the background.
	 */
	public static function resume() {
		afpcs_runner()->resume();
		AFPCS_Background::schedule();
	}

	/**
	 * Stop the scan and keep what was found.
	 */
	public static function stop() {
		afpcs_runner()->stop();
		AFPCS_Background::unschedule();
	}

	/**
	 * Delete the scan and its results.
	 */
	public static function clear() {
		afpcs_runner()->clear();
		AFPCS_Background::unschedule();
		delete_transient( 'afpcs_lock' );
	}

	/**
	 * Do one short piece of scanning. Only one request scans at a time.
	 *
	 * @return array Progress. "waiting" is true when another request was scanning.
	 */
	public static function step() {
		if ( get_transient( 'afpcs_lock' ) ) {
			$progress            = afpcs_runner()->progress();
			$progress['waiting'] = true;
			return $progress;
		}
		set_transient( 'afpcs_lock', 1, 60 );

		wp_raise_memory_limit( 'admin' );

		/**
		 * Seconds one scan request may work. Lower it on hosts with short timeouts.
		 *
		 * @param float $seconds Seconds. Default 5.
		 */
		$budget = (float) apply_filters( 'afpcs_step_seconds', self::STEP_SECONDS );
		$budget = max( 0.1, $budget );
		$limit  = (int) ini_get( 'max_execution_time' );
		if ( $limit > 0 ) {
			// Leave most of the server's time limit free for saving and answering.
			$budget = min( $budget, max( 1, (int) floor( $limit / 3 ) ) );
		}

		try {
			$progress = afpcs_runner()->step( $budget );
		} finally {
			delete_transient( 'afpcs_lock' );
		}

		return $progress;
	}

	/**
	 * Progress plus one summary row for each scanned plugin or theme.
	 *
	 * Rows are left out while the scan is running, to keep those requests light.
	 *
	 * @param string $target PHP version.
	 * @return array { target, progress, rows, stale }
	 */
	public static function summary( $target ) {
		$runner   = afpcs_runner();
		$progress = $runner->progress();
		$rows     = array();
		$stale    = false;

		if ( 'running' !== $progress['status'] ) {
			$report = new AFPCS_Report( afpcs_rules() );
			foreach ( $progress['components'] as $component ) {
				$result = $runner->result( $component['id'] );
				if ( ! $result ) {
					continue;
				}
				// Made by an older version of the scanner: the rules have changed since.
				if ( ! isset( $result['rules_version'] ) || afpcs_rules()->version() !== $result['rules_version'] ) {
					$stale = true;
				}
				$rows[] = array_merge(
					array(
						'id'            => $result['id'],
						'type'          => $result['type'],
						'name'          => $result['name'],
						'version'       => $result['version'],
						'complete'      => ! empty( $result['complete'] ),
						'files_scanned' => (int) $result['files_scanned'],
						'files_total'   => (int) $result['files_total'],
						'skipped'       => count( $result['skipped'] ),
						'truncated'     => ! empty( $result['truncated'] ),
					),
					$report->counts( $result, $target )
				);
			}
		}

		return array(
			'target'   => $target,
			'progress' => $progress,
			'rows'     => $rows,
			'stale'    => $stale,
		);
	}
}
