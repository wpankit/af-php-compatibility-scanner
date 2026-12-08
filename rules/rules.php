<?php
/**
 * Compatibility rules for ApplyFilters PHP Upgrade Readiness.
 *
 * Every rule comes from the official PHP migration guides:
 * https://www.php.net/manual/en/appendices.php (Migrating from PHP x to PHP y).
 *
 * A rule has either "removed" (the code stops working from that PHP version)
 * or "deprecated" (the code still works but PHP warns about it), plus a short
 * "fix" hint. Versions are strings such as "8.0".
 *
 * This file holds data only. The scanner engine never needs to change when a
 * new PHP version is added here.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$afpcs_functions = array();

/**
 * Small helper to add many function names that share one rule.
 *
 * @param array  $target Rules array, by reference.
 * @param array  $names  Function names.
 * @param string $kind   "removed" or "deprecated".
 * @param string $since  PHP version.
 * @param string $fix    Fix hint.
 */
$afpcs_add = function ( &$target, $names, $kind, $since, $fix ) {
	foreach ( $names as $name ) {
		$target[ $name ] = array(
			$kind => $since,
			'fix' => $fix,
		);
	}
};

// ---------------------------------------------------------------------------
// Functions removed before PHP 8.0 (still found in very old plugins).
// ---------------------------------------------------------------------------
$afpcs_add( $afpcs_functions, array( 'ereg', 'eregi', 'ereg_replace', 'eregi_replace', 'split', 'spliti', 'sql_regcase' ), 'removed', '7.0', 'Use the preg_*() functions instead.' );
$afpcs_add( $afpcs_functions, array( 'call_user_method', 'call_user_method_array' ), 'removed', '7.0', 'Use call_user_func() or call_user_func_array().' );
$afpcs_add( $afpcs_functions, array( 'set_magic_quotes_runtime', 'magic_quotes_runtime', 'set_socket_blocking' ), 'removed', '7.0', 'Remove the call. Magic quotes no longer exist; use stream_set_blocking() for sockets.' );
$afpcs_add( $afpcs_functions, array( 'session_register', 'session_unregister', 'session_is_registered', 'import_request_variables', 'define_syslog_variables' ), 'removed', '5.4', 'Use the $_SESSION, $_GET and $_POST arrays directly.' );
$afpcs_functions['mdecrypt_generic'] = array(
	'removed'   => '7.2',
	'extension' => 'mcrypt',
	'fix'       => 'The mcrypt extension was removed. Use OpenSSL or Sodium.',
);

// The old mysql extension. Listed by name, because WordPress has its own
// functions that start with "mysql_" (such as mysql_to_rfc3339()).
foreach ( array( 'affected_rows', 'client_encoding', 'close', 'connect', 'create_db', 'data_seek', 'db_name', 'db_query', 'drop_db', 'errno', 'error', 'escape_string', 'fetch_array', 'fetch_assoc', 'fetch_field', 'fetch_lengths', 'fetch_object', 'fetch_row', 'field_flags', 'field_len', 'field_name', 'field_seek', 'field_table', 'field_type', 'free_result', 'get_client_info', 'get_host_info', 'get_proto_info', 'get_server_info', 'info', 'insert_id', 'list_dbs', 'list_fields', 'list_processes', 'list_tables', 'num_fields', 'num_rows', 'pconnect', 'ping', 'query', 'real_escape_string', 'result', 'select_db', 'set_charset', 'stat', 'tablename', 'thread_id', 'unbuffered_query' ) as $afpcs_name ) {
	$afpcs_functions[ 'mysql_' . $afpcs_name ] = array(
		'removed'   => '7.0',
		'extension' => 'mysql',
		'fix'       => 'The mysql extension was removed. Use $wpdb, or mysqli.',
	);
}

