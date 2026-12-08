<?php
/**
 * Scans one PHP file for code that breaks or is deprecated on newer PHP.
 *
 * The scanner reads the file as tokens (PHP's own tokenizer). It never runs
 * the code. It works the same on PHP 7.2 to 8.6, so a site can be checked
 * before it is upgraded.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single-file scanner. No WordPress functions are used here.
 */
class AFPCS_File_Scanner {

	/**
	 * Files larger than this are skipped and reported, not scanned.
	 */
	const MAX_FILE_BYTES = 1572864; // 1.5 MB.

	/**
	 * Stop collecting findings for one file after this many.
	 */
	const MAX_FINDINGS_PER_FILE = 200;

	/**
	 * Rules array.
	 *
	 * @var array
	 */
	private $rules;

	/**
	 * Token id to token name cache.
	 *
	 * @var array
	 */
	private $names = array();

	/**
	 * Rough memory needed to scan a file, in bytes per byte of source.
	 * Measured on PHP 7.4, the most expensive version, with a safety margin.
	 */
	const MEMORY_PER_SOURCE_BYTE = 64;

	/**
	 * The tokens of the file being scanned, without whitespace and comments.
	 * Kept as four flat lists (not one list of arrays) to use far less memory.
	 *
	 * @var string[]
	 */
	private $t_name = array();

	/**
	 * Token texts.
	 *
	 * @var string[]
	 */
	private $t_text = array();

	/**
	 * Token line numbers.
	 *
	 * @var int[]
	 */
	private $t_line = array();

	/**
	 * True when a token touches the one before it (no space or comment).
	 *
	 * @var bool[]
	 */
	private $t_glued = array();

	/**
	 * Position of the token being looked at, for add().
	 *
	 * @var int
	 */
	private $k_now = 0;

	/**
	 * Current { } depth, for add().
	 *
	 * @var int
	 */
	private $depth = 0;

	/**
	 * Depths of open blocks that only run on older PHP, such as the body of
	 * if ( PHP_VERSION_ID < 80000 ). Findings inside are marked guarded.
	 *
	 * @var int[]
	 */
	private $old_php_blocks = array();

	/**
	 * Source lines of the file being scanned.
	 *
	 * @var string[]|null
	 */
	private $lines = null;

	/**
	 * Raw source of the file being scanned.
	 *
	 * @var string
	 */
	private $source = '';

	/**
	 * Findings for the file being scanned.
	 *
	 * @var array
	 */
	private $findings = array();

	/**
	 * Tokens that can come right before a name without it being a call to a
	 * global function or a use of a global constant.
	 *
	 * @var array
	 */
	private static $not_a_use = array(
		'T_OBJECT_OPERATOR'          => true,
		'T_NULLSAFE_OBJECT_OPERATOR' => true,
		'T_DOUBLE_COLON'             => true,
		'T_FUNCTION'                 => true,
		'T_NEW'                      => true,
		'T_CONST'                    => true,
		'T_CLASS'                    => true,
		'T_INTERFACE'                => true,
		'T_TRAIT'                    => true,
		'T_ENUM'                     => true,
		'T_EXTENDS'                  => true,
		'T_IMPLEMENTS'               => true,
		'T_INSTANCEOF'               => true,
		'T_NAMESPACE'                => true,
		'T_USE'                      => true,
		'T_INSTEADOF'                => true,
		'T_AS'                       => true,
		'T_GOTO'                     => true,
	);

	/**
	 * Tokens that can be a parameter type.
	 *
	 * @var array
	 */
	private static $type_tokens = array(
		'T_STRING'               => true,
		'T_ARRAY'                => true,
		'T_CALLABLE'             => true,
		'T_STATIC'               => true,
		'T_NAME_QUALIFIED'       => true,
		'T_NAME_FULLY_QUALIFIED' => true,
		'T_NAME_RELATIVE'        => true,
	);

	/**
	 * Constructor.
	 *
	 * @param array $rules Rules array from AFPCS_Rules::all().
	 */
	public function __construct( array $rules ) {
		$this->rules = $rules;
	}

