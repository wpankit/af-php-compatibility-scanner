<?php
/**
 * Admin screen: Tools > PHP Readiness.
 *
 * @package WPAnkit_PHP_Upgrade_Readiness
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screen and the requests it makes.
 */
class AFPCS_Admin {

	const PAGE       = 'wpankit-php-upgrade-readiness';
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
			__( 'PHP Upgrade Readiness', 'wpankit-php-upgrade-readiness' ),
			__( 'PHP Readiness', 'wpankit-php-upgrade-readiness' ),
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
			esc_html__( 'Scan', 'wpankit-php-upgrade-readiness' )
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
			<h1><?php esc_html_e( 'PHP Upgrade Readiness', 'wpankit-php-upgrade-readiness' ); ?></h1>
			<p class="afpcs-lead">
				<?php esc_html_e( 'Check your plugins and themes before you change the PHP version of your site. The scan reads the code and never runs it.', 'wpankit-php-upgrade-readiness' ); ?>
			</p>
			<div id="afpcs-app">
				<noscript><p><?php esc_html_e( 'This screen needs JavaScript.', 'wpankit-php-upgrade-readiness' ); ?></p></noscript>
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
			wp_send_json_error( array( 'message' => __( 'Choose at least one plugin or theme.', 'wpankit-php-upgrade-readiness' ) ) );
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
			wp_send_json_error( array( 'message' => __( 'No result for this item. Run the scan again.', 'wpankit-php-upgrade-readiness' ) ) );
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
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'wpankit-php-upgrade-readiness' ) ), 403 );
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
			'yourPhp'        => __( 'Your site runs PHP', 'wpankit-php-upgrade-readiness' ),
			'checkFor'       => __( 'Check for PHP', 'wpankit-php-upgrade-readiness' ),
			'whatToScan'     => __( 'What to scan', 'wpankit-php-upgrade-readiness' ),
			'selectActive'   => __( 'Active only', 'wpankit-php-upgrade-readiness' ),
			'selectAll'      => __( 'All', 'wpankit-php-upgrade-readiness' ),
			'selectNone'     => __( 'None', 'wpankit-php-upgrade-readiness' ),
			'plugin'         => __( 'Plugin', 'wpankit-php-upgrade-readiness' ),
			'theme'          => __( 'Theme', 'wpankit-php-upgrade-readiness' ),
			'active'         => __( 'Active', 'wpankit-php-upgrade-readiness' ),
			'inactive'       => __( 'Inactive', 'wpankit-php-upgrade-readiness' ),
			'selected'       => __( 'selected', 'wpankit-php-upgrade-readiness' ),
			'start'          => __( 'Start scan', 'wpankit-php-upgrade-readiness' ),
			'startNew'       => __( 'Start a new scan', 'wpankit-php-upgrade-readiness' ),
			'stop'           => __( 'Stop', 'wpankit-php-upgrade-readiness' ),
			'stopping'       => __( 'Stopping…', 'wpankit-php-upgrade-readiness' ),
			'resume'         => __( 'Continue scan', 'wpankit-php-upgrade-readiness' ),
			'clear'          => __( 'Delete results', 'wpankit-php-upgrade-readiness' ),
			'scanning'       => __( 'Scanning', 'wpankit-php-upgrade-readiness' ),
			'preparing'      => __( 'Preparing…', 'wpankit-php-upgrade-readiness' ),
			/* translators: %1$s: number of files found so far. */
			'listing'        => __( 'listing files (%1$s found)…', 'wpankit-php-upgrade-readiness' ),
			/* translators: %1$s: files scanned so far, %2$s: files in this plugin or theme. */
			'fileOf'         => __( 'file %1$s of %2$s', 'wpankit-php-upgrade-readiness' ),
			'background'     => AFPCS_Background::enabled() ? __( 'You can leave this page. The scan carries on in the background.', 'wpankit-php-upgrade-readiness' ) : '',
			/* translators: %1$s: plugins and themes finished, %2$s: plugins and themes in the scan. */
			'doneOf'         => __( '%1$s of %2$s finished', 'wpankit-php-upgrade-readiness' ),
			'stoppedNote'    => __( 'The scan was stopped. Everything found so far is kept below.', 'wpankit-php-upgrade-readiness' ),
			'retrying'       => __( 'The server did not answer. Trying again…', 'wpankit-php-upgrade-readiness' ),
			'failed'         => __( 'The server did not answer several times in a row. The scan is paused and nothing is lost. Press "Continue scan" to try again.', 'wpankit-php-upgrade-readiness' ),
			'results'        => __( 'Results for PHP', 'wpankit-php-upgrade-readiness' ),
			'sumErrors'      => __( 'May break', 'wpankit-php-upgrade-readiness' ),
			'sumWarnings'    => __( 'Have warnings', 'wpankit-php-upgrade-readiness' ),
			'sumClean'       => __( 'Nothing found', 'wpankit-php-upgrade-readiness' ),
			'colName'        => __( 'Name', 'wpankit-php-upgrade-readiness' ),
			'colResult'      => __( 'Result', 'wpankit-php-upgrade-readiness' ),
			'colErrors'      => __( 'Errors', 'wpankit-php-upgrade-readiness' ),
			'colWarnings'    => __( 'Warnings', 'wpankit-php-upgrade-readiness' ),
			'colGuarded'     => __( 'Low risk', 'wpankit-php-upgrade-readiness' ),
			'colFiles'       => __( 'Files', 'wpankit-php-upgrade-readiness' ),
			'verdictError'   => __( 'May break', 'wpankit-php-upgrade-readiness' ),
			'verdictWarning' => __( 'Works, with warnings', 'wpankit-php-upgrade-readiness' ),
			'verdictClean'   => __( 'Nothing found', 'wpankit-php-upgrade-readiness' ),
			'verdictPartial' => __( 'Not finished', 'wpankit-php-upgrade-readiness' ),
			'show'           => __( 'Show details', 'wpankit-php-upgrade-readiness' ),
			'hide'           => __( 'Hide details', 'wpankit-php-upgrade-readiness' ),
			'loading'        => __( 'Loading…', 'wpankit-php-upgrade-readiness' ),
			'removedIn'      => __( 'Removed in PHP', 'wpankit-php-upgrade-readiness' ),
			'deprecatedIn'   => __( 'Deprecated in PHP', 'wpankit-php-upgrade-readiness' ),
			'tagError'       => __( 'Error', 'wpankit-php-upgrade-readiness' ),
			'tagWarning'     => __( 'Warning', 'wpankit-php-upgrade-readiness' ),
			'tagGuarded'     => __( 'Low risk', 'wpankit-php-upgrade-readiness' ),
			'howToFix'       => __( 'How to fix:', 'wpankit-php-upgrade-readiness' ),
			'place'          => __( '1 place', 'wpankit-php-upgrade-readiness' ),
			/* translators: %1$s: number of places in the code. */
			'places'         => __( '%1$s places', 'wpankit-php-upgrade-readiness' ),
			'line'           => __( 'line', 'wpankit-php-upgrade-readiness' ),
			'guardedNote'    => __( 'Low risk: the code checks that this exists before using it, or ships its own replacement.', 'wpankit-php-upgrade-readiness' ),
			'skippedTitle'   => __( 'Files that were not checked', 'wpankit-php-upgrade-readiness' ),
			'skipTooLarge'   => __( 'too large', 'wpankit-php-upgrade-readiness' ),
			'skipLowMemory'  => __( 'not enough memory', 'wpankit-php-upgrade-readiness' ),
			'skipUnreadable' => __( 'could not be read', 'wpankit-php-upgrade-readiness' ),
			'stale'          => __( 'These results come from an older version of the scanner and may be out of date. Start a new scan to refresh them.', 'wpankit-php-upgrade-readiness' ),
			'errorNote'      => __( '"May break" means the code calls something this PHP version removed. If that code runs, PHP stops with a fatal error. Some of it only runs in rare cases, so a site can work fine until it does.', 'wpankit-php-upgrade-readiness' ),
			'truncated'      => __( 'This item has more findings than the report keeps. Fix the ones listed and scan again.', 'wpankit-php-upgrade-readiness' ),
			'nothingFound'   => __( 'Nothing found for this PHP version.', 'wpankit-php-upgrade-readiness' ),
			'limits'         => __( 'The scan checks code for functions, constants and syntax that PHP removed or deprecated. It cannot see problems that only appear while the code runs, so test on a staging site before you switch.', 'wpankit-php-upgrade-readiness' ),
			'error'          => __( 'Something went wrong. Reload the page and try again.', 'wpankit-php-upgrade-readiness' ),
		);
	}
}
