<?php
/**
 * Update-Mails abschalten: keine E-Mails mehr bei erfolgreichen automatischen Updates
 * (Plugins, Themes, WordPress) und keine Hinweise „Update verfügbar“.
 * Fehlgeschlagene oder kritische Updates werden weiter gemeldet.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Update-Mails abschalten.
 */
final class Mute_Update_Mails {

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_filter( 'auto_plugin_update_send_email', array( self::class, 'only_failures' ), 99, 2 );
		add_filter( 'auto_theme_update_send_email', array( self::class, 'only_failures' ), 99, 2 );
		add_filter( 'auto_core_update_send_email', array( self::class, 'core' ), 99, 2 );
		add_filter( 'send_core_update_notification_email', '__return_false', 99 );
		add_filter( 'automatic_updates_send_debug_email', '__return_false', 99 );
	}

	/**
	 * Plugins/Themes: nur senden, wenn mindestens ein Update fehlgeschlagen ist.
	 *
	 * @param bool  $enabled Senden?
	 * @param array $results Ergebnisse der Updates.
	 */
	public static function only_failures( $enabled, $results = array() ): bool {
		if ( ! $enabled ) {
			return false;
		}
		foreach ( (array) $results as $result ) {
			$ok = is_object( $result ) && property_exists( $result, 'result' ) ? $result->result : null;
			if ( true !== $ok ) {
				return true; // Fehler (WP_Error, false, null) → Mail behalten.
			}
		}
		return false;
	}

	/**
	 * WordPress selbst: nur Fehler und kritische Fehler melden.
	 *
	 * @param bool   $send Senden?
	 * @param string $type success, fail, critical oder manual.
	 */
	public static function core( $send, $type = '' ): bool {
		if ( ! $send ) {
			return false;
		}
		return in_array( (string) $type, array( 'fail', 'critical' ), true );
	}
}
