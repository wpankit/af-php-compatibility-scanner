<?php
/**
 * Abilities: let AI agents (through the MCP adapter) and the REST API run a
 * PHP compatibility scan and read its results.
 *
 * Uses the Abilities API in WordPress 6.9 and newer. On older WordPress the
 * hooks never fire, so nothing is registered and nothing changes.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ability registration and callbacks.
 */
class AFPCS_Abilities {

	const CATEGORY = 'php-compatibility';
	const NS       = 'applyfilters-php-upgrade-readiness';

	/**
	 * Most places listed for one problem in get-results, to keep answers small.
	 */
	const MAX_PLACES = 25;

	/**
	 * Hook in.
	 */
	public static function register() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Register the category.
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'PHP Compatibility', 'applyfilters-php-upgrade-readiness' ),
				'description' => __( 'Check plugins and themes for code that breaks or is deprecated on newer PHP versions.', 'applyfilters-php-upgrade-readiness' ),
			)
		);
	}

	/**
	 * Register the abilities.
	 */
	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$targets  = afpcs_rules()->targets();
		$progress = self::progress_schema();

		wp_register_ability(
			self::NS . '/get-results',
			array(
				'label'               => __( 'Get PHP compatibility results', 'applyfilters-php-upgrade-readiness' ),
				'description'         => __( 'Returns the results of the last PHP compatibility scan of this site, checked against one PHP version: for each plugin and theme, how many places may break (removed code), how many are deprecated (warnings) and how many are low risk (guarded). Give "id" to also get every problem in one plugin or theme, with file, line, code and how to fix it. Results are only as fresh as the last scan: if "stale" is true or nothing was scanned yet, run start-scan and continue-scan first. A static scan cannot see problems that only appear while code runs, so advise testing on staging before switching PHP.', 'applyfilters-php-upgrade-readiness' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'target' => array(
							'type'        => 'string',
							'enum'        => $targets,
							'description' => __( 'PHP version to check against. Default: the version last chosen on the scanner screen, or the newest.', 'applyfilters-php-upgrade-readiness' ),
						),
						'id'     => array(
							'type'        => 'string',
							'description' => __( 'Optional plugin or theme id from the "items" list, such as "plugin-woocommerce", to get its full list of problems.', 'applyfilters-php-upgrade-readiness' ),
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'target'      => array( 'type' => 'string' ),
						'site_php'    => array( 'type' => 'string' ),
						'stale'       => array(
							'type'        => 'boolean',
							'description' => 'True when the results came from an older version of the scanner rules.',
						),
						'progress'    => $progress,
						'items'       => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'            => array( 'type' => 'string' ),
									'type'          => array( 'type' => 'string' ),
									'name'          => array( 'type' => 'string' ),
									'version'       => array( 'type' => 'string' ),
									'verdict'       => array(
										'type' => 'string',
										'enum' => array( 'may_break', 'warnings', 'clean', 'not_finished' ),
									),
									'may_break'     => array( 'type' => 'integer' ),
									'warnings'      => array( 'type' => 'integer' ),
									'low_risk'      => array( 'type' => 'integer' ),
									'files_scanned' => array( 'type' => 'integer' ),
									'files_total'   => array( 'type' => 'integer' ),
									'files_skipped' => array( 'type' => 'integer' ),
								),
							),
						),
						'details'     => array(
							'type'        => array( 'object', 'null' ),
							'description' => 'Problems of the item given in "id", most serious first.',
						),
						'explanation' => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'get_results' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'       => true,
					'show_in_rest' => true,
				),
			)
		);

		wp_register_ability(
			self::NS . '/start-scan',
			array(
				'label'               => __( 'Start a PHP compatibility scan', 'applyfilters-php-upgrade-readiness' ),
				'description'         => __( 'Starts a new PHP compatibility scan of this site\'s plugins and themes. The scan only reads files; it never runs or changes them. It replaces the results of any earlier scan. The scan is done in short steps: after this, call continue-scan repeatedly until "status" is "done", then call get-results. By default only active plugins and the active theme are scanned.', 'applyfilters-php-upgrade-readiness' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'scope' => array(
							'type'        => 'string',
							'enum'        => array( 'active', 'all' ),
							'description' => __( 'What to scan when "ids" is not given: "active" (default) or "all" installed plugins and themes.', 'applyfilters-php-upgrade-readiness' ),
						),
						'ids'   => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'Optional ids of the plugins and themes to scan, such as "plugin-woocommerce" or "theme-twentytwentyfive". The id is "plugin-" or "theme-" followed by the folder name.', 'applyfilters-php-upgrade-readiness' ),
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => $progress,
				'execute_callback'    => array( __CLASS__, 'start_scan' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => true, // Replaces the previous scan results.
						'idempotent'  => false,
					),
					'public'       => true,
					'show_in_rest' => true,
				),
			)
		);

		wp_register_ability(
			self::NS . '/continue-scan',
			array(
				'label'               => __( 'Continue the PHP compatibility scan', 'applyfilters-php-upgrade-readiness' ),
				'description'         => __( 'Scans for a few more seconds and returns progress. Call it again while "status" is "running". When "status" is "done", call get-results. A scan stopped on the scanner screen is continued from where it stopped.', 'applyfilters-php-upgrade-readiness' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => $progress,
				'execute_callback'    => array( __CLASS__, 'continue_scan' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'public'       => true,
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * Only admins may scan or read results, the same as the scanner screen.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Execute: get-results.
	 *
	 * @param array|null $input Input.
	 * @return array|WP_Error
	 */
	public static function get_results( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$target  = AFPCS_Service::target( isset( $input['target'] ) ? $input['target'] : '' );
		$summary = AFPCS_Service::summary( $target );

		$items = array();
		foreach ( $summary['rows'] as $row ) {
			if ( $row['errors'] ) {
				$verdict = 'may_break';
			} elseif ( ! $row['complete'] ) {
				$verdict = 'not_finished';
			} elseif ( $row['warnings'] ) {
				$verdict = 'warnings';
			} else {
				$verdict = 'clean';
			}
			$items[] = array(
				'id'            => $row['id'],
				'type'          => $row['type'],
				'name'          => $row['name'],
				'version'       => $row['version'],
				'verdict'       => $verdict,
				'may_break'     => (int) $row['errors'],
				'warnings'      => (int) $row['warnings'],
				'low_risk'      => (int) $row['guarded'],
				'files_scanned' => (int) $row['files_scanned'],
				'files_total'   => (int) $row['files_total'],
				'files_skipped' => (int) $row['skipped'],
			);
		}

		$details = null;
		if ( ! empty( $input['id'] ) ) {
			$id     = sanitize_key( $input['id'] );
			$result = afpcs_runner()->result( $id );
			if ( ! $result ) {
				return new WP_Error( 'afpcs_no_result', __( 'No scan result for this id. Check the id in "items", or run a new scan that includes it.', 'applyfilters-php-upgrade-readiness' ) );
			}
			$report = new AFPCS_Report( afpcs_rules() );
			$groups = array();
			foreach ( $report->groups( $result, $target ) as $group ) {
				$total  = count( $group['items'] );
				$places = array();
				foreach ( array_slice( $group['items'], 0, self::MAX_PLACES ) as $place ) {
					$places[] = $place['file'] . ':' . $place['line'] . '  ' . $place['code'];
				}
				$groups[] = array(
					'level'        => $group['guarded'] ? 'low_risk' : ( 'error' === $group['severity'] ? 'may_break' : 'warning' ),
					'problem'      => $group['title'],
					'since'        => ( 'removed' === $group['kind'] ? 'Removed in PHP ' : 'Deprecated in PHP ' ) . $group['since'],
					'fix'          => $group['fix'],
					'places_count' => $total,
					'places'       => $places,
				);
			}
			$details = array(
				'id'            => $id,
				'name'          => $result['name'],
				'problems'      => $groups,
				'skipped_files' => $result['skipped'],
				'truncated'     => ! empty( $result['truncated'] ),
			);
		}

		return array(
			'target'      => $target,
			'site_php'    => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
			'stale'       => (bool) $summary['stale'],
			'progress'    => self::progress_out( $summary['progress'] ),
			'items'       => $items,
			'details'     => $details,
			'explanation' => 'may_break: calls something this PHP version removed; PHP stops with a fatal error if that code runs, which can be rare. warnings: deprecated, still works. low_risk: removed or deprecated, but the code checks first or only runs it on older PHP. Static scan only: test on staging before switching.',
		);
	}

	/**
	 * Execute: start-scan.
	 *
	 * @param array|null $input Input.
	 * @return array|WP_Error
	 */
	public static function start_scan( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$ids   = isset( $input['ids'] ) && is_array( $input['ids'] ) ? array_map( 'sanitize_key', $input['ids'] ) : array();
		$scope = isset( $input['scope'] ) && 'all' === $input['scope'] ? 'all' : 'active';

		$progress = AFPCS_Service::start( $ids, $scope );
		if ( is_wp_error( $progress ) ) {
			return $progress;
		}
		return self::progress_out( $progress );
	}

	/**
	 * Execute: continue-scan.
	 *
	 * @return array
	 */
	public static function continue_scan() {
		$progress = afpcs_runner()->progress();
		if ( 'stopped' === $progress['status'] ) {
			AFPCS_Service::resume();
		}
		return self::progress_out( AFPCS_Service::step() );
	}

	/**
	 * Progress in the shape the abilities return.
	 *
	 * @param array $progress Runner progress.
	 * @return array
	 */
	private static function progress_out( array $progress ) {
		$next = array(
			'none'    => 'No scan yet. Call start-scan.',
			'running' => 'Call continue-scan again.',
			'stopped' => 'The scan was stopped. Call continue-scan to go on.',
			'done'    => 'Scan finished. Call get-results.',
		);
		return array(
			'status'        => $progress['status'],
			'items_done'    => (int) $progress['done'],
			'items_total'   => (int) $progress['total'],
			'current_item'  => (string) $progress['current'],
			'current_file'  => (int) $progress['file'],
			'current_files' => (int) $progress['files_total'],
			'next'          => isset( $next[ $progress['status'] ] ) ? $next[ $progress['status'] ] : '',
		);
	}

	/**
	 * JSON schema of progress_out().
	 *
	 * @return array
	 */
	private static function progress_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'status'        => array(
					'type' => 'string',
					'enum' => array( 'none', 'running', 'stopped', 'done' ),
				),
				'items_done'    => array( 'type' => 'integer' ),
				'items_total'   => array( 'type' => 'integer' ),
				'current_item'  => array( 'type' => 'string' ),
				'current_file'  => array( 'type' => 'integer' ),
				'current_files' => array( 'type' => 'integer' ),
				'next'          => array( 'type' => 'string' ),
			),
		);
	}
}
