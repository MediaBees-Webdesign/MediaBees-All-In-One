<?php
/**
 * Wird von WordPress beim Löschen des Plugins aufgerufen.
 *
 * Ob Daten entfernt werden, steuert die Einstellung
 * „Einstellungen → MB All-In-One → Einstellungen → Daten beim Deinstallieren löschen“.
 *
 * @package MediaBees\AIO
 */

// Nur über den WordPress-Deinstallationsprozess ausführen.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
	return;
}

if ( ! defined( 'MBAIO_PATH' ) ) {
	define( 'MBAIO_PATH', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'MBAIO_FILE' ) ) {
	define( 'MBAIO_FILE', MBAIO_PATH . 'mediabees-all-in-one.php' );
}
if ( ! defined( 'MBAIO_VERSION' ) ) {
	define( 'MBAIO_VERSION', '1.70.0' );
}

require_once MBAIO_PATH . 'includes/autoload.php';

\MediaBees\AIO\Uninstaller::run();
