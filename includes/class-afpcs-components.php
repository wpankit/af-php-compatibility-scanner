<?php
/**
 * Lists the plugins and themes installed on the site.
 *
 * @package ApplyFilters_PHP_Upgrade_Readiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Component discovery.
 */
class AFPCS_Components {

	/**
	 * Every installed plugin and theme.
	 *
	 * @return array List of array( id, type, name, version, path, active ).
	 */
	public static function all() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$components = array();

		foreach ( get_plugins() as $file => $data ) {
			$folder = dirname( $file );
			// A plugin in its own folder is scanned as a folder. A single-file
			// plugin (such as hello.php) is scanned as that one file.
			$path = '.' === $folder ? WP_PLUGIN_DIR . '/' . $file : WP_PLUGIN_DIR . '/' . $folder;
			$slug = '.' === $folder ? basename( $file, '.php' ) : $folder;

			$components[] = array(
				'id'      => 'plugin-' . sanitize_key( $slug ),
				'type'    => 'plugin',
				'name'    => isset( $data['Name'] ) ? wp_strip_all_tags( $data['Name'] ) : $slug,
				'version' => isset( $data['Version'] ) ? (string) $data['Version'] : '',
				'path'    => $path,
				'active'  => is_plugin_active( $file ),
			);
		}

		$active_themes = array_unique( array( get_stylesheet(), get_template() ) );
		foreach ( wp_get_themes() as $slug => $theme ) {
			$components[] = array(
				'id'      => 'theme-' . sanitize_key( $slug ),
				'type'    => 'theme',
				'name'    => wp_strip_all_tags( $theme->get( 'Name' ) ),
				'version' => (string) $theme->get( 'Version' ),
				'path'    => $theme->get_stylesheet_directory(),
				'active'  => in_array( $slug, $active_themes, true ),
			);
		}

		return $components;
	}

	/**
	 * Only the plugins and themes that are active.
	 *
	 * @return array
	 */
	public static function active() {
		return array_values(
			array_filter(
				self::all(),
				function ( $component ) {
					return ! empty( $component['active'] );
				}
			)
		);
	}
}
