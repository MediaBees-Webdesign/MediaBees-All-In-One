<?php
/**
 * Lokales Connector-Protokoll (ohne Zugangsdaten). Gleiche Option wie im Einzel-Plugin.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Connector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Protokoll.
 */
final class Logger {

	/**
	 * Option.
	 */
	public const OPTION = 'mbc_logs';

	/**
	 * Höchstzahl der Einträge.
	 */
	public const MAX_ENTRIES = 100;

	/**
	 * Eintrag schreiben.
	 *
	 * @param string               $message Meldung.
	 * @param string               $level   info, warning oder error.
	 * @param array<string, mixed> $context Zusatzdaten (Geheimnisse werden entfernt).
	 */
	public static function log( string $message, string $level = 'info', array $context = array() ): void {
		$logs  = self::get_logs();
		$entry = array(
			'time'    => current_time( 'c' ),
			'level'   => in_array( $level, array( 'info', 'warning', 'error' ), true ) ? $level : 'info',
			'message' => self::sanitize( $message ),
		);

		// Niemals Geheimnisse protokollieren.
		if ( $context ) {
			$safe = array_diff_key( $context, array_flip( array( 'token', 'api_token', 'password', 'secret', 'key' ) ) );
			if ( $safe ) {
				$entry['context'] = $safe;
			}
		}

		array_unshift( $logs, $entry );
		update_option( self::OPTION, array_slice( $logs, 0, self::MAX_ENTRIES ), false );
	}

	/**
	 * Alle Einträge (neueste zuerst).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_logs(): array {
		$logs = get_option( self::OPTION, array() );
		return is_array( $logs ) ? array_values( array_filter( $logs, 'is_array' ) ) : array();
	}

	/**
	 * Protokoll leeren.
	 */
	public static function clear(): void {
		update_option( self::OPTION, array(), false );
	}

	/**
	 * Token aus Meldungen entfernen, HTML entfernen.
	 *
	 * @param string $message Meldung.
	 */
	private static function sanitize( string $message ): string {
		$token = (string) Settings::get( 'api_token', '' );
		if ( '' !== $token ) {
			$message = str_replace( $token, '[TOKEN]', $message );
		}
		return wp_strip_all_tags( $message );
	}
}
