<?php
/**
 * Allgemeine Plugin-Einstellungen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zugriff auf die Option mbaio_settings.
 */
final class Settings {

	/**
	 * Name der Option.
	 */
	public const OPTION = 'mbaio_settings';

	/**
	 * Standardwerte.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'delete_data_on_uninstall' => true,
		);
	}

	/**
	 * Alle Einstellungen (mit Standardwerten ergänzt).
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$value = get_option( self::OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		return array_merge( self::defaults(), $value );
	}

	/**
	 * Einzelner Wert.
	 *
	 * @param string $key Schlüssel.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Bereinigt Formulareingaben.
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $value ): array {
		$value = is_array( $value ) ? $value : array();
		return array(
			'delete_data_on_uninstall' => ! empty( $value['delete_data_on_uninstall'] ),
		);
	}
}
