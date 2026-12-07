<?php
/**
 * Plugin Name:       MB All-In-One
 * Plugin URI:        https://mediabees.de/
 * Description:       Erweiterungen und Werkzeuge von MediaBees für diese Website. Bitte nicht deaktivieren oder löschen.
 * Version:           1.71.0
 * Requires at least: 7.0
 * Requires PHP:      8.0
 * Author:            MediaBees
 * Author URI:        https://mediabees.de/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mediabees-all-in-one
 * Domain Path:       /languages
 * Update URI:        https://github.com/MediaBees-Webdesign/MediaBees-All-In-One
 *
 * @package MediaBees\AIO
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Mehrfaches Laden verhindern (z. B. wenn eine zweite Kopie des Plugins installiert ist).
if ( defined( 'MBAIO_VERSION' ) ) {
	return;
}

define( 'MBAIO_VERSION', '1.71.0' );
define( 'MBAIO_FILE', __FILE__ );
define( 'MBAIO_PATH', plugin_dir_path( __FILE__ ) );
define( 'MBAIO_URL', plugin_dir_url( __FILE__ ) );
define( 'MBAIO_MIN_PHP', '8.0' );
define( 'MBAIO_MIN_WP', '7.0' );

// Diese Datei nutzt bewusst nur einfache Syntax, damit ältere PHP-Versionen
// eine verständliche Meldung statt eines Fatal Errors zeigen.
if ( version_compare( PHP_VERSION, MBAIO_MIN_PHP, '<' ) || ! function_exists( 'mb_strtolower' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html( sprintf( 'MB All-In-One benötigt mindestens PHP %s mit der Erweiterung „mbstring“. Installiert ist PHP %s. Bitte beim Hoster nachfragen.', MBAIO_MIN_PHP, PHP_VERSION ) );
			echo '</p></div>';
		}
	);
	return;
}

require_once MBAIO_PATH . 'includes/autoload.php';

register_activation_hook( __FILE__, array( \MediaBees\AIO\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \MediaBees\AIO\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \MediaBees\AIO\Plugin::class, 'instance' ) );
