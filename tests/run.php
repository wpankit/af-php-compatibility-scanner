<?php
/**
 * Engine tests. Plain PHP, no WordPress and no PHPUnit needed.
 *
 * Never ships (export-ignore). Run with every PHP version the plugin supports:
 *   php tests/run.php   (or: composer test)
 * To test another copy of the plugin:
 *   AFPCS_PLUGIN_DIR=/path/to/applyfilters-php-upgrade-readiness php tests/run.php
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

define( 'ABSPATH', __DIR__ . '/' ); // The plugin files stop without it.

$afpcs_root = getenv( 'AFPCS_PLUGIN_DIR' ) ? rtrim( getenv( 'AFPCS_PLUGIN_DIR' ), '/' ) : dirname( __DIR__ );
require $afpcs_root . '/includes/class-afpcs-rules.php';
require $afpcs_root . '/includes/class-afpcs-file-scanner.php';
require $afpcs_root . '/includes/class-afpcs-file-collector.php';
require $afpcs_root . '/includes/class-afpcs-scan-runner.php';

/**
 * In-memory store for tests.
 */
class AFPCS_Test_Store {
	public $data = array();
	public function get( $key, $default = null ) {
		return array_key_exists( $key, $this->data ) ? $this->data[ $key ] : $default;
	}
	public function set( $key, $value ) {
		// Round-trip through serialize, as a real database store would.
		$this->data[ $key ] = unserialize( serialize( $value ) );
	}
	public function delete( $key ) {
		unset( $this->data[ $key ] );
	}
}

$afpcs_pass = 0;
$afpcs_fail = 0;

function afpcs_check( $label, $expected, $actual ) {
	global $afpcs_pass, $afpcs_fail;
	if ( $expected === $actual ) {
		$afpcs_pass++;
		return;
	}
	$afpcs_fail++;
	echo "FAIL: $label\n  expected: " . json_encode( $expected ) . "\n  actual:   " . json_encode( $actual ) . "\n";
}

$rules   = new AFPCS_Rules();
$scanner = new AFPCS_File_Scanner( $rules->all() );

/**
 * Rule ids found in a piece of source, in order.
 */
function afpcs_ids( $scanner, $code ) {
	$result = $scanner->scan_source( "<?php\n" . $code );
	$ids    = array();
	foreach ( $result['findings'] as $finding ) {
		$ids[] = $finding['rule'];
	}
	return $ids;
}

// --- Things that MUST be found -------------------------------------------
$must_find = array(
	'removed function'            => array( 'while ( list( $k, $v ) = each( $arr ) ) {}', array( 'function:each' ) ),
	'case-insensitive call'       => array( '$f = Create_Function( "", "" );', array( 'function:create_function' ) ),
	'fully qualified call'        => array( '$x = \utf8_encode( $s );', array( 'function:utf8_encode' ) ),
	'call inside a namespace'     => array( 'namespace Foo; $x = utf8_decode( $s );', array( 'function:utf8_decode' ) ),
	'prefix family'               => array( '$r = mysql_query( $sql ); mcrypt_encrypt( $a, $b, $c, $d );', array( 'function:mysql_query', 'function_prefix:mcrypt_' ) ),
	'deprecated 8.1'              => array( 'echo strftime( "%Y" );', array( 'function:strftime' ) ),
	'get_class no args'           => array( 'class A { function b() { return get_class(); } }', array( 'function:get_class' ) ),
	'trigger_error E_USER_ERROR'  => array( 'trigger_error( "x", E_USER_ERROR );', array( 'function:trigger_error' ) ),
	'constant'                    => array( '$v = filter_var( $x, FILTER_SANITIZE_STRING );', array( 'constant:FILTER_SANITIZE_STRING' ) ),
	'constant in error_reporting' => array( 'error_reporting( E_ALL & ~E_STRICT );', array( 'constant:E_STRICT' ) ),
	'constant prefix'             => array( '$h = MHASH_MD5;', array( 'constant_prefix:MHASH_' ) ),
	'PDO class constant'          => array( '$o = array( PDO::MYSQL_ATTR_INIT_COMMAND => "x" );', array( 'class_constant:pdo::MYSQL_ATTR_INIT_COMMAND' ) ),
	'variable'                    => array( 'echo $php_errormsg;', array( 'variable:$php_errormsg' ) ),
	'curly offset'                => array( '$c = $text{0};', array( 'syntax:curly_offset' ) ),
	'unset cast'                  => array( '$a = (unset) $b;', array( 'syntax:unset_cast' ) ),
	'real cast'                   => array( '$a = (real) $b;', array( 'syntax:real_cast' ) ),
	'long cast names'             => array( '$a = (integer) $b; $c = (boolean) $d; $e = (double) $f;', array( 'syntax:noncanonical_cast', 'syntax:noncanonical_cast', 'syntax:noncanonical_cast' ) ),
	'__autoload'                  => array( 'function __autoload( $c ) {}', array( 'syntax:autoload_function' ) ),
	'PHP 4 constructor'           => array( 'class Old_Widget { function Old_Widget() {} function run() {} }', array( 'syntax:php4_constructor' ) ),
	'dollar brace'                => array( '$s = "Hi ${name}";', array( 'syntax:dollar_brace' ) ),
	'implicit nullable'           => array( 'function a( WP_Post $post = null, array $list = null ) {}', array( 'syntax:implicit_nullable', 'syntax:implicit_nullable' ) ),
	'implicit nullable closure'   => array( '$f = function ( Foo\Bar $x = null ) {};', array( 'syntax:implicit_nullable' ) ),
	'implicit nullable by ref'    => array( 'function a( array &$list = null ) {}', array( 'syntax:implicit_nullable' ) ),
	'backtick'                    => array( '$out = `ls -la`;', array( 'syntax:backtick' ) ),
	'deprecated 8.5 and 8.6'      => array( 'curl_close( $ch ); imagedestroy( $im ); $b = is_long( $x );', array( 'function:curl_close', 'function:imagedestroy', 'function:is_long' ) ),
);