	/**
	 * Scan a file on disk.
	 *
	 * @param string $path Absolute path.
	 * @return array {
	 *     @type array  $findings List of array( rule, name, line, code ).
	 *     @type array  $defines  Global functions this file defines that a rule covers.
	 *     @type array  $guards   Names this file checks with function_exists() or defined().
	 *     @type string $skipped  Empty, or the reason the file was not scanned.
	 * }
	 */
	public function scan_file( $path ) {
		$empty = array(
			'findings' => array(),
			'defines'  => array(),
			'guards'   => array(),
			'skipped'  => '',
		);

		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			$empty['skipped'] = 'unreadable';
			return $empty;
		}

		$size = filesize( $path );
		if ( false === $size || $size > self::MAX_FILE_BYTES ) {
			$empty['skipped'] = 'too_large';
			return $empty;
		}

		// Never risk running out of memory: skip the file and say so.
		$free = self::free_memory();
		if ( $free >= 0 && $size * self::MEMORY_PER_SOURCE_BYTE + 2097152 > $free ) {
			$empty['skipped'] = 'low_memory';
			return $empty;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, read only.
		$source = file_get_contents( $path );
		if ( false === $source ) {
			$empty['skipped'] = 'unreadable';
			return $empty;
		}

		return $this->scan_source( $source );
	}

	/**
	 * Memory still available to PHP, in bytes. Returns -1 when there is no limit.
	 *
	 * @return int
	 */
	public static function free_memory() {
		$limit = trim( (string) ini_get( 'memory_limit' ) );
		if ( '' === $limit || '-1' === $limit ) {
			return -1;
		}

		$bytes = (int) $limit;
		$unit  = strtolower( substr( $limit, -1 ) );
		if ( 'g' === $unit ) {
			$bytes *= 1073741824;
		} elseif ( 'm' === $unit ) {
			$bytes *= 1048576;
		} elseif ( 'k' === $unit ) {
			$bytes *= 1024;
		}

		return max( 0, $bytes - memory_get_usage( true ) );
	}

