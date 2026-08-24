<?php
/**
 * Plugin Name:       AI Sign Language Tool
 * Plugin URI:        https://github.com/michaliszachariou/ai-sign-language-tool
 * Description:       Click-to-sign accessibility layer. Renders page and LearnDash course content as sign language through a 3D avatar, with a managed multilingual sign lexicon, Deaf-review workflow and coverage reporting.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WP3 "AI-Enhanced Digital Environment"
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ai-sign-language-tool
 * Domain Path:       /languages
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

define( 'SLT_VERSION', '1.0.0' );
define( 'SLT_FILE', __FILE__ );
define( 'SLT_PATH', plugin_dir_path( __FILE__ ) );
define( 'SLT_URL', plugin_dir_url( __FILE__ ) );
define( 'SLT_BASENAME', plugin_basename( __FILE__ ) );

/**
 * PSR-ish autoloader for the SLT_ class prefix.
 *
 * SLT_Sign_Language maps to includes/class-slt-sign-language.php
 */
spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'SLT_' ) ) {
			return;
		}
		$file = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		$path = SLT_PATH . 'includes/' . $file;
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

register_activation_hook( __FILE__, array( 'SLT_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SLT_Install', 'deactivate' ) );

/**
 * Main plugin instance.
 *
 * @return SLT_Plugin
 */
function slt() {
	return SLT_Plugin::instance();
}

add_action( 'plugins_loaded', 'slt', 5 );