foreach ( $must_find as $label => $case ) {
	afpcs_check( 'find: ' . $label, $case[1], afpcs_ids( $scanner, $case[0] ) );
}

// --- Things that must NOT be reported (false alarms) ------------------------
$must_ignore = array(
	'method call'                   => '$list->each( $callback ); $db->mysql_query();',
	'nullsafe method call'          => '$a = $list?->each();',
	'static method call'            => 'Collection::each( $x ); self::split( $y );',
	'method definition'             => 'class C { public function each() {} public function &split() {} }',
	'namespaced function call'      => '$x = Illuminate\Support\each( $a ); $y = \Vendor\Lib\split( $b );',
	'text inside strings'           => '$s = "call each() and mysql_query() and $text{0}"; $t = \'E_STRICT\';',
	'text inside comments'          => "// each( \$a ) and create_function()\n/* utf8_encode() */ \$x = 1;",
	'get_class with an argument'    => '$c = get_class( $this );',
	'trigger_error with a warning'  => 'trigger_error( "x", E_USER_WARNING );',
	'class constant of other class' => '$a = My_Class::E_STRICT; $b = $obj::FILTER_SANITIZE_STRING;',
	'constant declaration'          => 'class K { const E_STRICT = 1; }',
	'property named like function'  => '$a = $obj->each; $b = $obj->utf8_encode;',
	'new object'                    => '$a = new Each(); $b = new Split( 1 );',
	'curly braces after condition'  => 'if ( $a ) { $b = 1; } foreach ( $list as $item ) { echo $item; }',
	'modern interpolation'          => '$s = "Hi {$name} and {$obj->prop} and $plain";',
	'short cast names'              => '$a = (int) $b; $c = (bool) $d; $e = (float) $f; $g = (string) $h;',
	'nullable parameter'            => 'function a( ?WP_Post $post = null, $plain = null, int $n = 0 ) {}',
	'union with null'               => 'function a( WP_Post|null $post = null ) {}',
	'assignment in a condition'     => 'if ( $value = null ) {} $x = array( $a = null );',
	'modern constructor'            => 'class New_Widget { function __construct() {} function New_Widget() {} }',
	'same-name method in namespace' => 'namespace App; class Run { function run() {} }',
	'use function import'           => 'namespace App; use function Vendor\each; use const Vendor\E_STRICT;',
	'function named real'           => '$x = real( $y ); $z = foo( real, 1 );',
	'Foo::class'                    => '$name = Old_Widget::class; function Old_Widget() {}',
	'array key named like function' => '$a = array( "each" => 1 ); $b = $a["split"];',
	'WordPress mysql_ helpers'      => '$d = mysql_to_rfc3339( $date ); $e = mysql2date( "Y", $date );',
);

