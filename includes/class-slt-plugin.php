<?php
/**
 * Plugin orchestrator.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires every subsystem together. Deliberately thin: it owns object construction
 * and nothing else, so individual services stay unit-testable in isolation.
 */
final class SLT_Plugin {

	/**
	 * Singleton.
	 *
	 * @var SLT_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Service container.
	 *
	 * @var array<string,object>
	 */
	private $services = array();

	/**
	 * Retrieve the singleton.
	 *
	 * @return SLT_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Not constructible from outside.
	 */
	private function __construct() {}

	/**
	 * Instantiate services and register hooks.
	 */
	private function boot() {
		load_plugin_textdomain( 'ai-sign-language-tool', false, dirname( SLT_BASENAME ) . '/languages' );

		SLT_Install::maybe_upgrade();

		$this->services['languages']    = new SLT_Languages();
		$this->services['settings']     = new SLT_Settings( $this->services['languages'] );
		$this->services['lexicon']      = new SLT_Lexicon( $this->services['languages'] );
		$this->services['cache']        = new SLT_Cache();
		$this->services['glosser']      = new SLT_Glosser( $this->services['lexicon'], $this->services['settings'] );
		$this->services['engine']       = new SLT_Engine( $this->services['lexicon'], $this->services['settings'] );
		$this->services['translator']   = new SLT_Translator(
			$this->services['glosser'],
			$this->services['engine'],
			$this->services['cache'],
			$this->services['settings']
		);
		$this->services['integrations'] = new SLT_Integrations( $this->services['languages'], $this->services['settings'] );
		$this->services['rest']         = new SLT_Rest( $this->services['translator'], $this->services['settings'], $this->services['languages'] );
		$this->services['frontend']     = new SLT_Frontend( $this->services['settings'], $this->services['languages'], $this->services['integrations'] );
		$this->services['privacy']      = new SLT_Privacy();

		if ( is_admin() ) {
			$this->services['importer'] = new SLT_Importer( $this->services['lexicon'], $this->services['languages'] );
			$this->services['admin']    = new SLT_Admin(
				$this->services['settings'],
				$this->services['languages'],
				$this->services['lexicon'],
				$this->services['importer'],
				$this->services['cache']
			);
		}

		foreach ( $this->services as $service ) {
			if ( method_exists( $service, 'register' ) ) {
				$service->register();
			}
		}

		/**
		 * Fires once every SLT service is constructed and registered.
		 *
		 * @param SLT_Plugin $plugin Plugin instance.
		 */
		do_action( 'slt_loaded', $this );
	}

	/**
	 * Fetch a service by key.
	 *
	 * @param string $key Service key.
	 * @return object|null
	 */
	public function get( $key ) {
		return isset( $this->services[ $key ] ) ? $this->services[ $key ] : null;
	}
}
