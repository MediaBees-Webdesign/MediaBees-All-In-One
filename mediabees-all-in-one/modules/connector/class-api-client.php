<?php
/**
 * Verbindung zum Cockpit: Registrierung, Heartbeat und Berichte.
 *
 * Endpunkte, Header und Datenformat entsprechen dem Einzel-Plugin „MediaBees Connector“.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Connector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cockpit-API.
 */
final class Api_Client {

	/**
	 * Header für alle Anfragen ans Cockpit.
	 *
	 * @param bool $with_token Token mitschicken?
	 * @return array<string, string>
	 */
	private static function headers( bool $with_token = true ): array {
		$headers = array(
			'Content-Type'         => 'application/json',
			'X-MBC-Plugin-Version' => Connector_Module::VERSION,
		);
		if ( $with_token ) {
			$headers['X-MBC-Token'] = (string) Settings::get( 'api_token', '' );
		}
		return $headers;
	}

	/**
	 * Adresse eines Cockpit-Endpunkts.
	 *
	 * @param string $endpoint Endpunkt.
	 */
	private static function url( string $endpoint ): string {
		return rtrim( (string) Settings::get( 'cockpit_url', '' ), '/' ) . '/api/connector/' . ltrim( $endpoint, '/' );
	}

	/**
	 * Erlaubt für sichere HTTP-Anfragen zusätzlich den Port der eingetragenen Cockpit-URL
	 * (WordPress lässt sonst nur 80, 443 und 8080 zu).
	 *
	 * @param int[]  $ports Erlaubte Ports.
	 * @param string $host  Ziel-Host.
	 * @return int[]
	 */
	public static function allow_cockpit_port( $ports, $host = '' ): array {
		$ports  = is_array( $ports ) ? $ports : array();
		$url    = (string) Settings::get( 'cockpit_url', '' );
		$c_host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$c_port = (int) wp_parse_url( $url, PHP_URL_PORT );
		if ( $c_port > 0 && '' !== $c_host && strtolower( $c_host ) === strtolower( (string) $host ) ) {
			$ports[] = $c_port;
		}
		return $ports;
	}

