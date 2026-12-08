<?php
/**
 * Runs a scan in small, time-boxed steps.
 *
 * One step scans files until its time budget is used, saves its place and
 * returns. The browser (or WP-CLI) calls step() again until the scan is done.
 * So a scan can never hang a request, can be stopped at any time, and keeps
 * every result it has already found.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scan runner. Storage is passed in, so this class needs no WordPress.
 *
 * The store is any object with get( $key, $default ), set( $key, $value )
 * and delete( $key ).
 */
class AFPCS_Scan_Runner {

	/**
	 * Keep at most this many findings for one plugin or theme.
	 */
	const MAX_FINDINGS_PER_COMPONENT = 2000;

	/**
	 * File paths per stored chunk, so no single database row gets large.
	 */
	const CHUNK_SIZE = 1000;

	/**
	 * Store.
	 *
	 * @var object
	 */
	private $store;

	/**
	 * File scanner.
	 *
	 * @var AFPCS_File_Scanner
	 */
	private $scanner;

	/**
	 * File collector.
	 *
	 * @var AFPCS_File_Collector
	 */
	private $collector;

	/**
	 * Rules data version.
	 *
	 * @var string
	 */
	private $rules_version;

	/**
	 * Constructor.
	 *
	 * @param object               $store         Store with get, set and delete.
	 * @param AFPCS_File_Scanner   $scanner       File scanner.
	 * @param AFPCS_File_Collector $collector     File collector.
	 * @param string               $rules_version Rules data version.
	 */
	public function __construct( $store, AFPCS_File_Scanner $scanner, AFPCS_File_Collector $collector, $rules_version ) {
		$this->store         = $store;
		$this->scanner       = $scanner;
		$this->collector     = $collector;
		$this->rules_version = (string) $rules_version;
	}

	/**
	 * Start a new scan. Replaces any scan in progress.
	 *
	 * @param array $components List of array( id, type, name, version, path ).
	 *                          "path" is a folder or a single PHP file.
	 * @return array Progress, as returned by progress().
	 */
	public function start( array $components ) {
		$this->clear();

		$list = array();
		foreach ( $components as $component ) {
			if ( empty( $component['id'] ) || empty( $component['path'] ) ) {
				continue;
			}
			$list[] = array(
				'id'      => (string) $component['id'],
				'type'    => isset( $component['type'] ) ? (string) $component['type'] : 'plugin',
				'name'    => isset( $component['name'] ) ? (string) $component['name'] : (string) $component['id'],
				'version' => isset( $component['version'] ) ? (string) $component['version'] : '',
				'path'    => (string) $component['path'],
				'status'  => 'waiting', // waiting, scanning, done.
			);
		}

		$run = uniqid( '', true );
		$this->store->set(
			'control',
			array(
				'run'  => $run,
				'stop' => false,
			)
		);
		$this->store->set(
			'job',
			array(
				'run'           => $run,
				'status'        => $list ? 'running' : 'done', // running, stopped, done.
				'components'    => $list,
				'current'       => 0,
				'cursor'        => 0,
				'files_total'   => 0,
				'rules_version' => $this->rules_version,
			)
		);

		return $this->progress();
	}

