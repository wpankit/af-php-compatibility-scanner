<?php
/**
 * Developer tool: scan every plugin folder under a path and print a summary.
 * Read-only. Used to measure speed and to review findings on real code.
 *
 *   php tests/scan-folder.php /path/to/wp-content/plugins [target] [detail-slug]
 *
 * Never ships (export-ignore). Set AFPCS_PLUGIN_DIR to use another copy of the plugin.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

define( 'ABSPATH', __DIR__ . '/' ); // The plugin files stop without it.

$afpcs_root = getenv( 'AFPCS_PLUGIN_DIR' ) ? rtrim( getenv( 'AFPCS_PLUGIN_DIR' ), '/' ) : dirname( __DIR__ );
require $afpcs_root . '/includes/class-afpcs-rules.php';
require $afpcs_root . '/includes/class-afpcs-file-scanner.php';
require $afpcs_root . '/includes/class-afpcs-file-collector.php';
require $afpcs_root . '/includes/class-afpcs-scan-runner.php';

class AFPCS_Memory_Store {
	public $data = array();
	public function get( $key, $default = null ) {
		return array_key_exists( $key, $this->data ) ? $this->data[ $key ] : $default;
	}
	public function set( $key, $value ) {
		$this->data[ $key ] = $value;
	}
	public function delete( $key ) {
		unset( $this->data[ $key ] );
	}
}

$base   = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : '';
$target = isset( $argv[2] ) ? $argv[2] : '8.4';
$detail = isset( $argv[3] ) ? $argv[3] : '';
if ( '' === $base || ! is_dir( $base ) ) {
	fwrite( STDERR, "Usage: php tests/scan-folder.php /path/to/plugins [target] [detail-slug]\n" );
	exit( 1 );
}

$components = array();
foreach ( scandir( $base ) as $entry ) {
	if ( '.' === $entry[0] ) {
		continue;
	}
	$path = $base . '/' . $entry;
	if ( is_dir( $path ) || '.php' === substr( $entry, -4 ) ) {
		$components[] = array( 'id' => $entry, 'type' => 'plugin', 'name' => $entry, 'version' => '', 'path' => $path );
	}
}

$rules  = new AFPCS_Rules();
$runner = new AFPCS_Scan_Runner( new AFPCS_Memory_Store(), new AFPCS_File_Scanner( $rules->all() ), new AFPCS_File_Collector(), $rules->version() );

$began = microtime( true );
$runner->start( $components );
$steps = 0;
do {
	$progress = $runner->step( 8 );
	$steps++;
} while ( 'running' === $progress['status'] );
$took = microtime( true ) - $began;

$files_all = 0;
$by_rule   = array();
printf( "%-44s %6s %6s %6s %7s %5s\n", 'plugin', 'files', 'errors', 'warn', 'guarded', 'skip' );
foreach ( $components as $component ) {
	$result = $runner->result( $component['id'] );
	$counts = array( 'error' => 0, 'warning' => 0, 'guarded' => 0 );
	foreach ( $result['findings'] as $finding ) {
		$severity = $rules->severity( $finding['rule'], $target );
		if ( '' === $severity ) {
			continue;
		}
		if ( $finding['guarded'] ) {
			$counts['guarded']++;
		} else {
			$counts[ $severity ]++;
		}
		$rule_key = $severity . ( $finding['guarded'] ? '/guarded' : '' ) . ' ' . $finding['rule'];
		if ( ! isset( $by_rule[ $rule_key ] ) ) {
			$by_rule[ $rule_key ] = array( 0, array() );
		}
		$by_rule[ $rule_key ][0]++;
		if ( count( $by_rule[ $rule_key ][1] ) < 2 ) {
			$by_rule[ $rule_key ][1][] = $component['id'] . '/' . $finding['file'] . ':' . $finding['line'] . ' | ' . substr( $finding['code'], 0, 100 );
		}
		if ( $detail === $component['id'] || ( '*errors' === $detail && 'error' === $severity && ! $finding['guarded'] ) ) {
			printf( "    [%s%s] %s:%d %s | %s\n", $severity, $finding['guarded'] ? ', guarded' : '', $finding['file'], $finding['line'], $finding['rule'], substr( $finding['code'], 0, 110 ) );
		}
	}
	$files_all += $result['files_scanned'];
	printf( "%-44s %6d %6d %6d %7d %5d%s\n", substr( $component['id'], 0, 44 ), $result['files_scanned'], $counts['error'], $counts['warning'], $counts['guarded'], count( $result['skipped'] ), $result['truncated'] ? ' (truncated)' : '' );
}
if ( '*rules' === $detail ) {
	ksort( $by_rule );
	foreach ( $by_rule as $rule_key => $data ) {
		printf( "\n%5d  %s\n", $data[0], $rule_key );
		foreach ( $data[1] as $sample ) {
			echo '         ' . $sample . "\n";
		}
	}
}
printf( "\nPHP %s, target %s: %d plugins, %d files, %.1f seconds, %d steps, peak memory %.0f MB\n", PHP_VERSION, $target, count( $components ), $files_all, $took, $steps, memory_get_peak_usage( true ) / 1048576 );
