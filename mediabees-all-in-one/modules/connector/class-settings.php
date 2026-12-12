<?php
/**
 * Connector-Einstellungen (Verbindung zum MediaBees Cockpit).
 *
 * Gespeichert in derselben Option wie im Einzel-Plugin „MediaBees Connector“ (mbc_settings),
 * damit eine bestehende Verbindung (Site-ID, Token) beim Umstieg erhalten bleibt und im
 * Cockpit kein doppelter Eintrag entsteht.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Connector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Einstellungen.
 */
final class Settings {

	/**
	 * Option (gleicher Name wie im Einzel-Plugin).
	 */
	public const OPTION = 'mbc_settings';

	/**
	 * Feste Cockpit-URL für neue Verbindungen.
	 */
	public const DEFAULT_COCKPIT_URL = 'https://3.mediabees-cockpit.de';

	/**
	 * Zwischenspeicher.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Standardwerte.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			// Per Konstante überschreibbar (wie im Einzel-Plugin).
			'cockpit_url'   => defined( 'MBC_DEFAULT_COCKPIT_URL' ) ? (string) MBC_DEFAULT_COCKPIT_URL : self::DEFAULT_COCKPIT_URL,
			'site_id'       => '',
			'api_token'     => '',
			'send_interval' => 'hourly',
			'debug_mode'    => false,
			'connected_at'  => '',
			// Adresse, für die die gespeicherten Zugangsdaten ausgestellt wurden.
			'connected_url' => '',
			// Automatisch verbinden? Nach „Verbindung trennen“ aus, bis erneut verbunden wird.
			'auto_connect'  => true,
			// Ein-Klick-Login aus dem Cockpit (seit 1.72.0, Standard an).
			'sso_enabled'   => true,
		);
	}

	/**
	 * Soll sich die Website selbst beim Cockpit anmelden?
	 */
	public static function may_auto_connect(): bool {
		return '' !== (string) self::get( 'cockpit_url', '' ) && ! self::is_connected() && false !== self::get( 'auto_connect', true );
	}

	/**
	 * Alle Einstellungen (gespeicherte Werte mit Standardwerten ergänzt).
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Einzelwert.
	 *
	 * @param string $key      Schlüssel.
	 * @param mixed  $fallback Ersatzwert.
	 * @return mixed
	 */
	public static function get( string $key, $fallback = null ) {
		return self::all()[ $key ] ?? $fallback;
	}

	/**
	 * Einzelwert speichern.
	 *
	 * @param string $key   Schlüssel.
	 * @param mixed  $value Wert.
	 */
	public static function set( string $key, $value ): void {
		$all         = self::all();
		$all[ $key ] = $value;
		update_option( self::OPTION, $all, false );
		self::$cache = $all;
	}

	/**
	 * Mehrere Werte speichern (nur bekannte Schlüssel).
	 *
	 * @param array<string, mixed> $data Werte.
	 */
	public static function save( array $data ): void {
		$clean = array_intersect_key( $data, self::defaults() );
		$all   = array_merge( self::all(), $clean );
		update_option( self::OPTION, $all, false );
		self::$cache = $all;
	}

	/**
	 * Zwischenspeicher verwerfen (z. B. nach Änderungen über die Settings API).
	 */
	public static function flush_cache(): void {
		self::$cache = null;
	}

	/**
	 * Mit dem Cockpit verbunden?
	 */
	public static function is_connected(): bool {
		$s = self::all();
		return ! empty( $s['cockpit_url'] ) && ! empty( $s['api_token'] ) && ! empty( $s['site_id'] );
	}

	/**
	 * Cockpit-URL bereinigen: nur http(s), ohne abschließenden Slash.
	 *
	 * @param mixed $value Rohwert.
	 */
	public static function sanitize_url( $value ): string {
		$url = is_string( $value ) ? esc_url_raw( trim( $value ), array( 'http', 'https' ) ) : '';
		return untrailingslashit( $url );
	}

	/**
	 * Bereinigung für die Settings API. Wird auch bei internen update_option()-Aufrufen
	 * ausgeführt – deshalb idempotent: unbekannte Schlüssel (z. B. alte Mail-Relay-Werte des
	 * Einzel-Plugins) bleiben erhalten, bekannte werden typgerecht bereinigt.
	 *
	 * Kommt der Wert aus dem Formular (Feld „_form“), werden nur die Formularfelder
	 * übernommen; Token und Site-ID nur, wenn noch keine Verbindung besteht.
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $value ): array {
		$value = is_array( $value ) ? $value : array();

		if ( ! empty( $value['_form'] ) ) {
			$current = get_option( self::OPTION, array() );
			$current = wp_parse_args( is_array( $current ) ? $current : array(), self::defaults() );

			// Feld wird nach dem Verbinden nicht mehr angezeigt – dann bleibt die Adresse erhalten.
			if ( array_key_exists( 'cockpit_url', $value ) ) {
				$current['cockpit_url'] = self::sanitize_url( $value['cockpit_url'] );
			}
			$current['debug_mode']  = ! empty( $value['debug_mode'] );
			$current['sso_enabled'] = ! empty( $value['sso_enabled'] );

			$connected = '' !== (string) $current['api_token'] && '' !== (string) $current['site_id'];
			if ( ! $connected ) {
				if ( isset( $value['site_id'] ) && is_string( $value['site_id'] ) ) {
					$current['site_id'] = trim( sanitize_text_field( $value['site_id'] ) );
				}
				// Token: leeres Feld = gespeicherten Token behalten (er wird nicht angezeigt).
				if ( isset( $value['api_token'] ) && is_string( $value['api_token'] ) && '' !== trim( $value['api_token'] ) ) {
					$current['api_token'] = trim( sanitize_text_field( $value['api_token'] ) );
				}
				if ( '' !== $current['api_token'] && '' !== $current['site_id'] ) {
					$current['auto_connect'] = true;
					if ( '' === (string) $current['connected_url'] ) {
						$current['connected_url'] = home_url();
						$current['connected_at']  = current_time( 'c' );
					}
				}
			}
			$value = $current;
		}

		foreach ( array( 'site_id', 'api_token', 'connected_at', 'connected_url', 'send_interval' ) as $key ) {
			if ( array_key_exists( $key, $value ) ) {
				$value[ $key ] = is_scalar( $value[ $key ] ) ? trim( sanitize_text_field( (string) $value[ $key ] ) ) : '';
			}
		}
		if ( array_key_exists( 'cockpit_url', $value ) ) {
			$value['cockpit_url'] = self::sanitize_url( $value['cockpit_url'] );
		}
		foreach ( array( 'debug_mode', 'auto_connect', 'sso_enabled' ) as $key ) {
			if ( array_key_exists( $key, $value ) ) {
				$value[ $key ] = (bool) $value[ $key ];
			}
		}
		unset( $value['_form'] );
		self::$cache = null;
		return $value;
	}

	/**
	 * Optionsname-Liste für die Deinstallation.
	 *
	 * @return string[]
	 */
	public static function all_options(): array {
		return array(
			self::OPTION,
			Logger::OPTION,
			Health::VERSION_STORE_KEY,
			Health::UPDATE_LOG_KEY,
			'mbc_identity_checked',
		);
	}
}