foreach ( $must_ignore as $label => $code ) {
	afpcs_check( 'ignore: ' . $label, array(), afpcs_ids( $scanner, $code ) );
}

// --- Line numbers and code snippets -----------------------------------------
$result = $scanner->scan_source( "<?php\n\n\$a = 1;\n    \$b = utf8_encode( \$a ); // note\n" );
afpcs_check( 'line number', 4, $result['findings'][0]['line'] );
afpcs_check( 'code snippet', '$b = utf8_encode( $a ); // note', $result['findings'][0]['code'] );

// --- Guards and polyfills are collected --------------------------------------
$result = $scanner->scan_source( '<?php if ( function_exists( "get_magic_quotes_gpc" ) && get_magic_quotes_gpc() ) {} if ( defined( "E_STRICT" ) ) { $x = E_STRICT; } function each( $a ) {}' );
afpcs_check( 'guards collected', array( 'f:get_magic_quotes_gpc', 'c:E_STRICT' ), $result['guards'] );
afpcs_check( 'polyfill collected', array( 'each' ), $result['defines'] );

$result = $scanner->scan_source( '<?php $ok = \extension_loaded( "mcrypt" ) && \function_exists( "each" );' );
afpcs_check( 'fully qualified guards collected', array( 'e:mcrypt', 'f:each' ), $result['guards'] );

$result = $scanner->scan_source( '<?php if ( empty( $wpdb->use_mysqli ) ) { $db = new Old_Driver( $wpdb ); }' );
afpcs_check( 'use_mysqli check guards the mysql extension', array( 'e:mysql' ), $result['guards'] );
$result = $scanner->scan_source( '<?php $use_mysqli = true; define( "use_mysqli", 1 );' );
afpcs_check( 'a plain use_mysqli name is not a guard', array(), $result['guards'] );

// --- Code that only runs on older PHP is low risk -----------------------------
/**
 * Rule ids with ":guarded" added to findings marked guarded at scan time.
 */
function afpcs_marked( $scanner, $code ) {
	$result = $scanner->scan_source( "<?php\n" . $code );
	$ids    = array();
	foreach ( $result['findings'] as $finding ) {
		$ids[] = $finding['rule'] . ( empty( $finding['guarded'] ) ? '' : ':guarded' );
	}
	return $ids;
}

$version_cases = array(
	'PHP_VERSION_ID < N body'       => array( 'if ( \PHP_VERSION_ID < 70400 ) { $v = INTL_IDNA_VARIANT_2003; } $w = utf8_encode( $x );', array( 'constant:INTL_IDNA_VARIANT_2003:guarded', 'function:utf8_encode' ) ),
	'N > PHP_VERSION_ID body'       => array( 'if ( 80000 > PHP_VERSION_ID ) { each( $a ); }', array( 'function:each:guarded' ) ),
	'version_compare < body'        => array( 'if ( version_compare( PHP_VERSION, "8.0", "<" ) ) { each( $a ); }', array( 'function:each:guarded' ) ),
	'version_compare < 0 body'      => array( 'if ( \version_compare( \PHP_VERSION, "8.0" ) < 0 ) { each( $a ); }', array( 'function:each:guarded' ) ),
	'>= N, else branch'             => array( 'if ( PHP_VERSION_ID >= 80000 ) { $x = 1; } else { each( $a ); } each( $b );', array( 'function:each:guarded', 'function:each' ) ),
	'nested blocks stay guarded'    => array( 'if ( PHP_VERSION_ID < 80000 ) { if ( $a ) { each( $a ); } } each( $b );', array( 'function:each:guarded', 'function:each' ) ),
	'>= N body is NOT guarded'      => array( 'if ( PHP_VERSION_ID >= 80000 ) { each( $a ); }', array( 'function:each' ) ),
	'|| is NOT trusted'             => array( 'if ( PHP_VERSION_ID < 80000 || $force ) { each( $a ); }', array( 'function:each' ) ),
	'>= N && x else NOT trusted'    => array( 'if ( PHP_VERSION_ID >= 80000 && $x ) { $y = 1; } else { each( $a ); }', array( 'function:each' ) ),
	'other version_compare ignored' => array( 'if ( version_compare( $wp_version, "6.0", "<" ) ) { each( $a ); }', array( 'function:each' ) ),
	'defined() ternary fallback'    => array( '$v = defined( "INTL_IDNA_VARIANT_UTS46" ) ? INTL_IDNA_VARIANT_UTS46 : INTL_IDNA_VARIANT_2003;', array( 'constant:INTL_IDNA_VARIANT_2003:guarded' ) ),
	'plain constant not guarded'    => array( '$v = $a ? INTL_IDNA_VARIANT_2003 : 1;', array( 'constant:INTL_IDNA_VARIANT_2003' ) ),
);
foreach ( $version_cases as $label => $case ) {
	afpcs_check( 'version gate: ' . $label, $case[1], afpcs_marked( $scanner, $case[0] ) );
}

