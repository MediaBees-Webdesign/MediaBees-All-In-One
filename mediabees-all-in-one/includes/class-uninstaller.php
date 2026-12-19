<?php
/**
 * Entfernt alle Plugin-Daten bei der Deinstallation (falls in den Einstellungen erlaubt).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Uninstaller.
 */
final class Uninstaller {

	/**
	 * Optionen des Kerns.
	 */
	private const CORE_OPTIONS = array(
		Settings::OPTION,
		Module_Registry::OPTION,
		Upgrader::OPTION,
		Plugin::FLUSH_OPTION,
		Module_Guard::OPTION,
		Agency_Lock::OPTION,
		Go_Live::OPTION,
	);

	/**
	 * Startet die Deinstallation (alle Websites bei Multisite).
	 */
	public static function run(): void {
		if ( is_multisite() ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::uninstall_site();
				restore_current_blog();
			}
			return;
		}

		self::uninstall_site();
	}

	/**
	 * Entfernt die Daten einer Website.
	 */
	private static function uninstall_site(): void {
		$settings = get_option( Settings::OPTION, array() );
		$delete   = true;

		if ( is_array( $settings ) && array_key_exists( 'delete_data_on_uninstall', $settings ) ) {
			$delete = (bool) $settings['delete_data_on_uninstall'];
		}

		// Rewrite-Regeln werden ohne das Plugin neu aufgebaut – auch wenn Daten bleiben.
		delete_option( 'rewrite_rules' );

		if ( ! $delete ) {
			return;
		}

		foreach ( Module_Registry::module_classes() as $class ) {
			$class::uninstall();
		}

		foreach ( self::CORE_OPTIONS as $option ) {
			delete_option( $option );
		}
		delete_site_transient( 'mbaio_update_release' );
		delete_transient( 'mbaio_ov_problems' );
		delete_transient( 'mbaio_debuglog_public' );
		delete_transient( 'mbaio_ssl_info' );
	}
}
