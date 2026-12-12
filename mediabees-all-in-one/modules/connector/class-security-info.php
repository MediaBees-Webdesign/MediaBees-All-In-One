<?php
/**
 * Sicherheits-Checks für das Cockpit.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Connector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sicherheits-Infos.
 */
final class Security_Info {

	/**
	 * Daten sammeln.
	 *
	 * @return array<string, mixed>
	 */
	public static function collect(): array {
		return array(
			'file_editing_disabled' => defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT,
			'ssl_active'            => is_ssl(),
			'wp_debug'              => defined( 'WP_DEBUG' ) && WP_DEBUG,
			// Über den WordPress-Filter abfragen: erkennt auch das Abschalten durch unser Modul „Sicherheit“.
			'xmlrpc_enabled'        => (bool) apply_filters( 'xmlrpc_enabled', true ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress-Filter.
			'admin_user_exists'     => (bool) get_user_by( 'login', 'admin' ),
			'collected_at'          => current_time( 'c' ),
		);
	}
}
