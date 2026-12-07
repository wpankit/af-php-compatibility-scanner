<?php
/**
 * Admin screen: Tools > PHP Compatibility.
 *
 * @package AF_PHP_Compatibility_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screen and the requests it makes.
 */
class AFPCS_Admin {

	const PAGE       = 'af-php-compatibility-scanner';
	const CAPABILITY = 'manage_options';
	const NONCE      = 'afpcs_scan';

	/**
	 * Hook suffix of the admin page.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AFPCS_FILE ), array( $this, 'action_links' ) );

		foreach ( array( 'start', 'step', 'stop', 'resume', 'clear', 'state', 'details' ) as $action ) {
			add_action( 'wp_ajax_afpcs_' . $action, array( $this, 'ajax_' . $action ) );
		}
	}

	/**
	 * Add the page under Tools.
	 */
	public function add_menu() {
		$this->hook = (string) add_management_page(
			__( 'PHP Compatibility Scanner', 'af-php-compatibility-scanner' ),
			__( 'PHP Compatibility', 'af-php-compatibility-scanner' ),
			self::CAPABILITY,
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * "Scan" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'tools.php?page=' . self::PAGE ) ),
			esc_html__( 'Scan', 'af-php-compatibility-scanner' )
		);
		array_unshift( $links, $link );
		return $links;
	}

	/**
	 * Load the screen's script and style.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}

		// File time in the version, so browsers never keep an old copy after an update.
		$css_ver = AFPCS_VERSION . '.' . (int) filemtime( AFPCS_DIR . '/assets/admin.css' );
		$js_ver  = AFPCS_VERSION . '.' . (int) filemtime( AFPCS_DIR . '/assets/admin.js' );
		wp_enqueue_style( 'afpcs-admin', plugins_url( 'assets/admin.css', AFPCS_FILE ), array(), $css_ver );
		wp_enqueue_script( 'afpcs-admin', plugins_url( 'assets/admin.js', AFPCS_FILE ), array(), $js_ver, true );

		$components = array();
		foreach ( AFPCS_Components::all() as $component ) {
			unset( $component['path'] );
			$components[] = $component;
		}

		$target = $this->target();

		wp_localize_script(
			'afpcs-admin',
			'afpcsData',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( self::NONCE ),
				'phpVersion' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
				'targets'    => afpcs_rules()->targets(),
				'target'     => $target,
				'components' => $components,
				'state'      => $this->state( $target ),
				'i18n'       => $this->strings(),
			)
		);
	}

	/**
	 * Page markup. The script fills it in.
	 */
	public function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		?>
		<div class="wrap afpcs">
			<h1><?php esc_html_e( 'PHP Compatibility Scanner', 'af-php-compatibility-scanner' ); ?></h1>
			<p class="afpcs-lead">
				<?php esc_html_e( 'Check your plugins and themes before you change the PHP version of your site. The scan reads the code and never runs it.', 'af-php-compatibility-scanner' ); ?>
			</p>
			<div id="afpcs-app">
				<noscript><p><?php esc_html_e( 'This screen needs JavaScript.', 'af-php-compatibility-scanner' ); ?></p></noscript>
			</div>
		</div>
		<?php
	}

	/**
	 * Start a scan of the chosen plugins and themes.
	 */
	public function ajax_start() {
		$this->check_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in check_request().
		$ids = isset( $_POST['ids'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['ids'] ) ) : array();

		if ( ! $ids ) {
			wp_send_json_error( array( 'message' => __( 'Choose at least one plugin or theme.', 'af-php-compatibility-scanner' ) ) );
		}

		$started = AFPCS_Service::start( $ids );
		if ( is_wp_error( $started ) ) {
			wp_send_json_error( array( 'message' => $started->get_error_message() ) );
		}
		$this->send_state();
	}

	/**
	 * Do one short piece of scanning.
	 */
	public function ajax_step() {
		$this->check_request();
		// Only one request scans at a time, even with the screen open in two tabs.
		$progress = AFPCS_Service::step();
		$this->send_state( ! empty( $progress['waiting'] ) );
	}

	/**
	 * Stop the scan and keep what was found.
	 */
	public function ajax_stop() {
		$this->check_request();
		AFPCS_Service::stop();
		$this->send_state();
	}

	/**
	 * Continue a stopped scan.
	 */
	public function ajax_resume() {
		$this->check_request();
		AFPCS_Service::resume();
		$this->send_state();
	}

	/**
	 * Delete the scan and its results.
	 */
	public function ajax_clear() {
		$this->check_request();
		AFPCS_Service::clear();
		$this->send_state();
	}

	/**
	 * Current state, for example after the PHP version was changed.
	 */
	public function ajax_state() {
		$this->check_request();
		$this->send_state();
	}

	/**
	 * Every finding of one plugin or theme.
	 */
	public function ajax_details() {
		$this->check_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in check_request().
		$id     = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$result = afpcs_runner()->result( $id );
		if ( ! $result ) {
			wp_send_json_error( array( 'message' => __( 'No result for this item. Run the scan again.', 'af-php-compatibility-scanner' ) ) );
		}

		$report = new AFPCS_Report( afpcs_rules() );

		wp_send_json_success(
			array(
				'id'      => $id,
				'target'  => $this->requested_target(),
				'groups'  => $report->groups( $result, $this->requested_target() ),
				'skipped' => $result['skipped'],
			)
		);
	}

	/**
	 * Stop unless the request is from an allowed user on this screen.
	 */
	private function check_request() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'af-php-compatibility-scanner' ) ), 403 );
		}
	}

	/**
	 * Send the current state and end the request.
	 */
	private function send_state( $waiting = false ) {
		$target = $this->requested_target();
		if ( $target !== $this->target() ) {
			update_option( 'afpcs_target', $target, false );
		}
		$state            = $this->state( $target );
		$state['waiting'] = (bool) $waiting; // Another request (the background scan) is working.
		wp_send_json_success( $state );
	}

	/**
	 * PHP version asked for in this request, or the saved one.
	 *
	 * @return string
	 */
	private function requested_target() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in check_request().
		$target = isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '';
		return in_array( $target, afpcs_rules()->targets(), true ) ? $target : $this->target();
	}

	/**
	 * Saved PHP version to check against. Default: the newest one.
	 *
	 * @return string
	 */
	private function target() {
		return AFPCS_Service::saved_target();
	}

	/**
	 * Progress plus one summary row for each scanned plugin or theme.
	 *
	 * @param string $target PHP version.
	 * @return array
	 */
	private function state( $target ) {
		return AFPCS_Service::summary( $target );
	}

	/**
	 * Text used by the script.
	 *
	 * @return array
	 */
	private function strings() {
		return array(
			'yourPhp'        => __( 'Your site runs PHP', 'af-php-compatibility-scanner' ),
			'checkFor'       => __( 'Check for PHP', 'af-php-compatibility-scanner' ),
			'whatToScan'     => __( 'What to scan', 'af-php-compatibility-scanner' ),
			'selectActive'   => __( 'Active only', 'af-php-compatibility-scanner' ),
			'selectAll'      => __( 'All', 'af-php-compatibility-scanner' ),
			'selectNone'     => __( 'None', 'af-php-compatibility-scanner' ),
			'plugin'         => __( 'Plugin', 'af-php-compatibility-scanner' ),
			'theme'          => __( 'Theme', 'af-php-compatibility-scanner' ),
			'active'         => __( 'Active', 'af-php-compatibility-scanner' ),
			'inactive'       => __( 'Inactive', 'af-php-compatibility-scanner' ),
			'selected'       => __( 'selected', 'af-php-compatibility-scanner' ),
			'start'          => __( 'Start scan', 'af-php-compatibility-scanner' ),
			'startNew'       => __( 'Start a new scan', 'af-php-compatibility-scanner' ),
			'stop'           => __( 'Stop', 'af-php-compatibility-scanner' ),
			'stopping'       => __( 'Stopping…', 'af-php-compatibility-scanner' ),
			'resume'         => __( 'Continue scan', 'af-php-compatibility-scanner' ),
			'clear'          => __( 'Delete results', 'af-php-compatibility-scanner' ),
			'scanning'       => __( 'Scanning', 'af-php-compatibility-scanner' ),
			'preparing'      => __( 'Preparing…', 'af-php-compatibility-scanner' ),
			/* translators: %1$s: number of files found so far. */
			'listing'        => __( 'listing files (%1$s found)…', 'af-php-compatibility-scanner' ),
			/* translators: %1$s: files scanned so far, %2$s: files in this plugin or theme. */
			'fileOf'         => __( 'file %1$s of %2$s', 'af-php-compatibility-scanner' ),
			'background'     => AFPCS_Background::enabled() ? __( 'You can leave this page. The scan carries on in the background.', 'af-php-compatibility-scanner' ) : '',
			/* translators: %1$s: plugins and themes finished, %2$s: plugins and themes in the scan. */
			'doneOf'         => __( '%1$s of %2$s finished', 'af-php-compatibility-scanner' ),
			'stoppedNote'    => __( 'The scan was stopped. Everything found so far is kept below.', 'af-php-compatibility-scanner' ),
			'retrying'       => __( 'The server did not answer. Trying again…', 'af-php-compatibility-scanner' ),
			'failed'         => __( 'The server did not answer several times in a row. The scan is paused and nothing is lost. Press "Continue scan" to try again.', 'af-php-compatibility-scanner' ),
			'results'        => __( 'Results for PHP', 'af-php-compatibility-scanner' ),
			'sumErrors'      => __( 'May break', 'af-php-compatibility-scanner' ),
			'sumWarnings'    => __( 'Have warnings', 'af-php-compatibility-scanner' ),
			'sumClean'       => __( 'Nothing found', 'af-php-compatibility-scanner' ),
			'colName'        => __( 'Name', 'af-php-compatibility-scanner' ),
			'colResult'      => __( 'Result', 'af-php-compatibility-scanner' ),
			'colErrors'      => __( 'Errors', 'af-php-compatibility-scanner' ),
			'colWarnings'    => __( 'Warnings', 'af-php-compatibility-scanner' ),
			'colGuarded'     => __( 'Low risk', 'af-php-compatibility-scanner' ),
			'colFiles'       => __( 'Files', 'af-php-compatibility-scanner' ),
			'verdictError'   => __( 'May break', 'af-php-compatibility-scanner' ),
			'verdictWarning' => __( 'Works, with warnings', 'af-php-compatibility-scanner' ),
			'verdictClean'   => __( 'Nothing found', 'af-php-compatibility-scanner' ),
			'verdictPartial' => __( 'Not finished', 'af-php-compatibility-scanner' ),
			'show'           => __( 'Show details', 'af-php-compatibility-scanner' ),
			'hide'           => __( 'Hide details', 'af-php-compatibility-scanner' ),
			'loading'        => __( 'Loading…', 'af-php-compatibility-scanner' ),
			'removedIn'      => __( 'Removed in PHP', 'af-php-compatibility-scanner' ),
			'deprecatedIn'   => __( 'Deprecated in PHP', 'af-php-compatibility-scanner' ),
			'tagError'       => __( 'Error', 'af-php-compatibility-scanner' ),
			'tagWarning'     => __( 'Warning', 'af-php-compatibility-scanner' ),
			'tagGuarded'     => __( 'Low risk', 'af-php-compatibility-scanner' ),
			'howToFix'       => __( 'How to fix:', 'af-php-compatibility-scanner' ),
			'place'          => __( '1 place', 'af-php-compatibility-scanner' ),
			/* translators: %1$s: number of places in the code. */
			'places'         => __( '%1$s places', 'af-php-compatibility-scanner' ),
			'line'           => __( 'line', 'af-php-compatibility-scanner' ),
			'guardedNote'    => __( 'Low risk: the code checks that this exists before using it, or ships its own replacement.', 'af-php-compatibility-scanner' ),
			'skippedTitle'   => __( 'Files that were not checked', 'af-php-compatibility-scanner' ),
			'skipTooLarge'   => __( 'too large', 'af-php-compatibility-scanner' ),
			'skipLowMemory'  => __( 'not enough memory', 'af-php-compatibility-scanner' ),
			'skipUnreadable' => __( 'could not be read', 'af-php-compatibility-scanner' ),
			'stale'          => __( 'These results come from an older version of the scanner and may be out of date. Start a new scan to refresh them.', 'af-php-compatibility-scanner' ),
			'errorNote'      => __( '"May break" means the code calls something this PHP version removed. If that code runs, PHP stops with a fatal error. Some of it only runs in rare cases, so a site can work fine until it does.', 'af-php-compatibility-scanner' ),
			'truncated'      => __( 'This item has more findings than the report keeps. Fix the ones listed and scan again.', 'af-php-compatibility-scanner' ),
			'nothingFound'   => __( 'Nothing found for this PHP version.', 'af-php-compatibility-scanner' ),
			'limits'         => __( 'The scan checks code for functions, constants and syntax that PHP removed or deprecated. It cannot see problems that only appear while the code runs, so test on a staging site before you switch.', 'af-php-compatibility-scanner' ),
			'error'          => __( 'Something went wrong. Reload the page and try again.', 'af-php-compatibility-scanner' ),
		);
	}
}