// --- Severity by target version ----------------------------------------------
afpcs_check( 'removed is an error', 'error', $rules->severity( 'function:each', '8.1' ) );
afpcs_check( 'deprecated later is silent', '', $rules->severity( 'function:utf8_encode', '8.1' ) );
afpcs_check( 'deprecated is a warning', 'warning', $rules->severity( 'function:utf8_encode', '8.2' ) );
afpcs_check( 'prefix rule severity', 'error', $rules->severity( 'function_prefix:mcrypt_', '8.4' ) );
afpcs_check( 'class constant severity', 'warning', $rules->severity( 'class_constant:pdo::MYSQL_ATTR_INIT_COMMAND', '8.5' ) );
afpcs_check( 'syntax severity before', '', $rules->severity( 'syntax:implicit_nullable', '8.3' ) );
afpcs_check( 'syntax severity after', 'warning', $rules->severity( 'syntax:implicit_nullable', '8.4' ) );
$described = $rules->describe( 'function_prefix:mcrypt_', 'mcrypt_encrypt' );
afpcs_check( 'describe title', 'The mcrypt_encrypt() function', $described['title'] );
afpcs_check( 'describe kind', 'removed', $described['kind'] );

// Every rule must have a version and a fix.
$all     = $rules->all();
$missing = array();
foreach ( array( 'functions', 'function_prefixes', 'constants', 'constant_prefixes', 'variables', 'syntax' ) as $group ) {
	foreach ( $all[ $group ] as $key => $rule ) {
		if ( ( empty( $rule['removed'] ) && empty( $rule['deprecated'] ) ) || empty( $rule['fix'] ) ) {
			$missing[] = $group . ':' . $key;
		}
	}
}
afpcs_check( 'every rule has a version and a fix', array(), $missing );

// --- Collector and runner on a temporary plugin folder ----------------------
$tmp = sys_get_temp_dir() . '/afpcs-test-' . getmypid();
@mkdir( $tmp . '/demo/inc/node_modules', 0777, true );
@mkdir( $tmp . '/demo/vendor', 0777, true );
file_put_contents( $tmp . '/demo/demo.php', "<?php\n\$a = each( \$b );\nif ( function_exists( 'money_format' ) ) { echo money_format( '%i', 1 ); }\n" );
file_put_contents( $tmp . '/demo/inc/a.php', "<?php\n\$x = utf8_encode( \$y );\nif ( extension_loaded( 'mcrypt' ) ) { \$z = mcrypt_encrypt( 1, 2, 3, 4 ); }\n" );
file_put_contents( $tmp . '/demo/inc/b.inc', "<?php\n\$x = E_STRICT;\n" );
file_put_contents( $tmp . '/demo/inc/readme.txt', 'each()' );
file_put_contents( $tmp . '/demo/inc/node_modules/skip.php', "<?php each( \$a );\n" );
file_put_contents( $tmp . '/demo/vendor/big.php', '<?php // ' . str_repeat( 'x', AFPCS_File_Scanner::MAX_FILE_BYTES ) );
file_put_contents( $tmp . '/single.php', "<?php\ncreate_function( '', '' );\n" );

$collector = new AFPCS_File_Collector();
$listing   = $collector->collect( $tmp . '/demo' );
afpcs_check( 'collector lists PHP files only', array( 'demo.php', 'inc/a.php', 'inc/b.inc', 'vendor/big.php' ), $listing['files'] );
$listing = $collector->collect( $tmp . '/single.php' );
afpcs_check( 'collector handles a single-file plugin', array( 'single.php' ), $listing['files'] );

