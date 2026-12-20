<?php
/**
 * Plugin Name:       Glovario – Global Variables & Shortcodes
 * Description:       Define reusable site content once and render it anywhere with a shortcode or block.
 * Version:           1.0.2
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            BottegaWP
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       glovario
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'GLOVARIO_VERSION', '1.0.2' );
define( 'GLOVARIO_PRODUCT_NAME', 'Glovario' );
define( 'GLOVARIO_DB_VERSION', '6' );
define( 'GLOVARIO_FILE', __FILE__ );
define( 'GLOVARIO_PATH', plugin_dir_path( __FILE__ ) );
define( 'GLOVARIO_URL', plugin_dir_url( __FILE__ ) );

require_once GLOVARIO_PATH . 'src/Autoloader.php';
Glovario\Autoloader::register();

require_once GLOVARIO_PATH . 'src/functions.php';
require_once GLOVARIO_PATH . 'src/feedback.php';

register_activation_hook( __FILE__, array( 'Glovario\\Database\\Migrator', 'activate' ) );
register_deactivation_hook(
	__FILE__,
	static function ( $network_wide ) {
		Glovario\Rules\RuleBoundaryScheduler::deactivate( $network_wide );
		Glovario\Locale\PageCacheCompatibility::deactivate();
	}
);

add_action(
	'plugins_loaded',
	static function () {
		Glovario\Plugin::instance()->boot();
	}
);