	/**
	 * Scan PHP source code.
	 *
	 * @param string $source PHP source.
	 * @return array Same shape as scan_file().
	 */
	public function scan_source( $source ) {
		$result = array(
			'findings' => array(),
			'defines'  => array(),
			'guards'   => array(),
			'skipped'  => '',
		);

		if ( false === strpos( $source, '<?' ) ) {
			return $result;
		}

		$this->source   = $source;
		$this->lines    = null;
		$this->findings = array();
		$this->tokenize( $source );

		$defines = array();
		$guards  = array();

		$brace         = 0;      // Current { } depth.
		$paren         = 0;      // Current ( ) depth.
		$params_level  = 0;      // Paren depth of the parameter list we are inside, or 0.
		$expect_params = false;  // True between "function" and its "(".
		$pending_class = null;   // Class name waiting for its "{".
		$classes       = array(); // Stack of open classes.
		$has_namespace = false;
		$in_backtick   = false;
		$php4_found    = array(); // Possible PHP 4 constructors, checked at the end.
		$old_open_at   = -1;      // Token index of a "{" that opens an older-PHP-only block.
		$new_blocks    = array(); // Depths of if ( PHP_VERSION_ID >= ... ) bodies; their else is older-PHP-only.

		$this->old_php_blocks = array();
		$this->depth          = 0;

		$count = count( $this->t_name );

		for ( $k = 0; $k < $count; $k++ ) {
			if ( count( $this->findings ) >= self::MAX_FINDINGS_PER_FILE ) {
				break;
			}

			$name        = $this->t_name[ $k ];
			$text        = $this->t_text[ $k ];
			$line        = $this->t_line[ $k ];
			$this->k_now = $k;

			switch ( $name ) {
				case 'T_IF':
				case 'T_ELSEIF':
					$gate = $this->version_gate( $k );
					if ( $gate ) {
						if ( 'old' === $gate[0] ) {
							$old_open_at = $gate[1];
						} else {
							$new_blocks[] = $brace + 1;
						}
					}
					break;

				case '{':
				case 'T_CURLY_OPEN':
				case 'T_DOLLAR_OPEN_CURLY_BRACES':
					++$brace;
					$this->depth = $brace;
					if ( $k === $old_open_at ) {
						$this->old_php_blocks[] = $brace;
						$old_open_at            = -1;
					}
					if ( '{' === $name && null !== $pending_class ) {
						$classes[]     = array(
							'name'      => $pending_class,
							'depth'     => $brace,
							'construct' => false,
							'php4_line' => 0,
						);
						$pending_class = null;
					}
					if ( 'T_DOLLAR_OPEN_CURLY_BRACES' === $name ) {
						$this->add( 'syntax:dollar_brace', '', $line );
					}
					break;

				case '}':
					--$brace;
					$this->depth = $brace;
					if ( $this->old_php_blocks && $brace < end( $this->old_php_blocks ) ) {
						array_pop( $this->old_php_blocks );
					}
					if ( $new_blocks && $brace < end( $new_blocks ) ) {
						array_pop( $new_blocks );
						// if ( PHP_VERSION_ID >= 80000 ) { ... } else { only older PHP }
						$after = $this->at( $k + 1 );
						$open  = $this->at( $k + 2 );
						if ( $after && 'T_ELSE' === $after[0] && $open && '{' === $open[0] ) {
							$old_open_at = $k + 2;
						}
					}
					if ( $classes ) {
						$top = $classes[ count( $classes ) - 1 ];
						if ( $top['depth'] > $brace ) {
							array_pop( $classes );
							if ( $top['php4_line'] && ! $top['construct'] ) {
								$php4_found[] = $top['php4_line'];
							}
						}
					}
					break;

				case '(':
					++$paren;
					if ( $expect_params ) {
						$params_level  = $paren;
						$expect_params = false;
					}
					break;

				case ')':
					if ( $params_level && $paren === $params_level ) {
						$params_level = 0;
					}
					--$paren;
					break;

				case ';':
					$expect_params = false;
					break;

				case '`':
					if ( ! $in_backtick ) {
						$this->add( 'syntax:backtick', '', $line );
					}
					$in_backtick = ! $in_backtick;
					break;

				case 'T_NAMESPACE':
					$next = $this->at( $k + 1 );
					if ( ! $next || 'T_NS_SEPARATOR' !== $next[0] ) {
						$has_namespace = true;
					}
					break;

				case 'T_CLASS':
				case 'T_INTERFACE':
				case 'T_TRAIT':
				case 'T_ENUM':
					$prev = $this->at( $k - 1 );
					if ( $prev && 'T_DOUBLE_COLON' === $prev[0] ) {
						break; // Foo::class.
					}
					$next          = $this->at( $k + 1 );
					$pending_class = ( $next && 'T_STRING' === $next[0] ) ? $next[1] : '';
					break;

				case 'T_FN':
					$expect_params = true;
					break;

				case 'T_FUNCTION':
					$expect_params = true;
					$offset        = 1;
					$next          = $this->at( $k + $offset );
					if ( $next && '&' === $next[1] ) {
						++$offset;
						$next = $this->at( $k + $offset );
					}
					if ( ! $next || 'T_STRING' !== $next[0] ) {
						break; // A closure, or a "use function" import.
					}
					$prev = $this->at( $k - 1 );
					if ( $prev && 'T_USE' === $prev[0] ) {
						break;
					}
					$fn_name  = $next[1];
					$fn_lower = strtolower( $fn_name );

					if ( ! $classes ) {
						if ( '__autoload' === $fn_lower ) {
							$this->add( 'syntax:autoload_function', '', $line );
						}
						if ( $this->function_rule( $fn_lower ) ) {
							$defines[ $fn_lower ] = true;
						}
					} else {
						$top_index = count( $classes ) - 1;
						if ( $brace === $classes[ $top_index ]['depth'] ) {
							if ( '__construct' === $fn_lower ) {
								$classes[ $top_index ]['construct'] = true;
							} elseif ( '' !== $classes[ $top_index ]['name'] && strtolower( $classes[ $top_index ]['name'] ) === $fn_lower ) {
								$classes[ $top_index ]['php4_line'] = $line;
							}
						}
					}
					break;

				case 'T_DOUBLE_CAST':
				case 'T_BOOL_CAST':
				case 'T_INT_CAST':
				case 'T_STRING_CAST':
					$cast = strtolower( preg_replace( '/\s+/', '', $text ) );
					if ( '(real)' === $cast ) {
						$this->add( 'syntax:real_cast', '', $line );
					} elseif ( in_array( $cast, array( '(boolean)', '(integer)', '(double)', '(binary)' ), true ) ) {
						$this->add( 'syntax:noncanonical_cast', $cast, $line );
					}
					break;

				case 'T_UNSET_CAST':
					$this->add( 'syntax:unset_cast', '', $line );
					break;

				case 'T_CONSTANT_ENCAPSED_STRING':
					// function_exists( 'name' ) and defined( 'NAME' ) guards.
					$prev = $this->at( $k - 1 );
					$call = $this->at( $k - 2 );
					if ( $prev && '(' === $prev[0] && $call && ( 'T_STRING' === $call[0] || 'T_NAME_FULLY_QUALIFIED' === $call[0] ) ) {
						// \extension_loaded( 'x' ) counts the same as extension_loaded( 'x' ).
						$guard_fn = strtolower( ltrim( $call[1], '\\' ) );
						$literal  = trim( $text, '\'"' );
						if ( 'function_exists' === $guard_fn || 'is_callable' === $guard_fn ) {
							$guards[ 'f:' . strtolower( ltrim( $literal, '\\' ) ) ] = true;
						} elseif ( 'extension_loaded' === $guard_fn ) {
							$guards[ 'e:' . strtolower( $literal ) ] = true;
						} elseif ( 'defined' === $guard_fn ) {
							$guards[ 'c:' . $literal ] = true;
						}
					}
					break;

				case 'T_VARIABLE':
					$this->check_variable( $k, $paren, $params_level );
					break;

				case 'T_STRING':
				case 'T_NAME_FULLY_QUALIFIED':
					// $wpdb->use_mysqli: code that picks the old mysql functions only
					// when WordPress is not on mysqli, which never happens on PHP 7+.
					if ( 'use_mysqli' === strtolower( $text ) ) {
						$prev = $this->at( $k - 1 );
						if ( $prev && ( 'T_OBJECT_OPERATOR' === $prev[0] || 'T_NULLSAFE_OBJECT_OPERATOR' === $prev[0] ) ) {
							$guards['e:mysql'] = true;
						}
					}
					$this->check_name( $k );
					break;
			}
		}

		// Classes still open at the end of the file (unbalanced braces).
		foreach ( $classes as $open ) {
			if ( $open['php4_line'] && ! $open['construct'] ) {
				$php4_found[] = $open['php4_line'];
			}
		}

		// A method named after its class is only a constructor outside namespaces.
		if ( ! $has_namespace ) {
			foreach ( $php4_found as $php4_line ) {
				$this->add( 'syntax:php4_constructor', '', $php4_line );
			}
		}

		$result['findings'] = $this->findings;
		$result['defines']  = array_keys( $defines );
		$result['guards']   = array_keys( $guards );

		// Free memory before the next file.
		$this->t_name   = array();
		$this->t_text   = array();
		$this->t_line   = array();
		$this->t_glued  = array();
		$this->lines    = null;
		$this->source   = '';
		$this->findings = array();

		return $result;
	}

