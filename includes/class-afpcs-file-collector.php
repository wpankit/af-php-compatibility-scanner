<?php
/**
 * Lists the PHP files of one plugin or theme.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * File collector. No WordPress functions are used here.
 */
class AFPCS_File_Collector {

	/**
	 * Never list more files than this for one plugin or theme.
	 */
	const MAX_FILES = 20000;

	/**
	 * File extensions that hold PHP code.
	 *
	 * @var array
	 */
	private static $extensions = array(
		'php'   => true,
		'inc'   => true,
		'phtml' => true,
	);

	/**
	 * Folders that never run on the site.
	 *
	 * @var array
	 */
	private static $skip_dirs = array(
		'node_modules' => true,
		'.git'         => true,
		'.svn'         => true,
		'.github'      => true,
	);

	/**
	 * List PHP files under a path.
	 *
	 * @param string $path A folder, or a single PHP file (single-file plugins).
	 * @return array {
	 *     @type string   $base      Folder the relative paths start from.
	 *     @type string[] $files     Relative paths, sorted.
	 *     @type bool     $truncated True when MAX_FILES was reached.
	 * }
	 */
	public function collect( $path ) {
		$state = $this->begin( $path );
		$files = '' !== $state['single'] ? array( $state['single'] ) : array();
		while ( ! $state['done'] ) {
			$files = array_merge( $files, $this->walk( $state, INF ) );
		}
		sort( $files, SORT_STRING );

		return array(
			'base'      => $state['base'],
			'files'     => $files,
			'truncated' => $state['truncated'],
		);
	}

	/**
	 * Start listing a path a little at a time. Pass the state to walk().
	 *
	 * The state is a plain array, so it can be saved between requests.
	 *
	 * @param string $path A folder, or a single PHP file (single-file plugins).
	 * @return array {
	 *     @type string   $base      Folder the relative paths start from.
	 *     @type string   $single    For a single-file plugin, its file name, else "".
	 *     @type string[] $pending   Relative folders still to read.
	 *     @type int      $count     Files found so far.
	 *     @type bool     $truncated True when MAX_FILES was reached.
	 *     @type bool     $done      True when there is nothing left to read.
	 * }
	 */
	public function begin( $path ) {
		$state = array(
			'base'      => '',
			'single'    => '',
			'pending'   => array(),
			'count'     => 0,
			'truncated' => false,
			'done'      => true,
		);

		if ( is_file( $path ) ) {
			$state['base']   = dirname( $path );
			$state['single'] = basename( $path );
			$state['count']  = 1;
		} elseif ( is_dir( $path ) ) {
			$state['base']    = rtrim( $path, '/\\' );
			$state['pending'] = array( '' );
			$state['done']    = false;
		}

		return $state;
	}

	/**
	 * Read folders until the deadline, and return the PHP files found.
	 *
	 * Each folder is read whole, and the deadline is checked between folders.
	 * Inside a folder, files come back sorted by name.
	 *
	 * @param array $state    State from begin(), by reference.
	 * @param float $deadline microtime( true ) value to stop at. INF for no limit.
	 * @return string[] Relative paths found in this call.
	 */
	public function walk( array &$state, $deadline ) {
		$found = array();
		$base  = $state['base'];

		while ( $state['pending'] ) {
			$relative_dir = array_pop( $state['pending'] );
			$dir          = '' === $relative_dir ? $base : $base . '/' . $relative_dir;

			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Unreadable folders are skipped.
			$entries = @scandir( $dir );
			if ( false !== $entries ) {
				$subdirs = array();
				foreach ( $entries as $entry ) {
					if ( '.' === $entry || '..' === $entry ) {
						continue;
					}

					$relative = '' === $relative_dir ? $entry : $relative_dir . '/' . $entry;
					$full     = $base . '/' . $relative;

					if ( is_link( $full ) ) {
						continue; // Never follow links out of the folder.
					}

					if ( is_dir( $full ) ) {
						if ( ! isset( self::$skip_dirs[ $entry ] ) ) {
							$subdirs[] = $relative;
						}
						continue;
					}

					$dot = strrpos( $entry, '.' );
					if ( false === $dot ) {
						continue;
					}
					$extension = strtolower( substr( $entry, $dot + 1 ) );
					if ( ! isset( self::$extensions[ $extension ] ) ) {
						continue;
					}

					$found[] = $relative;
					++$state['count'];
					if ( $state['count'] >= self::MAX_FILES ) {
						$state['truncated'] = true;
						$state['pending']   = array();
						break;
					}
				}
				// Last pushed is read first, so push in reverse to read in name order.
				if ( ! $state['truncated'] ) {
					foreach ( array_reverse( $subdirs ) as $subdir ) {
						$state['pending'][] = $subdir;
					}
				}
			}

			if ( microtime( true ) >= $deadline ) {
				break;
			}
		}

		$state['done'] = ! $state['pending'];
		return $found;
	}
}
