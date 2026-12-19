<?php
/**
 * SSL-Zertifikat der eigenen Domain: Ist es gültig, wann läuft es ab?
 *
 * Der Server baut dafür eine TLS-Verbindung zur eigenen Domain auf und liest das Zertifikat aus.
 * Kein externer Dienst. Ergebnis 1 Tag zwischengespeichert (bei Fehlern 1 Stunde).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SSL-Informationen.
 */
final class Ssl_Info {

	/**
	 * Zwischenspeicher.
	 */
	private const CACHE = 'mbaio_ssl_info';

	/**
	 * Ab so vielen Resttagen gilt das Zertifikat als „läuft bald ab“.
	 */
	public const WARN_DAYS = 14;

	/**
	 * Zeitlimit für den Verbindungsaufbau (Sekunden).
	 */
	private const TIMEOUT = 8;

	/**
	 * Ergebnis (zwischengespeichert).
	 *
	 * @return array{status:string, expires:int, days:int, issuer:string, error:string, checked:int}
	 *         status: ok | expiring | expired | invalid | nohttps | unreachable
	 */
	public static function get(): array {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) && isset( $cached['status'], $cached['checked'] ) ) {
			return self::with_days( $cached );
		}
		$result = self::check();
		$ttl    = in_array( $result['status'], array( 'ok', 'expiring', 'nohttps' ), true ) ? DAY_IN_SECONDS : HOUR_IN_SECONDS;
		set_transient( self::CACHE, $result, $ttl );
		return self::with_days( $result );
	}

	/**
	 * Zwischenspeicher verwerfen („Neu prüfen“).
	 */
	public static function forget(): void {
		delete_transient( self::CACHE );
	}

	/**
	 * Resttage und Zustand neu berechnen (das Ergebnis kann einen Tag alt sein).
	 *
	 * @param array<string, mixed> $result Ergebnis.
	 * @return array{status:string, expires:int, days:int, issuer:string, error:string, checked:int}
	 */
	private static function with_days( array $result ): array {
		$out = array(
			'status'  => (string) ( $result['status'] ?? 'unreachable' ),
			'expires' => (int) ( $result['expires'] ?? 0 ),
			'days'    => 0,
			'issuer'  => (string) ( $result['issuer'] ?? '' ),
			'error'   => (string) ( $result['error'] ?? '' ),
			'checked' => (int) ( $result['checked'] ?? 0 ),
		);
		if ( $out['expires'] > 0 && in_array( $out['status'], array( 'ok', 'expiring', 'expired' ), true ) ) {
			$now         = self::now();
			$out['days'] = (int) floor( ( $out['expires'] - $now ) / DAY_IN_SECONDS );
			if ( $out['expires'] <= $now ) {
				$out['status'] = 'expired';
				$out['days']   = 0;
			} elseif ( $out['days'] <= self::WARN_DAYS ) {
				$out['status'] = 'expiring';
			} else {
				$out['status'] = 'ok';
			}
		}
		return $out;
	}

	/**
	 * Aktuelle Zeit (Filter für Tests).
	 */
	private static function now(): int {
		return (int) apply_filters( 'mbaio_ssl_check_time', time() );
	}

	/**
	 * Zertifikat prüfen (ohne Zwischenspeicher).
	 *
	 * @return array{status:string, expires:int, issuer:string, error:string, checked:int}
	 */
	public static function check(): array {
		$result = array(
			'status'  => 'unreachable',
			'expires' => 0,
			'issuer'  => '',
			'error'   => '',
			'checked' => time(),
		);
		$home = (string) home_url( '/' );
		if ( 'https' !== strtolower( (string) wp_parse_url( $home, PHP_URL_SCHEME ) ) ) {
			$result['status'] = 'nohttps';
			return $result;
		}
		$host = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
		$port = (int) ( wp_parse_url( $home, PHP_URL_PORT ) ?? 443 );
		/**
		 * Ziel der Prüfung (für Tests). Rückgabe [ Host für die Verbindung, Port ].
		 */
		$target = (array) apply_filters( 'mbaio_ssl_target', array( $host, $port ) );
		$conn   = (string) ( $target[0] ?? $host );
		$port   = (int) ( $target[1] ?? $port );
		if ( '' === $host || ! function_exists( 'openssl_x509_parse' ) || ! function_exists( 'stream_socket_client' ) ) {
			return $result;
		}

		$cafile = (string) apply_filters( 'mbaio_ssl_cafile', ABSPATH . WPINC . '/certificates/ca-bundle.crt' );
		$first  = self::fetch( $conn, $port, $host, true, $cafile );
		if ( null !== $first['cert'] ) {
			$parsed = self::parse( $first['cert'] );
			$result = array_merge( $result, $parsed );
			$result['status'] = 'ok'; // Ablauf rechnet with_days().
			return $result;
		}
		// Prüfung fehlgeschlagen: ohne Prüfung erneut verbinden – kommt dann ein Zertifikat, ist es ungültig.
		$second = self::fetch( $conn, $port, $host, false, $cafile );
		if ( null === $second['cert'] ) {
			$result['error'] = self::clean_error( $first['error'] );
			return $result; // unreachable
		}
		$parsed = self::parse( $second['cert'] );
		$result = array_merge( $result, $parsed );
		if ( $parsed['expires'] > 0 && $parsed['expires'] <= self::now() ) {
			$result['status'] = 'expired';
		} else {
			$result['status'] = 'invalid';
			$result['error']  = self::clean_error( $first['error'] );
		}
		return $result;
	}

	/**
	 * TLS-Verbindung aufbauen und Zertifikat lesen.
	 *
	 * @param string $conn   Host der Verbindung.
	 * @param int    $port   Port.
	 * @param string $name   Erwarteter Name im Zertifikat.
	 * @param bool   $verify Zertifikat prüfen.
	 * @param string $cafile Stammzertifikate.
	 * @return array{cert:mixed, error:string}
	 */
	private static function fetch( string $conn, int $port, string $name, bool $verify, string $cafile ): array {
		$ssl = array(
			'capture_peer_cert' => true,
			'verify_peer'       => $verify,
			'verify_peer_name'  => $verify,
			'allow_self_signed' => ! $verify,
			'peer_name'         => $name,
			'SNI_enabled'       => true,
		);
		if ( $verify && is_readable( $cafile ) ) {
			$ssl['cafile'] = $cafile;
		}
		$context = stream_context_create( array( 'ssl' => $ssl ) );
		$errors  = array();
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Nur Meldungstext einsammeln.
		set_error_handler(
			static function ( $no, $str ) use ( &$errors ) {
				$errors[] = (string) $str;
				return true;
			}
		);
		try {
			$socket = stream_socket_client( 'ssl://' . $conn . ':' . $port, $errno, $errstr, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context );
		} catch ( \Throwable $e ) {
			$socket   = false;
			$errors[] = $e->getMessage();
		} finally {
			restore_error_handler();
		}
		if ( ! is_resource( $socket ) ) {
			$msg = '' !== (string) ( $errstr ?? '' ) ? (string) $errstr : implode( ' ', $errors );
			return array(
				'cert'  => null,
				'error' => $msg,
			);
		}
		$params = stream_context_get_params( $socket );
		fclose( $socket ); // phpcs:ignore WordPress.WP_SystemFunctions.NotUsingWPFilesystem
		$cert = $params['options']['ssl']['peer_certificate'] ?? null;
		return array(
			'cert'  => $cert,
			'error' => '',
		);
	}

	/**
	 * Ablaufdatum und Aussteller.
	 *
	 * @param mixed $cert Zertifikat.
	 * @return array{expires:int, issuer:string}
	 */
	private static function parse( $cert ): array {
		$data   = openssl_x509_parse( $cert );
		$issuer = '';
		if ( is_array( $data ) && isset( $data['issuer'] ) && is_array( $data['issuer'] ) ) {
			$issuer = (string) ( $data['issuer']['O'] ?? $data['issuer']['CN'] ?? '' );
		}
		return array(
			'expires' => is_array( $data ) ? (int) ( $data['validTo_time_t'] ?? 0 ) : 0,
			'issuer'  => mb_substr( sanitize_text_field( $issuer ), 0, 80 ),
		);
	}

	/**
	 * Fehlermeldung kürzen (ohne Pfade und Fachbegriffe-Ketten).
	 *
	 * @param string $error Meldung.
	 */
	private static function clean_error( string $error ): string {
		$error = (string) preg_replace( '/^stream_socket_client\(\):\s*/', '', $error );
		if ( preg_match( '/certificate verify failed|did not match expected CN|Peer certificate CN/i', $error ) ) {
			if ( preg_match( '/did not match|CN=/i', $error ) ) {
				return __( 'Name passt nicht zur Domain', 'mediabees-all-in-one' );
			}
			return __( 'Zertifikat nicht vertrauenswürdig', 'mediabees-all-in-one' );
		}
		return mb_substr( sanitize_text_field( $error ), 0, 120 );
	}
}
