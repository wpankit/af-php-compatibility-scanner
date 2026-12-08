<?php
/**
 * Turns a stored scan result into what the report shows for one PHP version.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report builder. Needs no WordPress.
 */
class AFPCS_Report {

	/**
	 * Rules lookup.
	 *
	 * @var AFPCS_Rules
	 */
	private $rules;

	/**
	 * Constructor.
	 *
	 * @param AFPCS_Rules $rules Rules lookup.
	 */
	public function __construct( AFPCS_Rules $rules ) {
		$this->rules = $rules;
	}

	/**
	 * Count the findings that matter for one PHP version.
	 *
	 * @param array  $result Component result from the scan runner.
	 * @param string $target PHP version, such as "8.4".
	 * @return array { errors, warnings, guarded }
	 */
	public function counts( array $result, $target ) {
		$counts = array(
			'errors'   => 0,
			'warnings' => 0,
			'guarded'  => 0,
		);

		foreach ( $result['findings'] as $finding ) {
			$severity = $this->rules->severity( $finding['rule'], $target );
			if ( '' === $severity ) {
				continue;
			}
			if ( ! empty( $finding['guarded'] ) ) {
				++$counts['guarded'];
			} elseif ( 'error' === $severity ) {
				++$counts['errors'];
			} else {
				++$counts['warnings'];
			}
		}

		return $counts;
	}

	/**
	 * Findings for one PHP version, grouped by problem.
	 *
	 * Order: problems that break the code, then deprecations, then the ones
	 * the code already guards against. Inside each, the most frequent first.
	 *
	 * @param array  $result Component result from the scan runner.
	 * @param string $target PHP version, such as "8.4".
	 * @return array List of array( severity, guarded, title, kind, since, fix, items ).
	 *               Each item is array( file, line, code ).
	 */
	public function groups( array $result, $target ) {
		$groups = array();
		$seen   = array();

		foreach ( $result['findings'] as $finding ) {
			$severity = $this->rules->severity( $finding['rule'], $target );
			if ( '' === $severity ) {
				continue;
			}

			$guarded = ! empty( $finding['guarded'] );
			$key     = $severity . '|' . ( $guarded ? '1' : '0' ) . '|' . $finding['rule'] . '|' . $finding['name'];

			if ( ! isset( $groups[ $key ] ) ) {
				$info = $this->rules->describe( $finding['rule'], $finding['name'] );
				$rule = $this->rules->get( $finding['rule'] );
				$kind = 'error' === $severity ? 'removed' : 'deprecated';

				$groups[ $key ] = array(
					'severity' => $severity,
					'guarded'  => $guarded,
					'title'    => $info['title'],
					'kind'     => $kind,
					'since'    => isset( $rule[ $kind ] ) ? (string) $rule[ $kind ] : (string) $info['since'],
					'fix'      => $info['fix'],
					'items'    => array(),
				);
			}

			// The same problem twice on one line (two parameters, say) is one place.
			$place = $finding['file'] . ':' . (int) $finding['line'];
			if ( isset( $seen[ $key ][ $place ] ) ) {
				continue;
			}
			$seen[ $key ][ $place ] = true;

			$groups[ $key ]['items'][] = array(
				'file' => $finding['file'],
				'line' => (int) $finding['line'],
				'code' => isset( $finding['code'] ) ? (string) $finding['code'] : '',
			);
		}

		$groups = array_values( $groups );
		usort( $groups, array( $this, 'compare_groups' ) );

		return $groups;
	}

	/**
	 * Sort order for groups.
	 *
	 * @param array $a Group.
	 * @param array $b Group.
	 * @return int
	 */
	private function compare_groups( array $a, array $b ) {
		$rank_a = $this->rank( $a );
		$rank_b = $this->rank( $b );
		if ( $rank_a !== $rank_b ) {
			return $rank_a < $rank_b ? -1 : 1;
		}

		$count_a = count( $a['items'] );
		$count_b = count( $b['items'] );
		if ( $count_a !== $count_b ) {
			return $count_a > $count_b ? -1 : 1;
		}

		return strcmp( $a['title'], $b['title'] );
	}

	/**
	 * Rank of a group: lower comes first.
	 *
	 * @param array $group Group.
	 * @return int
	 */
	private function rank( array $group ) {
		if ( $group['guarded'] ) {
			return 2;
		}
		return 'error' === $group['severity'] ? 0 : 1;
	}
}