	/**
	 * Sichere POST-Anfrage ans Cockpit.
	 *
	 * @param string               $url  Adresse.
	 * @param array<string, mixed> $args Argumente.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function request( string $url, array $args ) {
		add_filter( 'http_allowed_safe_ports', array( self::class, 'allow_cockpit_port' ), 10, 2 );
		$response = wp_safe_remote_post( $url, $args );
		remove_filter( 'http_allowed_safe_ports', array( self::class, 'allow_cockpit_port' ), 10 );
		return $response;
	}

	/**
	 * Daten ans Cockpit senden.
	 *
	 * @param string               $endpoint Endpunkt.
	 * @param array<string, mixed> $payload  Daten.
	 * @param bool                 $is_retry Zweiter Versuch nach Neuregistrierung?
	 */
	private static function post( string $endpoint, array $payload, bool $is_retry = false ): bool {
		if ( '' === (string) Settings::get( 'cockpit_url', '' ) ) {
			return false;
		}

		$response = self::request(
			self::url( $endpoint ),
			array(
				'timeout' => 15,
				'headers' => self::headers(),
				'body'    => (string) wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			Logger::log( 'API-Fehler (' . $endpoint . '): ' . $response->get_error_message(), 'error' );
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		// 401: Das Cockpit kennt diesen Token nicht (mehr) – z. B. aus einer geklonten Vorlage
		// oder im Cockpit erneuert. Einmal neu registrieren und wiederholen (gedrosselt).
		if ( 401 === $code && ! $is_retry && ! get_transient( 'mbc_reauth_try' ) ) {
			set_transient( 'mbc_reauth_try', 1, 10 * MINUTE_IN_SECONDS );
			Logger::log( 'Token vom Cockpit abgelehnt (401) -> Neuregistrierung wird versucht.', 'warning' );

			$result = self::auto_register();
			if ( ! empty( $result['success'] ) ) {
				return self::post( $endpoint, $payload, true );
			}
		}

		if ( $code < 200 || $code >= 300 ) {
			Logger::log( 'API HTTP-' . $code . ' bei ' . $endpoint, 'warning' );
			return false;
		}
		if ( Settings::get( 'debug_mode' ) ) {
			Logger::log( 'API OK: ' . $endpoint . ' (HTTP ' . $code . ')', 'info' );
		}
		return true;
	}

	/**
	 * Automatische Registrierung: Die Website meldet sich am Cockpit an und erhält Token und Site-ID.
	 *
	 * @return array{success:bool, message:string}
	 */
	public static function auto_register(): array {
		if ( '' === (string) Settings::get( 'cockpit_url', '' ) ) {
			return array(
				'success' => false,
				'message' => __( 'Keine Cockpit-URL eingetragen.', 'mediabees-all-in-one' ),
			);
		}

		$response = self::request(
			self::url( 'register' ),
			array(
				'timeout' => 15,
				'headers' => self::headers( false ),
				'body'    => (string) wp_json_encode(
					array(
						'site_url'   => get_site_url(),
						'site_title' => get_bloginfo( 'name' ),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			Logger::log( 'Auto-Registrierung fehlgeschlagen: ' . $response->get_error_message(), 'error' );
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$data = is_array( $data ) ? $data : array();

		if ( 200 === $code && ! empty( $data['token'] ) && is_scalar( $data['token'] ) ) {
			$site_id = is_scalar( $data['site_id'] ?? null ) ? sanitize_text_field( (string) $data['site_id'] ) : '';
			Settings::save(
				array(
					'api_token'     => sanitize_text_field( (string) $data['token'] ),
					'site_id'       => $site_id,
					'connected_at'  => current_time( 'c' ),
					// Für welche Adresse die Zugangsdaten gelten (Erkennung geklonter Installationen).
					'connected_url' => home_url(),
					'auto_connect'  => true,
				)
			);
			Logger::log( 'Auto-Registrierung erfolgreich. Site-ID: ' . $site_id, 'info' );
			return array(
				'success' => true,
				/* translators: %s: Site-ID */
				'message' => sprintf( __( 'Verbunden! Site-ID: %s', 'mediabees-all-in-one' ), $site_id ),
			);
		}

		$message = isset( $data['message'] ) && is_scalar( $data['message'] )
			? sanitize_text_field( (string) $data['message'] )
			/* translators: %d: HTTP-Statuscode */
			: sprintf( __( 'Unbekannter Fehler (HTTP %d)', 'mediabees-all-in-one' ), $code );
		Logger::log( 'Auto-Registrierung fehlgeschlagen: ' . $message, 'error' );
		return array(
			'success' => false,
			'message' => $message,
		);
	}

	/**
	 * Heartbeat (stündlich).
	 */
	public static function send_heartbeat(): bool {
		return self::post(
			'heartbeat',
			array(
				'site_url'       => get_site_url(),
				'wp_version'     => get_bloginfo( 'version' ),
				'php_version'    => PHP_VERSION,
				'plugin_version' => Connector_Module::VERSION,
				'aio_version'    => MBAIO_VERSION,
				'aio_modules'    => \MediaBees\AIO\Module_Guard::report(),
				'timestamp'      => time(),
			)
		);
	}

	/**
	 * Zustand der Website.
	 */
	public static function send_health(): bool {
		return self::post( 'health', Health::collect() );
	}

	/**
	 * Verfügbare Updates.
	 */
	public static function send_updates(): bool {
		return self::post( 'updates', Updates::collect() );
	}

	/**
	 * SEO-Angaben.
	 */
	public static function send_seo(): bool {
		return self::post( 'seo', Seo_Info::collect() );
	}

	/**
	 * Backup-Status.
	 */
	public static function send_backups(): bool {
		return self::post( 'backups', Backups::collect() );
	}

	/**
	 * Alle Berichte senden.
	 */
	public static function send_reports(): void {
		self::send_health();
		self::send_updates();
		self::send_seo();
		self::send_backups();
	}

	/**
	 * Ereignis melden.
	 *
	 * @param string               $type Ereignis.
	 * @param array<string, mixed> $data Daten.
	 */
	public static function send_event( string $type, array $data = array() ): bool {
		return self::post(
			'events',
			array(
				'event_type' => $type,
				'data'       => $data,
				'timestamp'  => time(),
			)
		);
	}
}
