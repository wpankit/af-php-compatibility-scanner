<?php
/**
 * Keeps scan state and results in the WordPress options table.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option store. Every option starts with "afpcs_" and is never autoloaded.
 */
class AFPCS_Option_Store {

	const PREFIX = 'afpcs_';

	/**
	 * Read a value.
	 *
	 * @param string $key      Key.
	 * @param mixed  $fallback Value when nothing is stored.
	 * @return mixed
	 */
	public function get( $key, $fallback = null ) {
		return get_option( self::PREFIX . $key, $fallback );
	}

	/**
	 * Read a value from the database, skipping this request's cache.
	 * Another request may have changed it meanwhile.
	 *
	 * @param string $key      Key.
	 * @param mixed  $fallback Returned when missing.
	 * @return mixed
	 */
	public function fresh( $key, $fallback = null ) {
		wp_cache_delete( self::PREFIX . $key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return get_option( self::PREFIX . $key, $fallback );
	}

	/**
	 * Save a value.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 */
	public function set( $key, $value ) {
		update_option( self::PREFIX . $key, $value, false );
	}

	/**
	 * Delete a value.
	 *
	 * @param string $key Key.
	 */
	public function delete( $key ) {
		delete_option( self::PREFIX . $key );
	}
}