	/**
	 * Turn the source into normalised tokens.
	 *
	 * @param string $source PHP source.
	 */
	private function tokenize( $source ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Old code can make the tokenizer emit notices.
		$raw     = @token_get_all( $source );
		$t_name  = array();
		$t_text  = array();
		$t_line  = array();
		$t_glued = array();
		$line    = 1;
		$glued   = false;
		$total   = count( $raw );

		for ( $index = 0; $index < $total; $index++ ) {
			$token = $raw[ $index ];
			// Release each raw token as soon as it is read, to keep memory low.
			unset( $raw[ $index ] );

			if ( is_array( $token ) ) {
				$id = $token[0];
				if ( ! isset( $this->names[ $id ] ) ) {
					$this->names[ $id ] = token_name( $id );
				}
				$name = $this->names[ $id ];
				$line = $token[2];

				if ( 'T_WHITESPACE' === $name || 'T_COMMENT' === $name || 'T_DOC_COMMENT' === $name ) {
					$glued = false;
					continue;
				}

				// PHP 8.1+ splits "&" into two named tokens. Treat both as "&".
				if ( 'T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG' === $name || 'T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG' === $name ) {
					$name = '&';
				}

				$t_name[] = $name;
				// Long text (HTML, big strings) is never inspected: do not keep it.
				$t_text[] = isset( $token[1][200] ) ? '' : $token[1];
				$t_line[] = $line;
			} else {
				$t_name[] = $token;
				$t_text[] = $token;
				$t_line[] = $line;
			}

			$t_glued[] = $glued;
			$glued     = true;
		}

		$this->t_name  = $t_name;
		$this->t_text  = $t_text;
		$this->t_line  = $t_line;
		$this->t_glued = $t_glued;
	}

