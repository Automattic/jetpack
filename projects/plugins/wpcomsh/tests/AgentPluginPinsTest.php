<?php
/**
 * Tests for the agent plugin pins.
 *
 * @package wpcomsh
 */

/**
 * The agent plugin pins: what a site's update check offers and what an update installs.
 */
class AgentPluginPinsTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const PLUGIN     = 'data-machine/data-machine.php';
	const UPDATE_URI = 'https://github.com/Extra-Chill/data-machine';
	const PACKAGE    = 'https://github.com/Extra-Chill/data-machine/releases/download/data-machine-v2.0.0/data-machine.zip';

	/**
	 * The URLs the test requested.
	 *
	 * @var string[]
	 */
	private $requests = array();

	public function set_up() {
		parent::set_up();
		delete_site_transient( WPCOMSH_AGENT_PLUGIN_PINS_TRANSIENT );
		wp_cache_set(
			'plugins',
			array(
				'' => array(
					self::PLUGIN => array(
						'Name'      => 'Data Machine',
						'Version'   => '1.0.0',
						'UpdateURI' => self::UPDATE_URI,
						'PluginURI' => self::UPDATE_URI,
					),
				),
			),
			'plugins'
		);
	}

	/**
	 * Answers the pins endpoint with the given status and the package with an empty zip, whose
	 * SHA-256 is the empty string's.
	 *
	 * @param int $status The pins endpoint's status.
	 */
	private function serve( $status ) {
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $status ) {
				$this->requests[] = $url;
				$body             = WPCOMSH_AGENT_PLUGIN_PINS_URL === $url ? wp_json_encode(
					array(
						'plugins' => array(
							'data-machine' => array(
								'update_uri' => self::UPDATE_URI,
								'version'    => '2.0.0',
								'package'    => self::PACKAGE,
								'sha256'     => hash( 'sha256', '' ),
							),
						),
					),
					JSON_UNESCAPED_SLASHES
				) : '';
				return array(
					'headers'  => array(),
					'body'     => $body,
					'response' => array(
						'code'    => WPCOMSH_AGENT_PLUGIN_PINS_URL === $url ? $status : 200,
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => $args['filename'] ?? null,
				);
			},
			10,
			3
		);
	}

	/**
	 * The update check offers the pin, once fetched, only for the pinned Update URI, and nothing when the pins fail.
	 */
	public function test_update_check_offers_the_pin() {
		$this->serve( 200 );
		$offer = apply_filters( 'update_plugins_github.com', false, array( 'UpdateURI' => self::UPDATE_URI ), self::PLUGIN, array() ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Core's hook for github.com Update URIs.
		$this->assertSame( array( '2.0.0', self::PACKAGE ), array( $offer['version'], $offer['package'] ) );
		$this->assertFalse( apply_filters( 'update_plugins_github.com', false, array( 'UpdateURI' => 'https://github.com/someone/else' ), 'else/else.php', array() ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Core's hook for github.com Update URIs.
		$this->assertSame( array( WPCOMSH_AGENT_PLUGIN_PINS_URL ), $this->requests, 'The pins are fetched once and cached.' );

		delete_site_transient( WPCOMSH_AGENT_PLUGIN_PINS_TRANSIENT );
		remove_all_filters( 'pre_http_request' );
		$this->serve( 500 );
		$this->assertFalse( apply_filters( 'update_plugins_github.com', false, array( 'UpdateURI' => self::UPDATE_URI ), self::PLUGIN, array() ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Core's hook for github.com Update URIs.
	}

	/**
	 * An update installs the pinned package only with the pinned SHA-256, refuses any other
	 * package for a pinned plugin, and leaves other plugins' downloads to core.
	 */
	public function test_update_installs_only_the_pinned_zip() {
		$this->serve( 200 );
		$download = static fn ( $package, $plugin ) => apply_filters( 'upgrader_pre_download', false, $package, null, array( 'plugin' => $plugin ) );

		$file = $download( self::PACKAGE, self::PLUGIN );
		$this->assertIsString( $file );
		$this->assertFileExists( $file );
		wp_delete_file( $file );

		$this->assertSame( 'wpcomsh_agent_plugin_unpinned', $download( 'https://github.com/Extra-Chill/data-machine/releases/download/data-machine-v3.0.0/data-machine.zip', self::PLUGIN )->get_error_code() );
		$this->assertFalse( $download( 'https://downloads.wordpress.org/plugin/hello-dolly.zip', 'hello-dolly/hello.php' ) );

		set_site_transient(
			WPCOMSH_AGENT_PLUGIN_PINS_TRANSIENT,
			array(
				'data-machine' => array(
					'update_uri' => self::UPDATE_URI,
					'version'    => '2.0.0',
					'package'    => self::PACKAGE,
					'sha256'     => str_repeat( '0', 64 ),
				),
			)
		);
		$this->assertSame( 'wpcomsh_agent_plugin_checksum', $download( self::PACKAGE, self::PLUGIN )->get_error_code() );
	}
}
