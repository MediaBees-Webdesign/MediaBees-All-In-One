<?php
/**
 * Autoloader für alle Klassen im Namespace MediaBees\AIO.
 *
 * Zuordnung:
 *   MediaBees\AIO\Module_Registry        -> includes/class-module-registry.php
 *   MediaBees\AIO\Modules\Seo\Meta_Box   -> modules/seo/class-meta-box.php
 *
 * Es werden nur Dateien innerhalb des Plugin-Ordners geladen. Klassennamen
 * mit ungültigen Zeichen werden ignoriert (kein Path Traversal möglich).
 *
 * @package MediaBees\AIO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'MediaBees\\AIO\\';

		if ( 0 !== strncmp( $class_name, $prefix, strlen( $prefix ) ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );

		if ( ! preg_match( '/^[A-Za-z0-9_\\\\]+$/', $relative ) ) {
			return;
		}

		$parts = explode( '\\', $relative );
		$class = array_pop( $parts );
		$file  = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';

		if ( array() === $parts ) {
			$dir = MBAIO_PATH . 'includes/';
		} elseif ( 2 === count( $parts ) && 'Modules' === $parts[0] ) {
			$dir = MBAIO_PATH . 'modules/' . strtolower( str_replace( '_', '-', $parts[1] ) ) . '/';
		} else {
			return;
		}

		if ( is_readable( $dir . $file ) ) {
			require_once $dir . $file;
		}
	}
);