	/**
	 * Token at position $k as array( name, text, line ), or null.
	 *
	 * @param int $k Position in the token list.
	 * @return array|null
	 */
	private function at( $k ) {
		if ( $k < 0 || ! isset( $this->t_name[ $k ] ) ) {
			return null;
		}
		return array( $this->t_name[ $k ], $this->t_text[ $k ], $this->t_line[ $k ] );
	}

	/**
	 * Record a finding.
	 *
	 * @param string $rule_id Rule id.
	 * @param string $subject Exact name found in the code.
	 * @param int    $line    Line number.
	 * @param string $ext     PHP extension the code needs, when the rule names one.
	 */
	private function add( $rule_id, $subject, $line, $ext = '' ) {
		if ( null === $this->lines ) {
			$this->lines = preg_split( '/\r\n|\n|\r/', $this->source );
		}
		$code = isset( $this->lines[ $line - 1 ] ) ? trim( $this->lines[ $line - 1 ] ) : '';
		if ( strlen( $code ) > 160 ) {
			$code = substr( $code, 0, 157 ) . '...';
		}

		$finding = array(
			'rule' => $rule_id,
			'name' => $subject,
			'line' => (int) $line,
			'code' => $code,
		);
		if ( '' !== $ext ) {
			$finding['ext'] = $ext;
		}
		if ( $this->old_php_blocks || ( 0 === strpos( $rule_id, 'constant:' ) && $this->in_defined_fallback() ) ) {
			$finding['guarded'] = true;
		}

		$this->findings[] = $finding;
	}

