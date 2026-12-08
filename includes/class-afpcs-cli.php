<?php
/**
 * WP-CLI command.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Check plugins and themes for PHP compatibility.
 */
class AFPCS_CLI {

	/**
	 * Scan plugins and themes and print a summary.
	 *
	 * ## OPTIONS
	 *
	 * [--target=<version>]
	 * : PHP version to check against. Default: the newest one in the rules.
	 *
	 * [--all]
	 * : Scan inactive plugins and themes too.
	 *
	 * [--details]
	 * : Print every finding with its file and line.
	 *
	 * ## EXAMPLES
	 *
	 *     wp af-php-scan run --target=8.4
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function run( $args, $assoc_args ) {
		$rules   = afpcs_rules();
		$targets = $rules->targets();
		$target  = isset( $assoc_args['target'] ) ? (string) $assoc_args['target'] : end( $targets );

		if ( ! in_array( $target, $targets, true ) ) {
			WP_CLI::error( 'Unknown PHP version. Choose one of: ' . implode( ', ', $targets ) );
		}

		$components = empty( $assoc_args['all'] ) ? AFPCS_Components::active() : AFPCS_Components::all();
		$runner     = afpcs_runner();
		$runner->start( $components );

		do {
			$progress = $runner->step( 10 );
		} while ( 'running' === $progress['status'] );

		$rows = array();
		foreach ( $components as $component ) {
			$result = $runner->result( $component['id'] );
			if ( ! $result ) {
				continue;
			}

			$errors   = 0;
			$warnings = 0;
			$guarded  = 0;
			foreach ( $result['findings'] as $finding ) {
				$severity = $rules->severity( $finding['rule'], $target );
				if ( '' === $severity ) {
					continue;
				}
				if ( $finding['guarded'] ) {
					++$guarded;
				} elseif ( 'error' === $severity ) {
					++$errors;
				} else {
					++$warnings;
				}

				if ( ! empty( $assoc_args['details'] ) ) {
					$info = $rules->describe( $finding['rule'], $finding['name'] );
					WP_CLI::line(
						sprintf(
							'[%s%s] %s: %s:%d  %s (%s in PHP %s). %s',
							$severity,
							$finding['guarded'] ? ', guarded' : '',
							$component['name'],
							$finding['file'],
							$finding['line'],
							$info['title'],
							$info['kind'],
							$info['since'],
							$info['fix']
						)
					);
				}
			}

			$rows[] = array(
				'name'     => $component['name'],
				'type'     => $component['type'],
				'files'    => $result['files_scanned'],
				'errors'   => $errors,
				'warnings' => $warnings,
				'guarded'  => $guarded,
				'skipped'  => count( $result['skipped'] ),
			);
		}

		WP_CLI\Utils\format_items( 'table', $rows, array( 'name', 'type', 'files', 'errors', 'warnings', 'guarded', 'skipped' ) );
		WP_CLI::success( 'Checked against PHP ' . $target . '.' );
	}
}