$store  = new AFPCS_Test_Store();
$runner = new AFPCS_Scan_Runner( $store, $scanner, $collector, $rules->version() );
$start  = $runner->start(
	array(
		array( 'id' => 'demo', 'type' => 'plugin', 'name' => 'Demo', 'version' => '1.0', 'path' => $tmp . '/demo' ),
		array( 'id' => 'single', 'type' => 'plugin', 'name' => 'Single', 'version' => '2.0', 'path' => $tmp . '/single.php' ),
	)
);
afpcs_check( 'runner starts', array( 'running', 0, 2 ), array( $start['status'], $start['done'], $start['total'] ) );

// A zero budget lists one folder, or scans one file, per step: the scan must still finish.
$steps = 0;
do {
	$progress = $runner->step( 0 );
	$steps++;
	if ( 1 === $steps ) {
		afpcs_check( 'listing is reported while it runs', true, $progress['listing'] );
	}
	if ( 4 === $steps ) {
		// Stop in the middle, check nothing is lost, then resume.
		$stopped = $runner->stop();
		afpcs_check( 'runner stops', 'stopped', $stopped['status'] );
		$partial = $runner->result( 'demo' );
		afpcs_check( 'partial results are kept', true, is_array( $partial ) && $partial['files_scanned'] >= 1 && false === $partial['complete'] );
		$idle = $runner->step( 0 );
		afpcs_check( 'a stopped scan does no work', 'stopped', $idle['status'] );
		$runner->resume();
	}
} while ( 'running' === $progress['status'] && $steps < 50 );

afpcs_check( 'runner finishes', 'done', $progress['status'] );
// Demo: 3 folders listed (3 steps, the last also scans 1 file) + 3 more files; single: 1 step.
afpcs_check( 'one folder or one file per step', 7, $steps );

$demo = $runner->result( 'demo' );
afpcs_check( 'demo complete', array( true, 4, 4 ), array( $demo['complete'], $demo['files_total'], $demo['files_scanned'] ) );
$summary = array();
foreach ( $demo['findings'] as $finding ) {
	$summary[] = $finding['file'] . ':' . $finding['line'] . ':' . $finding['rule'] . ( $finding['guarded'] ? ':guarded' : '' );
}
afpcs_check(
	'demo findings',
	array( 'demo.php:2:function:each', 'demo.php:3:function:money_format:guarded', 'inc/a.php:2:function:utf8_encode', 'inc/a.php:3:function_prefix:mcrypt_:guarded', 'inc/b.inc:2:constant:E_STRICT' ),
	$summary
);
afpcs_check( 'large file is reported as skipped', array( array( 'file' => 'vendor/big.php', 'reason' => 'too_large' ) ), $demo['skipped'] );
$single = $runner->result( 'single' );
afpcs_check( 'single-file plugin scanned', 'function:create_function', $single['findings'][0]['rule'] );

$runner->clear();
afpcs_check( 'clear removes everything', array(), $store->data );

// --- Another request stops or replaces the scan while a step is working ---
class AFPCS_Hook_Store extends AFPCS_Test_Store {
	public $on_result = null;
	public function set( $key, $value ) {
		parent::set( $key, $value );
		if ( $this->on_result && 0 === strpos( $key, 'result_' ) ) {
			$hook            = $this->on_result;
			$this->on_result = null; // Once.
			$hook();
		}
	}
}
$demo_item = array( array( 'id' => 'demo', 'type' => 'plugin', 'name' => 'Demo', 'version' => '1', 'path' => $tmp . '/demo' ) );

$store  = new AFPCS_Hook_Store();
$runner = new AFPCS_Scan_Runner( $store, $scanner, $collector, $rules->version() );
$other  = new AFPCS_Scan_Runner( $store, $scanner, $collector, $rules->version() );
$runner->start( $demo_item );
$store->on_result = function () use ( $other ) {
	$other->stop(); // The admin clicks Stop mid-step.
};
$progress = $runner->step( 0 );
for ( $i = 0; $i < 10 && 'running' === $progress['status']; $i++ ) {
	$progress = $runner->step( 0 );
}
afpcs_check( 'stop from another request wins over a running step', 'stopped', $progress['status'] );
$before   = $store->data['job'];
$progress = $runner->step( 0 );
afpcs_check( 'a stopped scan does no more work', $before, $store->data['job'] );
$other->resume();
for ( $i = 0; $i < 20 && 'running' === $progress['status'] || 0 === $i; $i++ ) {
	$progress = $runner->step( 0 );
}
afpcs_check( 'continue after that stop finishes', 'done', $progress['status'] );