	/**
	 * Do one step of work.
	 *
	 * @param float $budget Seconds this step may use. Checked between files.
	 * @return array Progress, as returned by progress().
	 */
	public function step( $budget = 8.0 ) {
		$job = $this->store->get( 'job', null );
		if ( ! is_array( $job ) || 'running' !== $job['status'] ) {
			return $this->progress();
		}

		$deadline = microtime( true ) + (float) $budget;
		$total    = count( $job['components'] );

		while ( $job['current'] < $total ) {
			$index     = $job['current'];
			$component = $job['components'][ $index ];

			// A scan left half-done by an older version has no listing state: list again.
			if ( 'waiting' !== $component['status'] && ! isset( $job['walk'] ) ) {
				$component['status'] = 'waiting';
			}

			// First visit: start listing the files of this plugin or theme.
			if ( 'waiting' === $component['status'] ) {
				$walk = $this->collector->begin( $component['path'] );

				$job['components'][ $index ]['status'] = 'listing';
				$job['walk']                           = $walk;
				$job['chunks']                         = 0;
				$job['cursor']                         = 0;
				$job['files_total']                    = 0;
				if ( '' !== $walk['single'] ) {
					$this->append_files( $job, array( $walk['single'] ) );
				}
				$component = $job['components'][ $index ];
			}

			// Listing, a few folders at a time, so a huge plugin cannot time out.
			if ( 'listing' === $component['status'] ) {
				while ( ! $job['walk']['done'] ) {
					$found = $this->collector->walk( $job['walk'], $deadline );
					$this->append_files( $job, $found );
					if ( microtime( true ) >= $deadline ) {
						break;
					}
				}

				if ( ! $job['walk']['done'] ) {
					$this->save_job( $job );
					break; // Out of time; carry on listing next step.
				}

				$job['components'][ $index ]['status'] = 'scanning';
				$job['cursor']                         = 0;
				if ( ! $this->save_job( $job ) ) {
					return $this->progress();
				}
				$this->store->set( 'result_' . $component['id'], $this->empty_result( $component, $job['files_total'], $job['walk']['truncated'] ) );
				if ( 'running' !== $job['status'] ) {
					break;
				}
			}

			$base   = $job['walk']['base'];
			$result = $this->store->get( 'result_' . $component['id'], null );
			if ( ! is_array( $result ) ) {
				$result = $this->empty_result( $component, $job['files_total'], $job['walk']['truncated'] );
			}

			$file_count  = (int) $job['files_total'];
			$out_of_time = false;
			$chunk_index = -1;
			$chunk       = array();

			while ( $job['cursor'] < $file_count ) {
				$wanted = (int) floor( $job['cursor'] / self::CHUNK_SIZE );
				if ( $wanted !== $chunk_index ) {
					$chunk       = $this->store->get( 'files_' . $wanted, array() );
					$chunk_index = $wanted;
				}
				$offset = $job['cursor'] % self::CHUNK_SIZE;
				if ( ! isset( $chunk[ $offset ] ) ) {
					++$job['cursor']; // Chunk lost: skip rather than loop forever.
					continue;
				}

				$relative = $chunk[ $offset ];
				$scan     = $this->scanner->scan_file( $base . '/' . $relative );
				$this->merge( $result, $relative, $scan );
				++$job['cursor'];

				if ( microtime( true ) >= $deadline ) {
					$out_of_time = true;
					break;
				}
			}

			if ( $job['cursor'] >= $file_count ) {
				// This plugin or theme is finished.
				$this->finish( $result );
				$chunks = $job;

				$job['components'][ $index ]['status'] = 'done';
				++$job['current'];
				$job['cursor']      = 0;
				$job['files_total'] = 0;
				$job['chunks']      = 0;
				unset( $job['walk'] );
				if ( ! $this->save_job( $job ) ) {
					return $this->progress(); // Replaced or deleted meanwhile: keep nothing.
				}
				$this->store->set( 'result_' . $component['id'], $result );
				$this->delete_chunks( $chunks );
			} else {
				// Save our place and what we have so far.
				if ( ! $this->save_job( $job ) ) {
					return $this->progress();
				}
				$this->store->set( 'result_' . $component['id'], $result );
			}

			if ( 'running' !== $job['status'] || $out_of_time || microtime( true ) >= $deadline ) {
				break;
			}
		}

		if ( 'running' === $job['status'] && $job['current'] >= $total ) {
			$job['status'] = 'done';
			$this->save_job( $job );
		}

		return $this->progress();
	}

	/**
	 * Stop the scan. Results found so far are kept.
	 *
	 * @return array Progress.
	 */
	public function stop() {
		$job = $this->store->get( 'job', null );
		if ( is_array( $job ) && 'running' === $job['status'] ) {
			// A step running in another request sees this at its next save.
			$this->store->set(
				'control',
				array(
					'run'  => $this->run_id( $job ),
					'stop' => true,
				)
			);
			$job['status'] = 'stopped';
			$this->store->set( 'job', $job );
		}
		return $this->progress();
	}

	/**
	 * Continue a stopped scan from where it left off.
	 *
	 * @return array Progress.
	 */
	public function resume() {
		$job = $this->store->get( 'job', null );
		if ( is_array( $job ) && 'stopped' === $job['status'] ) {
			$this->store->set(
				'control',
				array(
					'run'  => $this->run_id( $job ),
					'stop' => false,
				)
			);
			$job['status'] = 'running';
			$this->store->set( 'job', $job );
		}
		return $this->progress();
	}