// ---------------------------------------------------------------------------
// PHP 8.0: removed.
// ---------------------------------------------------------------------------
$afpcs_add( $afpcs_functions, array( 'create_function' ), 'removed', '8.0', 'Use an anonymous function (closure).' );
$afpcs_add( $afpcs_functions, array( 'each' ), 'removed', '8.0', 'Use foreach, or key() and current() with next().' );
$afpcs_add( $afpcs_functions, array( 'get_magic_quotes_gpc', 'get_magic_quotes_runtime' ), 'removed', '8.0', 'Remove the call. Magic quotes no longer exist, so the result is always false.' );
$afpcs_add( $afpcs_functions, array( 'money_format' ), 'removed', '8.0', 'Use number_format() or the NumberFormatter class.' );
$afpcs_add( $afpcs_functions, array( 'hebrevc', 'convert_cyr_string', 'ezmlm_hash', 'restore_include_path' ), 'removed', '8.0', 'This function was removed. Use mb_convert_encoding(), iconv() or ini_restore() as fits.' );
$afpcs_add( $afpcs_functions, array( 'fgetss', 'gzgetss' ), 'removed', '8.0', 'Read the line with fgets() or gzgets(), then call strip_tags().' );
$afpcs_add( $afpcs_functions, array( 'image2wbmp', 'png2wbmp', 'jpeg2wbmp' ), 'removed', '8.0', 'Use imagewbmp().' );
$afpcs_add( $afpcs_functions, array( 'read_exif_data' ), 'removed', '8.0', 'Use exif_read_data().' );
$afpcs_add( $afpcs_functions, array( 'is_real' ), 'removed', '8.0', 'Use is_float().' );
$afpcs_add( $afpcs_functions, array( 'gmp_random' ), 'removed', '8.0', 'Use gmp_random_range() or gmp_random_bits().' );
$afpcs_add( $afpcs_functions, array( 'imap_header' ), 'removed', '8.0', 'Use imap_headerinfo().' );
$afpcs_add( $afpcs_functions, array( 'ldap_sort', 'ldap_control_paged_result', 'ldap_control_paged_result_response' ), 'removed', '8.0', 'Use the LDAP controls argument of ldap_search().' );
$afpcs_add( $afpcs_functions, array( 'oci_internal_debug', 'ociinternaldebug' ), 'removed', '8.0', 'Remove the call.' );
$afpcs_add(
	$afpcs_functions,
	array( 'mbregex_encoding', 'mbereg', 'mberegi', 'mbereg_replace', 'mberegi_replace', 'mbsplit', 'mbereg_match', 'mbereg_search', 'mbereg_search_pos', 'mbereg_search_regs', 'mbereg_search_init', 'mbereg_search_getregs', 'mbereg_search_getpos', 'mbereg_search_setpos' ),
	'removed',
	'8.0',
	'Use the preg_*() functions with the u modifier.'
);

// ---------------------------------------------------------------------------
// PHP 8.1: deprecated.
// ---------------------------------------------------------------------------
$afpcs_add( $afpcs_functions, array( 'strftime', 'gmstrftime' ), 'deprecated', '8.1', 'Use date() or wp_date(), or IntlDateFormatter for translated dates.' );
$afpcs_add( $afpcs_functions, array( 'strptime' ), 'deprecated', '8.1', 'Use date_parse_from_format().' );
$afpcs_add( $afpcs_functions, array( 'date_sunrise', 'date_sunset' ), 'deprecated', '8.1', 'Use date_sun_info().' );
$afpcs_add( $afpcs_functions, array( 'mhash', 'mhash_keygen_s2k', 'mhash_count', 'mhash_get_block_size', 'mhash_get_hash_name' ), 'deprecated', '8.1', 'Use the hash_*() functions.' );
$afpcs_add( $afpcs_functions, array( 'odbc_result_all' ), 'deprecated', '8.1', 'Fetch the rows and print them yourself.' );

// ---------------------------------------------------------------------------
// PHP 8.2: deprecated.
// ---------------------------------------------------------------------------
$afpcs_add( $afpcs_functions, array( 'utf8_encode', 'utf8_decode' ), 'deprecated', '8.2', 'Use mb_convert_encoding() with the real source encoding.' );

// ---------------------------------------------------------------------------
// PHP 8.3: deprecated.
// ---------------------------------------------------------------------------
$afpcs_add( $afpcs_functions, array( 'assert_options' ), 'deprecated', '8.3', 'Remove the call, or set the assert.* values in php.ini.' );
$afpcs_functions['get_class']        = array(
	'deprecated' => '8.3',
	'no_args'    => true,
	'fix'        => 'Inside a class use self::class or static::class.',
);
$afpcs_functions['get_parent_class'] = array(
	'deprecated' => '8.3',
	'no_args'    => true,
	'fix'        => 'Inside a class use parent::class.',
);

