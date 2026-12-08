<?php
/**
 * Loads the rules file and answers questions about a rule.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rules lookup.
 *
 * A rule id is a string such as "function:each", "constant:E_STRICT",
 * "variable:$php_errormsg", "syntax:curly_offset",
 * "function_prefix:mysql_", "constant_prefix:MHASH_" or
 * "class_constant:pdo::MYSQL_ATTR_INIT_COMMAND".
 */
class AFPCS_Rules {

	/**
	 * Raw rules array.
	 *
	 * @var array
	 */
	private $rules;

	/**
	 * Constructor.
	 *
	 * @param array|null $rules Optional rules array, used by tests.
	 */
	public function __construct( $rules = null ) {
		if ( null === $rules ) {
			$rules = require dirname( __DIR__ ) . '/rules/rules.php';
		}
		$this->rules = $rules;
	}

	/**
	 * Raw rules.
	 *
	 * @return array
	 */
	public function all() {
		return $this->rules;
	}

	/**
	 * Rules data version.
	 *
	 * @return string
	 */
	public function version() {
		return isset( $this->rules['version'] ) ? (string) $this->rules['version'] : '0';
	}

	/**
	 * PHP versions that can be checked.
	 *
	 * @return string[]
	 */
	public function targets() {
		return isset( $this->rules['targets'] ) ? $this->rules['targets'] : array();
	}

	/**
	 * Find the rule data for a rule id.
	 *
	 * @param string $rule_id Rule id.
	 * @return array|null
	 */
	public function get( $rule_id ) {
		$parts = explode( ':', $rule_id, 2 );
		if ( 2 !== count( $parts ) ) {
			return null;
		}
		list( $type, $key ) = $parts;

		$map = array(
			'function'        => 'functions',
			'function_prefix' => 'function_prefixes',
			'constant'        => 'constants',
			'constant_prefix' => 'constant_prefixes',
			'variable'        => 'variables',
			'syntax'          => 'syntax',
		);

		if ( 'class_constant' === $type ) {
			$pair = explode( '::', $key, 2 );
			if ( 2 === count( $pair ) && isset( $this->rules['class_constants'][ $pair[0] ][ $pair[1] ] ) ) {
				return $this->rules['class_constants'][ $pair[0] ][ $pair[1] ];
			}
			return null;
		}

		if ( isset( $map[ $type ] ) && isset( $this->rules[ $map[ $type ] ][ $key ] ) ) {
			return $this->rules[ $map[ $type ] ][ $key ];
		}

		return null;
	}

	/**
	 * How serious a rule is for one PHP version.
	 *
	 * @param string $rule_id Rule id.
	 * @param string $target  PHP version, such as "8.4".
	 * @return string "error" (code stops working), "warning" (deprecated) or
	 *                "" (not a problem on that version).
	 */
	public function severity( $rule_id, $target ) {
		$rule = $this->get( $rule_id );
		if ( null === $rule ) {
			return '';
		}
		if ( isset( $rule['removed'] ) && version_compare( $target, $rule['removed'], '>=' ) ) {
			return 'error';
		}
		if ( isset( $rule['deprecated'] ) && version_compare( $target, $rule['deprecated'], '>=' ) ) {
			return 'warning';
		}
		return '';
	}

	/**
	 * Plain-language description of a rule.
	 *
	 * @param string $rule_id Rule id.
	 * @param string $subject The exact name found in the code (for prefix rules).
	 * @return array { title, since, kind, fix }
	 */
	public function describe( $rule_id, $subject = '' ) {
		$rule = $this->get( $rule_id );
		if ( null === $rule ) {
			return array(
				'title' => $rule_id,
				'since' => '',
				'kind'  => '',
				'fix'   => '',
			);
		}

		$parts = explode( ':', $rule_id, 2 );
		$type  = $parts[0];
		$key   = $parts[1];
		$name  = '' !== $subject ? $subject : $key;

		if ( isset( $rule['title'] ) ) {
			$title = $rule['title'];
		} elseif ( 'function' === $type || 'function_prefix' === $type ) {
			$title = 'The ' . $name . '() function';
			if ( ! empty( $rule['no_args'] ) ) {
				$title .= ' called without arguments';
			}
			if ( ! empty( $rule['arg_contains'] ) ) {
				$title .= ' called with ' . $rule['arg_contains'];
			}
		} elseif ( 'variable' === $type ) {
			$title = 'The ' . $name . ' variable';
		} elseif ( 'class_constant' === $type ) {
			$pair  = explode( '::', $key, 2 );
			$title = 'The PDO::' . $pair[1] . ' constant';
		} else {
			$title = 'The ' . $name . ' constant';
		}

		$kind = isset( $rule['removed'] ) ? 'removed' : 'deprecated';

		return array(
			'title' => $title,
			'since' => $rule[ $kind ],
			'kind'  => $kind,
			'fix'   => isset( $rule['fix'] ) ? $rule['fix'] : '',
		);
	}
}