	/**
	 * Id of the scan a job belongs to.
	 *
	 * @param array $job Job.
	 * @return string
	 */
	private function run_id( array $job ) {
		return isset( $job['run'] ) ? (string) $job['run'] : '';
	}

	/**
	 * Save the job, unless the scan was stopped, replaced or deleted meanwhile
	 * by another request (the admin screen, or a background run).
	 *
	 * @param array $job Job, by reference. Its status becomes "stopped" when a stop was asked for.
	 * @return bool False when the job belongs to a scan that no longer exists: nothing was saved.
	 */
	private function save_job( array &$job ) {
		$control = method_exists( $this->store, 'fresh' ) ? $this->store->fresh( 'control' ) : $this->store->get( 'control', null );
		if ( ! is_array( $control ) ) {
			if ( '' !== $this->run_id( $job ) ) {
				return false; // Deleted meanwhile.
			}
			// Started before scans had ids: nothing to compare with.
			$this->store->set( 'job', $job );
			return true;
		}
		if ( $this->run_id( $job ) !== (string) $control['run'] ) {
			return false; // A new scan replaced this one.
		}
		if ( ! empty( $control['stop'] ) && 'running' === $job['status'] ) {
			$job['status'] = 'stopped';
		}
		$this->store->set( 'job', $job );
		return true;
	}

	/**
	 * Where the scan is now.
	 *
	 * @return array {
	 *     @type string $status      none, running, stopped or done.
	 *     @type int    $done        Plugins and themes finished.
	 *     @type int    $total       Plugins and themes in the scan.
	 *     @type string $current     Name of the one being scanned.
	 *     @type int    $file        Files scanned in the current one.
	 *     @type int    $files_total Files in the current one.
	 *     @type array  $components  id, type, name, version and status of each.
	 * }
	 */
	public function progress() {
		$job = $this->store->get( 'job', null );
		if ( ! is_array( $job ) ) {
			return array(
				'status'      => 'none',
				'done'        => 0,
				'total'       => 0,
				'current'     => '',
				'listing'     => false,
				'file'        => 0,
				'files_total' => 0,
				'components'  => array(),
			);
		}

		$total      = count( $job['components'] );
		$components = array();
		foreach ( $job['components'] as $component ) {
			unset( $component['path'] );
			$components[] = $component;
		}

		return array(
			'status'      => $job['status'],
			'done'        => min( $job['current'], $total ),
			'total'       => $total,
			'current'     => $job['current'] < $total ? $job['components'][ $job['current'] ]['name'] : '',
			'listing'     => $job['current'] < $total && 'listing' === $job['components'][ $job['current'] ]['status'],
			'file'        => (int) $job['cursor'],
			'files_total' => (int) $job['files_total'],
			'components'  => $components,
		);
	}

	/**
	 * Result for one plugin or theme, or null when it has not been scanned.
	 *
	 * @param string $id Component id.
	 * @return array|null
	 */
	public function result( $id ) {
		$result = $this->store->get( 'result_' . $id, null );
		return is_array( $result ) ? $result : null;
	}

	/**
	 * Delete the scan and every result.
	 */
	public function clear() {
		$job = $this->store->get( 'job', null );
		if ( is_array( $job ) ) {
			foreach ( $job['components'] as $component ) {
				$this->store->delete( 'result_' . $component['id'] );
			}
			$this->delete_chunks( $job );
		}
		$this->store->delete( 'files' ); // Single list used by version 0.1.0 during development.
		$this->store->delete( 'job' );
		$this->store->delete( 'control' );
	}

	/**
	 * Add file paths to the stored chunks of the current component.
	 *
	 * @param array    $job   Job, by reference.
	 * @param string[] $files Relative paths.
	 */
	private function append_files( array &$job, array $files ) {
		if ( ! $files ) {
			return;
		}
		$chunk_index = (int) floor( $job['files_total'] / self::CHUNK_SIZE );
		$chunk       = $job['files_total'] % self::CHUNK_SIZE ? $this->store->get( 'files_' . $chunk_index, array() ) : array();

		foreach ( $files as $file ) {
			if ( count( $chunk ) >= self::CHUNK_SIZE ) {
				$this->store->set( 'files_' . $chunk_index, $chunk );
				++$chunk_index;
				$chunk = array();
			}
			$chunk[] = $file;
			++$job['files_total'];
		}

		$this->store->set( 'files_' . $chunk_index, $chunk );
		$job['chunks'] = max( (int) ( isset( $job['chunks'] ) ? $job['chunks'] : 0 ), $chunk_index + 1 );
	}