// ---------------------------------------------------------------------------
// PHP 8.4: deprecated.
// ---------------------------------------------------------------------------
$afpcs_add( $afpcs_functions, array( 'lcg_value' ), 'deprecated', '8.4', 'Use Random\Randomizer::getFloat(), or mt_rand() / mt_getrandmax().' );
$afpcs_add( $afpcs_functions, array( 'mysqli_ping', 'mysqli_kill', 'mysqli_refresh' ), 'deprecated', '8.4', 'Run the matching SQL command instead (for example KILL or FLUSH).' );
$afpcs_add( $afpcs_functions, array( 'xml_set_object' ), 'deprecated', '8.4', 'Pass callables such as array( $object, "method" ) to the xml_set_*() functions.' );
$afpcs_functions['trigger_error'] = array(
	'deprecated'   => '8.4',
	'arg_contains' => 'E_USER_ERROR',
	'fix'          => 'Throw an exception, or call exit() after logging the error.',
);

// ---------------------------------------------------------------------------
// PHP 8.5: deprecated.
// ---------------------------------------------------------------------------
$afpcs_add( $afpcs_functions, array( 'curl_close', 'curl_share_close' ), 'deprecated', '8.5', 'Remove the call. The handle is freed automatically.' );
$afpcs_add( $afpcs_functions, array( 'imagedestroy' ), 'deprecated', '8.5', 'Remove the call. The image is freed automatically.' );
$afpcs_add( $afpcs_functions, array( 'finfo_close', 'xml_parser_free' ), 'deprecated', '8.5', 'Remove the call. The object is freed automatically.' );
$afpcs_add( $afpcs_functions, array( 'mysqli_execute' ), 'deprecated', '8.5', 'Use mysqli_stmt_execute().' );
$afpcs_add( $afpcs_functions, array( 'socket_set_timeout' ), 'deprecated', '8.5', 'Use stream_set_timeout().' );

// ---------------------------------------------------------------------------
// PHP 8.6: deprecated.
// ---------------------------------------------------------------------------
$afpcs_add( $afpcs_functions, array( 'metaphone' ), 'deprecated', '8.6', 'Use a userland phonetic library.' );
$afpcs_add( $afpcs_functions, array( 'is_double' ), 'deprecated', '8.6', 'Use is_float().' );
$afpcs_add( $afpcs_functions, array( 'is_long', 'is_integer' ), 'deprecated', '8.6', 'Use is_int().' );
$afpcs_add( $afpcs_functions, array( 'doubleval' ), 'deprecated', '8.6', 'Use floatval().' );
$afpcs_add( $afpcs_functions, array( 'strcoll' ), 'deprecated', '8.6', 'Use Collator::compare() from the intl extension.' );
$afpcs_add( $afpcs_functions, array( 'mysqli_get_charset' ), 'deprecated', '8.6', 'Use mysqli_character_set_name().' );
$afpcs_add( $afpcs_functions, array( 'mysqli_stmt_init' ), 'deprecated', '8.6', 'Use mysqli_prepare().' );
$afpcs_add( $afpcs_functions, array( 'spl_classes' ), 'deprecated', '8.6', 'Use ReflectionExtension::getClassNames().' );
$afpcs_add( $afpcs_functions, array( 'spl_object_hash' ), 'deprecated', '8.6', 'Use spl_object_id().' );
$afpcs_add(
	$afpcs_functions,
	array( 'mb_ereg', 'mb_ereg_match', 'mb_ereg_replace', 'mb_ereg_replace_callback', 'mb_ereg_search', 'mb_ereg_search_getpos', 'mb_ereg_search_getregs', 'mb_ereg_search_init', 'mb_ereg_search_pos', 'mb_ereg_search_regs', 'mb_ereg_search_setpos', 'mb_eregi', 'mb_eregi_replace', 'mb_regex_encoding', 'mb_regex_set_options', 'mb_split' ),
	'deprecated',
	'8.6',
	'Use the preg_*() functions with the u modifier.'
);