	/**
	 * Does the "if" or "elseif" at $k test for an older or a newer PHP version?
	 *
	 * Recognises PHP_VERSION_ID compared with a number, and
	 * version_compare( PHP_VERSION, '...', '<' ) style calls.
	 *
	 * @param int $k Position of the T_IF or T_ELSEIF token.
	 * @return array|null array( 'old', index of the "{" ) when the body only runs
	 *                    on older PHP, array( 'new', 0 ) when it only runs on
	 *                    newer PHP (so its else is older-PHP-only), or null.
	 */
	private function version_gate( $k ) {
		$open = $this->at( $k + 1 );
		if ( ! $open || '(' !== $open[0] ) {
			return null;
		}

		// Find the matching ")" of the condition.
		$level = 0;
		$end   = -1;
		$limit = min( count( $this->t_name ), $k + 60 );
		for ( $i = $k + 1; $i < $limit; $i++ ) {
			if ( '(' === $this->t_name[ $i ] ) {
				++$level;
			} elseif ( ')' === $this->t_name[ $i ] ) {
				--$level;
				if ( 0 === $level ) {
					$end = $i;
					break;
				}
			}
		}
		if ( $end < 0 ) {
			return null;
		}

		$id_at   = -1;
		$op_at   = -1;
		$op      = '';
		$compare = false;
		$and     = false;
		for ( $i = $k + 2; $i < $end; $i++ ) {
			$name = $this->t_name[ $i ];
			$text = $this->t_text[ $i ];
			$bare = strtolower( ltrim( $text, '\\' ) );

			if ( 'T_BOOLEAN_OR' === $name || 'T_LOGICAL_OR' === $name || '!' === $name || '?' === $name ) {
				return null; // Too clever to judge safely.
			}
			if ( 'T_BOOLEAN_AND' === $name || 'T_LOGICAL_AND' === $name ) {
				$and = true;
			} elseif ( 'php_version_id' === $bare ) {
				$id_at = $i;
			} elseif ( 'version_compare' === $bare ) {
				$compare = true;
			} elseif ( '<' === $name || '>' === $name || 'T_IS_SMALLER_OR_EQUAL' === $name || 'T_IS_GREATER_OR_EQUAL' === $name ) {
				if ( '' !== $op ) {
					return null;
				}
				$op    = 'T_IS_SMALLER_OR_EQUAL' === $name ? '<' : ( 'T_IS_GREATER_OR_EQUAL' === $name ? '>' : $name );
				$op_at = $i;
			} elseif ( $compare && 'T_CONSTANT_ENCAPSED_STRING' === $name ) {
				$literal = strtolower( trim( $text, '\'"' ) );
				if ( in_array( $literal, array( '<', '<=', 'lt', 'le' ), true ) ) {
					$op = '<';
				} elseif ( in_array( $literal, array( '>', '>=', 'gt', 'ge' ), true ) ) {
					$op = '>';
				}
			}
		}

		if ( '' === $op ) {
			return null;
		}

		if ( $compare ) {
			// Only version_compare( PHP_VERSION, 'x', op ), with PHP_VERSION first.
			$first = '';
			for ( $i = $k + 2; $i < $end; $i++ ) {
				if ( 'version_compare' === strtolower( ltrim( $this->t_text[ $i ], '\\' ) ) ) {
					$arg = $this->at( $i + 2 );
					if ( $arg && 'T_NS_SEPARATOR' === $arg[0] ) {
						$arg = $this->at( $i + 3 ); // \PHP_VERSION on PHP 7.
					}
					$first = $arg ? strtolower( ltrim( $arg[1], '\\' ) ) : '';
					break;
				}
			}
			if ( 'php_version' !== $first && 'phpversion' !== $first ) {
				return null;
			}
			$older = '<' === $op;
		} elseif ( $id_at >= 0 && $op_at >= 0 ) {
			// PHP_VERSION_ID < 80000, or 80000 > PHP_VERSION_ID.
			$older = ( '<' === $op ) === ( $id_at < $op_at );
		} else {
			return null;
		}

		if ( $older ) {
			$body = $this->at( $end + 1 );
			// With &&, the body still only runs on older PHP.
			return ( $body && '{' === $body[0] ) ? array( 'old', $end + 1 ) : null;
		}

		// With &&, the else can run on newer PHP too, so it proves nothing.
		return $and ? null : array( 'new', 0 );
	}