	/**
	 * Delete the stored file-list chunks of the current component.
	 *
	 * @param array $job Job.
	 */
	private function delete_chunks( array $job ) {
		$chunks = isset( $job['chunks'] ) ? (int) $job['chunks'] : 0;
		for ( $i = 0; $i < $chunks; $i++ ) {
			$this->store->delete( 'files_' . $i );
		}
	}

	/**
	 * Empty result for a component.
	 *
	 * @param array $component Component.
	 * @param array $listing   File listing.
	 * @return array
	 */
	private function empty_result( array $component, $files_total, $truncated ) {
		return array(
			'id'            => $component['id'],
			'type'          => $component['type'],
			'name'          => $component['name'],
			'version'       => $component['version'],
			'rules_version' => $this->rules_version,
			'complete'      => false,
			'files_total'   => (int) $files_total,
			'files_scanned' => 0,
			'truncated'     => (bool) $truncated, // Too many files or findings to keep them all.
			'findings'      => array(), // List of array( file, rule, name, line, code, guarded ).
			'skipped'       => array(), // List of array( file, reason ).
			'defines'       => array(),
			'guards'        => array(),
		);
	}

	/**
	 * Add one file's scan to the component result.
	 *
	 * @param array  $result   Component result, by reference.
	 * @param string $relative Relative file path.
	 * @param array  $scan     Result of AFPCS_File_Scanner::scan_file().
	 */
	private function merge( array &$result, $relative, array $scan ) {
		++$result['files_scanned'];

		if ( '' !== $scan['skipped'] ) {
			$result['skipped'][] = array(
				'file'   => $relative,
				'reason' => $scan['skipped'],
			);
			return;
		}

		foreach ( $scan['defines'] as $name ) {
			$result['defines'][ $name ] = true;
		}
		foreach ( $scan['guards'] as $name ) {
			$result['guards'][ $name ] = true;
		}

		foreach ( $scan['findings'] as $finding ) {
			if ( count( $result['findings'] ) >= self::MAX_FINDINGS_PER_COMPONENT ) {
				$result['truncated'] = true;
				break;
			}
			$finding['file'] = $relative;
			// Already true when the code only runs on older PHP.
			$finding['guarded']   = ! empty( $finding['guarded'] );
			$result['findings'][] = $finding;
		}
	}

	/**
	 * Final pass for a component: mark findings that the code itself guards.
	 *
	 * A plugin that calls each() only after function_exists( 'each' ), or that
	 * ships its own each() for new PHP, is very likely safe. Those findings
	 * are kept but marked "guarded", so the report can show them as low risk.
	 *
	 * @param array $result Component result, by reference.
	 */
	private function finish( array &$result ) {
		foreach ( $result['findings'] as $key => $finding ) {
			$parts = explode( ':', $finding['rule'], 2 );
			$type  = $parts[0];
			$name  = $finding['name'];

			if ( 'function' === $type || 'function_prefix' === $type ) {
				if ( isset( $result['guards'][ 'f:' . $name ] ) || isset( $result['defines'][ $name ] ) ) {
					$result['findings'][ $key ]['guarded'] = true;
				}
				// Code that first checks extension_loaded( 'mcrypt' ) and so on.
				if ( isset( $finding['ext'] ) && isset( $result['guards'][ 'e:' . $finding['ext'] ] ) ) {
					$result['findings'][ $key ]['guarded'] = true;
				}
				unset( $result['findings'][ $key ]['ext'] );
			} elseif ( 'constant' === $type || 'constant_prefix' === $type ) {
				if ( isset( $result['guards'][ 'c:' . $name ] ) ) {
					$result['findings'][ $key ]['guarded'] = true;
				}
			}
		}

		// Only needed while scanning.
		unset( $result['defines'], $result['guards'] );
		$result['complete'] = true;
	}
}