// ---------------------------------------------------------------------------
// Constants.
// ---------------------------------------------------------------------------
$afpcs_constants = array();
$afpcs_add( $afpcs_constants, array( 'INTL_IDNA_VARIANT_2003' ), 'removed', '8.0', 'Use INTL_IDNA_VARIANT_UTS46.' );
$afpcs_add( $afpcs_constants, array( 'MB_OVERLOAD_MAIL', 'MB_OVERLOAD_STRING', 'MB_OVERLOAD_REGEX' ), 'removed', '8.0', 'Function overloading was removed. Call the mb_*() functions directly.' );
$afpcs_add( $afpcs_constants, array( 'FILTER_SANITIZE_MAGIC_QUOTES' ), 'removed', '8.0', 'Use FILTER_SANITIZE_ADD_SLASHES.' );
$afpcs_add( $afpcs_constants, array( 'FILTER_FLAG_SCHEME_REQUIRED', 'FILTER_FLAG_HOST_REQUIRED' ), 'removed', '8.0', 'Remove the flag. FILTER_VALIDATE_URL always requires a scheme and host.' );
$afpcs_add( $afpcs_constants, array( 'INPUT_REQUEST', 'INPUT_SESSION' ), 'removed', '8.0', 'Read $_REQUEST or $_SESSION directly.' );
$afpcs_add( $afpcs_constants, array( 'ASSERT_QUIET_EVAL' ), 'removed', '8.0', 'Remove the option.' );
$afpcs_add( $afpcs_constants, array( 'AI_IDN_ALLOW_UNASSIGNED', 'AI_IDN_USE_STD3_ASCII_RULES' ), 'removed', '8.0', 'Remove the flag.' );
$afpcs_add( $afpcs_constants, array( 'FILTER_SANITIZE_STRING', 'FILTER_SANITIZE_STRIPPED' ), 'deprecated', '8.1', 'Use sanitize_text_field(), or htmlspecialchars() for output.' );
$afpcs_add( $afpcs_constants, array( 'ASSERT_ACTIVE', 'ASSERT_BAIL', 'ASSERT_CALLBACK', 'ASSERT_EXCEPTION', 'ASSERT_WARNING' ), 'deprecated', '8.3', 'Remove the assert_options() call.' );
$afpcs_add( $afpcs_constants, array( 'MT_RAND_PHP' ), 'deprecated', '8.3', 'Use the default Mt19937 mode.' );
$afpcs_add( $afpcs_constants, array( 'E_STRICT' ), 'deprecated', '8.4', 'Remove E_STRICT. The error level no longer exists.' );
$afpcs_add( $afpcs_constants, array( 'CURLOPT_BINARYTRANSFER' ), 'deprecated', '8.4', 'Remove the option. It has had no effect since PHP 5.1.3.' );
$afpcs_add( $afpcs_constants, array( 'SUNFUNCS_RET_TIMESTAMP', 'SUNFUNCS_RET_STRING', 'SUNFUNCS_RET_DOUBLE' ), 'deprecated', '8.4', 'Use date_sun_info().' );
$afpcs_add( $afpcs_constants, array( 'DOM_PHP_ERR', 'SOAP_FUNCTIONS_ALL', 'MYSQLI_STORE_RESULT_COPY_DATA' ), 'deprecated', '8.4', 'Remove the constant.' );
$afpcs_add( $afpcs_constants, array( 'MYSQLI_REFRESH_GRANT', 'MYSQLI_REFRESH_LOG', 'MYSQLI_REFRESH_TABLES', 'MYSQLI_REFRESH_HOSTS', 'MYSQLI_REFRESH_STATUS', 'MYSQLI_REFRESH_THREADS', 'MYSQLI_REFRESH_SLAVE', 'MYSQLI_REFRESH_MASTER', 'MYSQLI_REFRESH_BACKUP_LOG' ), 'deprecated', '8.4', 'Run a SQL FLUSH command instead.' );
$afpcs_add( $afpcs_constants, array( 'DATE_RFC7231' ), 'deprecated', '8.5', 'Use the format string "D, d M Y H:i:s \G\M\T" with a UTC time.' );
$afpcs_add( $afpcs_constants, array( 'SORT_LOCALE_STRING' ), 'deprecated', '8.6', 'Use Collator::sort() from the intl extension.' );
$afpcs_add( $afpcs_constants, array( 'MB_ONIGURUMA_VERSION' ), 'deprecated', '8.6', 'Remove the constant. The mbregex functions are deprecated.' );

// ---------------------------------------------------------------------------
// PDO driver constants deprecated in PHP 8.5 (PDO::X becomes Pdo\Driver::X).
// ---------------------------------------------------------------------------
$afpcs_pdo = array();
foreach ( array( 'USE_BUFFERED_QUERY', 'LOCAL_INFILE', 'LOCAL_INFILE_DIRECTORY', 'INIT_COMMAND', 'MAX_BUFFER_SIZE', 'READ_DEFAULT_FILE', 'READ_DEFAULT_GROUP', 'COMPRESS', 'DIRECT_QUERY', 'FOUND_ROWS', 'IGNORE_SPACE', 'SSL_KEY', 'SSL_CERT', 'SSL_CA', 'SSL_CAPATH', 'SSL_CIPHER', 'SSL_VERIFY_SERVER_CERT', 'SERVER_PUBLIC_KEY', 'MULTI_STATEMENTS' ) as $afpcs_name ) {
	$afpcs_pdo[ 'MYSQL_ATTR_' . $afpcs_name ] = array(
		'deprecated' => '8.5',
		'fix'        => 'Use Pdo\Mysql::ATTR_' . $afpcs_name . '.',
	);
}
foreach ( array( 'ATTR_EXTENDED_RESULT_CODES', 'ATTR_OPEN_FLAGS', 'ATTR_READONLY_STATEMENT', 'DETERMINISTIC', 'OPEN_READONLY', 'OPEN_READWRITE', 'OPEN_CREATE' ) as $afpcs_name ) {
	$afpcs_pdo[ 'SQLITE_' . $afpcs_name ] = array(
		'deprecated' => '8.5',
		'fix'        => 'Use Pdo\Sqlite::' . $afpcs_name . '.',
	);
}
$afpcs_pdo['PGSQL_ATTR_DISABLE_PREPARES'] = array(
	'deprecated' => '8.5',
	'fix'        => 'Use Pdo\Pgsql::ATTR_DISABLE_PREPARES.',
);