$runner->start( $demo_item );
$store->on_result = function () use ( $other, $tmp ) {
	$other->start( array( array( 'id' => 'single', 'type' => 'plugin', 'name' => 'Single', 'version' => '1', 'path' => $tmp . '/single.php' ) ) );
};
for ( $i = 0; $i < 20; $i++ ) {
	$runner->step( 0 );
}
$job = $store->data['job'];
afpcs_check( 'a replaced scan never overwrites the new one', array( 'Single', 'done' ), array( $job['components'][0]['name'], $job['status'] ) );

$runner->start( $demo_item );
$store->on_result = function () use ( $other ) {
	$other->clear();
};
for ( $i = 0; $i < 20; $i++ ) {
	$runner->step( 0 );
}
afpcs_check( 'a deleted scan stays deleted', array( false, null ), array( isset( $store->data['job'] ), $store->on_result ) );
$runner->clear();

// --- A big plugin: 2,500 files in 50 folders, listed and scanned in many short steps ---
$big = $tmp . '/big';
for ( $d = 0; $d < 50; $d++ ) {
	@mkdir( sprintf( '%s/dir%02d', $big, $d ), 0777, true );
	for ( $f = 0; $f < 50; $f++ ) {
		$code = ( 7 === $f ) ? "<?php\n\$a = each( \$b );\n" : "<?php\n\$a = 1;\n";
		file_put_contents( sprintf( '%s/dir%02d/f%02d.php', $big, $d, $f ), $code );
	}
}
$store  = new AFPCS_Test_Store();
$runner = new AFPCS_Scan_Runner( $store, $scanner, $collector, $rules->version() );
$runner->start( array( array( 'id' => 'big', 'type' => 'plugin', 'name' => 'Big', 'version' => '1', 'path' => $big ) ) );

$steps       = 0;
$max_chunk   = 0;
$saw_listing = 0;
$stopped_at  = 0;
do {
	$progress = $runner->step( 0.002 );
	$steps++;
	if ( $progress['listing'] ) {
		$saw_listing++;
	}
	foreach ( $store->data as $key => $value ) {
		if ( 0 === strpos( $key, 'files_' ) ) {
			$max_chunk = max( $max_chunk, count( $value ) );
		}
	}
	// Stop and resume once, in the middle of scanning.
	if ( ! $stopped_at && ! $progress['listing'] && $progress['file'] > 1200 ) {
		$stopped_at = $progress['file'];
		$runner->stop();
		$runner->resume();
	}
} while ( 'running' === $progress['status'] && $steps < 20000 );

$big_result = $runner->result( 'big' );
afpcs_check( 'big plugin finishes', 'done', $progress['status'] );
afpcs_check( 'big plugin: every file scanned once', array( 2500, 2500 ), array( $big_result['files_total'], $big_result['files_scanned'] ) );
afpcs_check( 'big plugin: one finding per folder', 50, count( $big_result['findings'] ) );
afpcs_check( 'big plugin: listing took several steps', true, $saw_listing > 1 );
afpcs_check( 'big plugin: no stored chunk over 1,000 paths', true, $max_chunk > 0 && $max_chunk <= AFPCS_Scan_Runner::CHUNK_SIZE );
afpcs_check( 'big plugin: stop and resume mid-scan', true, $stopped_at > 1200 );
$left = array_filter( array_keys( $store->data ), function ( $key ) {
	return 0 === strpos( $key, 'files_' );
} );
afpcs_check( 'big plugin: file chunks deleted when done', array(), array_values( $left ) );

for ( $d = 0; $d < 50; $d++ ) {
	array_map( 'unlink', glob( sprintf( '%s/dir%02d/*.php', $big, $d ) ) );
	@rmdir( sprintf( '%s/dir%02d', $big, $d ) );
}
@rmdir( $big );

// Clean up.
foreach ( array( '/demo/inc/node_modules/skip.php', '/demo/inc/a.php', '/demo/inc/b.inc', '/demo/inc/readme.txt', '/demo/vendor/big.php', '/demo/demo.php', '/single.php' ) as $file ) {
	@unlink( $tmp . $file );
}
foreach ( array( '/demo/inc/node_modules', '/demo/inc', '/demo/vendor', '/demo', '' ) as $dir ) {
	@rmdir( $tmp . $dir );
}

echo 'PHP ' . PHP_VERSION . ": $afpcs_pass passed, $afpcs_fail failed\n";
exit( $afpcs_fail ? 1 : 0 );