	/**
	 * Is the current token the fallback of defined( 'X' ) ? X : OLD ?
	 *
	 * @return bool
	 */
	private function in_defined_fallback() {
		$colon    = false;
		$question = false;
		$stop     = max( 0, $this->k_now - 40 );
		for ( $i = $this->k_now - 1; $i >= $stop; $i-- ) {
			$name = $this->t_name[ $i ];
			if ( ';' === $name || '{' === $name || '}' === $name ) {
				return false;
			}
			if ( ':' === $name && ! $question ) {
				$colon = true;
			} elseif ( '?' === $name && $colon ) {
				$question = true;
			} elseif ( $question && 'defined' === strtolower( ltrim( $this->t_text[ $i ], '\\' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Rule id for a global function name, or an empty string.
	 *
	 * @param string $lower Lower-case function name.
	 * @return string
	 */
	private function function_rule( $lower ) {
		if ( isset( $this->rules['functions'][ $lower ] ) ) {
			return 'function:' . $lower;
		}
		if ( ! empty( $this->rules['function_prefixes'] ) ) {
			foreach ( $this->rules['function_prefixes'] as $prefix => $unused ) {
				if ( 0 === strncmp( $lower, $prefix, strlen( $prefix ) ) ) {
					return 'function_prefix:' . $prefix;
				}
			}
		}
		return '';
	}

	/**
	 * Rule id for a global constant name, or an empty string.
	 *
	 * @param string $name Constant name, exact case.
	 * @return string
	 */
	private function constant_rule( $name ) {
		if ( isset( $this->rules['constants'][ $name ] ) ) {
			return 'constant:' . $name;
		}
		if ( ! empty( $this->rules['constant_prefixes'] ) ) {
			foreach ( $this->rules['constant_prefixes'] as $prefix => $unused ) {
				if ( 0 === strncmp( $name, $prefix, strlen( $prefix ) ) ) {
					return 'constant_prefix:' . $prefix;
				}
			}
		}
		return '';
	}

	/**
	 * Check a name token: a function call, a constant or a class constant.
	 *
	 * @param int $k Position in the significant-token list.
	 */
	private function check_name( $k ) {
		$token = $this->at( $k );
		$name  = $token[1];
		$line  = $token[2];
		$back  = 1;

		if ( 'T_NAME_FULLY_QUALIFIED' === $token[0] ) {
			$name = substr( $name, 1 );
			if ( false !== strpos( $name, '\\' ) ) {
				return; // A namespaced name, not a PHP built-in.
			}
		} else {
			// PHP 7 gives "\name" as two tokens.
			$prev = $this->at( $k - 1 );
			if ( $prev && 'T_NS_SEPARATOR' === $prev[0] ) {
				$before = $this->at( $k - 2 );
				if ( $before && ( 'T_STRING' === $before[0] || 'T_NAMESPACE' === $before[0] ) ) {
					return; // Part of a namespaced name.
				}
				$back = 2;
			}
		}

		$prev = $this->at( $k - $back );
		if ( $prev ) {
			if ( isset( self::$not_a_use[ $prev[0] ] ) ) {
				return;
			}
			if ( '&' === $prev[0] ) {
				$before = $this->at( $k - $back - 1 );
				if ( $before && 'T_FUNCTION' === $before[0] ) {
					return; // A function that returns by reference.
				}
			}
		}

		$next = $this->at( $k + 1 );
		if ( ! $next ) {
			return;
		}

		// A PHP 7 namespaced name: this token is only its first part.
		if ( 'T_NS_SEPARATOR' === $next[0] ) {
			return;
		}

		if ( '(' === $next[0] ) {
			$lower   = strtolower( $name );
			$rule_id = $this->function_rule( $lower );
			if ( '' === $rule_id ) {
				return;
			}
			$rule = 0 === strpos( $rule_id, 'function:' )
				? $this->rules['functions'][ $lower ]
				: $this->rules['function_prefixes'][ substr( $rule_id, 16 ) ];

			if ( ! empty( $rule['no_args'] ) ) {
				$after = $this->at( $k + 2 );
				if ( ! $after || ')' !== $after[0] ) {
					return;
				}
			}
			if ( ! empty( $rule['arg_contains'] ) && ! $this->call_contains( $k + 1, $rule['arg_contains'] ) ) {
				return;
			}

			$this->add( $rule_id, $lower, $line, isset( $rule['extension'] ) ? $rule['extension'] : '' );
			return;
		}

		if ( 'T_DOUBLE_COLON' === $next[0] ) {
			$class = strtolower( $name );
			$const = $this->at( $k + 2 );
			if ( $const && 'T_STRING' === $const[0] && isset( $this->rules['class_constants'][ $class ][ $const[1] ] ) ) {
				$this->add( 'class_constant:' . $class . '::' . $const[1], $const[1], $line );
			}
			return;
		}

		// A type hint such as "E_STRICT $value" is not a constant.
		if ( 'T_VARIABLE' === $next[0] ) {
			return;
		}

		$rule_id = $this->constant_rule( $name );
		if ( '' !== $rule_id ) {
			$this->add( $rule_id, $name, $line );
			return;
		}

		// PHP 8 reads the old real cast as three tokens: a bracket, the name "real", a bracket.
		if ( 'real' === strtolower( $name ) && ')' === $next[0] && $prev && '(' === $prev[0] ) {
			$before = $this->at( $k - 2 );
			$after  = $this->at( $k + 2 );
			$starts = array( 'T_VARIABLE', 'T_LNUMBER', 'T_DNUMBER', 'T_CONSTANT_ENCAPSED_STRING', 'T_STRING', '(' );
			$calls  = array( 'T_STRING', 'T_VARIABLE', ')', ']' );
			if ( $after && in_array( $after[0], $starts, true ) && ( ! $before || ! in_array( $before[0], $calls, true ) ) ) {
				$this->add( 'syntax:real_cast', '', $line );
			}
		}
	}

	/**
	 * Does the argument list that opens at position $open contain a name?
	 *
	 * @param int    $open   Position of the "(" in the significant-token list.
	 * @param string $needle Constant name to look for.
	 * @return bool
	 */
	private function call_contains( $open, $needle ) {
		$depth = 0;
		$count = count( $this->t_name );
		for ( $k = $open; $k < $count; $k++ ) {
			$token = $this->at( $k );
			if ( '(' === $token[0] ) {
				++$depth;
			} elseif ( ')' === $token[0] ) {
				--$depth;
				if ( 0 === $depth ) {
					return false;
				}
			} elseif ( $needle === $token[1] || '\\' . $needle === $token[1] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check a variable token.
	 *
	 * @param int $k            Position in the token list.
	 * @param int $paren        Current paren depth.
	 * @param int $params_level Paren depth of the open parameter list, or 0.
	 */
	private function check_variable( $k, $paren, $params_level ) {
		$text = $this->t_text[ $k ];
		$line = $this->t_line[ $k ];
		$prev = $this->at( $k - 1 );
		$next = $this->at( $k + 1 );

		// Removed or deprecated predefined variables.
		if ( isset( $this->rules['variables'][ $text ] ) && ( ! $prev || 'T_DOUBLE_COLON' !== $prev[0] ) ) {
			$this->add( 'variable:' . $text, $text, $line );
		}

		// $text{0}: the brace must touch the variable, with no space.
		if ( $next && '{' === $next[0] && ! empty( $this->t_glued[ $k + 1 ] ) ) {
			$inside = $this->at( $k + 2 );
			$hook   = $inside && 'T_STRING' === $inside[0] && in_array( strtolower( $inside[1] ), array( 'get', 'set' ), true );
			if ( ! $hook ) {
				$this->add( 'syntax:curly_offset', '', $line );
			}
		}

		// function ( Type $name = null ) without "?".
		if ( $params_level && $paren === $params_level && $next && '=' === $next[0] ) {
			$value = $this->at( $k + 2 );
			if ( $value && in_array( strtolower( $value[1] ), array( 'null', '\\null' ), true ) ) {
				$this->check_implicit_nullable( $k, $line );
			}
		}
	}

	/**
	 * Report a typed parameter that defaults to null without a nullable type.
	 *
	 * @param int $k    Position of the variable in the significant-token list.
	 * @param int $line Line number.
	 */
	private function check_implicit_nullable( $k, $line ) {
		$pos  = $k - 1;
		$type = $this->at( $pos );

		// Skip "&" (by reference) and "..." between the type and the variable.
		while ( $type && ( '&' === $type[0] || 'T_ELLIPSIS' === $type[0] ) ) {
			--$pos;
			$type = $this->at( $pos );
		}

		if ( ! $type || ! isset( self::$type_tokens[ $type[0] ] ) ) {
			return; // No type at all.
		}

		$lower = strtolower( ltrim( $type[1], '\\' ) );
		if ( 'mixed' === $lower || 'null' === $lower ) {
			return;
		}

		// Walk back over the rest of a PHP 7 namespaced type name.
		--$pos;
		$before = $this->at( $pos );
		while ( $before && ( 'T_NS_SEPARATOR' === $before[0] || 'T_STRING' === $before[0] ) ) {
			--$pos;
			$before = $this->at( $pos );
		}

		if ( $before && in_array( $before[0], array( '?', '|', '&' ), true ) ) {
			return; // Already nullable, or a union that we do not judge.
		}

		$this->add( 'syntax:implicit_nullable', '', $line );
	}
}