return array(
	// Bump when the rules change. Stored with every scan result.
	'version'           => '2026.12.2',

	// PHP versions a site owner can check against.
	'targets'           => array( '8.1', '8.2', '8.3', '8.4', '8.5', '8.6' ),

	'functions'         => $afpcs_functions,

	// Whole families of functions from removed extensions.
	'function_prefixes' => array(
		'mssql_'  => array(
			'removed'   => '7.0',
			'extension' => 'mssql',
			'fix'       => 'The mssql extension was removed. Use PDO or sqlsrv.',
		),
		'mcrypt_' => array(
			'removed'   => '7.2',
			'extension' => 'mcrypt',
			'fix'       => 'The mcrypt extension was removed. Use OpenSSL or Sodium.',
		),
		'wddx_'   => array(
			'removed'   => '7.4',
			'extension' => 'wddx',
			'fix'       => 'The wddx extension was removed. Use JSON.',
		),
	),

	'constants'         => $afpcs_constants,

	'constant_prefixes' => array(
		'MHASH_'   => array(
			'deprecated' => '8.5',
			'fix'        => 'Use the hash_*() functions with an algorithm name.',
		),
		'GSLC_SSL' => array(
			'deprecated' => '8.5',
			'fix'        => 'Oracle Instant Client LDAP calls are deprecated.',
		),
	),

	'class_constants'   => array(
		'pdo' => $afpcs_pdo,
	),

	// Predefined variables. Keys include the dollar sign.
	'variables'         => array(
		'$php_errormsg'         => array(
			'removed' => '8.0',
			'fix'     => 'Use error_get_last().',
		),
		'$http_response_header' => array(
			'deprecated' => '8.5',
			'fix'        => 'Call http_get_last_response_headers().',
		),
	),

	// Language syntax. The engine has one detector per key.
	'syntax'            => array(
		'curly_offset'      => array(
			'removed' => '8.0',
			'title'   => 'Array or string offset with curly braces, such as $text{0}',
			'fix'     => 'Use square brackets: $text[0].',
		),
		'real_cast'         => array(
			'removed' => '8.0',
			'title'   => 'The (real) cast',
			'fix'     => 'Use (float).',
		),
		'unset_cast'        => array(
			'removed' => '8.0',
			'title'   => 'The (unset) cast',
			'fix'     => 'Use unset( $variable ) or assign null.',
		),
		'autoload_function' => array(
			'removed' => '8.0',
			'title'   => 'An __autoload() function',
			'fix'     => 'Register the autoloader with spl_autoload_register().',
		),
		'php4_constructor'  => array(
			'removed' => '8.0',
			'title'   => 'A constructor named after its class (PHP 4 style)',
			'fix'     => 'Rename the method to __construct(). From PHP 8.0 it no longer runs when the object is created.',
		),
		'dollar_brace'      => array(
			'deprecated' => '8.2',
			'title'      => 'String interpolation written as "${name}"',
			'fix'        => 'Write "{$name}" instead.',
		),
		'implicit_nullable' => array(
			'deprecated' => '8.4',
			'title'      => 'A typed parameter with a null default but no nullable type',
			'fix'        => 'Add a question mark to the type: ?Type $name = null.',
		),
		'noncanonical_cast' => array(
			'deprecated' => '8.5',
			'title'      => 'A long cast name: (boolean), (integer), (double) or (binary)',
			'fix'        => 'Use (bool), (int), (float) or (string).',
		),
		'backtick'          => array(
			'deprecated' => '8.5',
			'title'      => 'The backtick operator used to run a shell command',
			'fix'        => 'Call shell_exec() instead.',
		),
	),
);
