<?php
/**
 * Link-Prüfung: eine interne Adresse prüfen.
 *
 * Dateien im Upload-Ordner werden direkt auf dem Server nachgesehen; alles andere ruft die
 * Website bei sich selbst ab – wie ein nicht angemeldeter Besucher.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Link_Checker;

use WP_Error;
use WP_Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prüfung einer Adresse.
 */
final class Checker {

	/**
	 * Header, an dem die eigenen Abrufe erkannt werden (damit sie z. B. nicht im 404-Protokoll
	 * landen und nicht auf die Startseite umgeleitet werden).
	 */
	public const HEADER = 'X-MBAIO-Link-Check';

	/**
	 * Höchstzahl an Weiterleitungen, denen gefolgt wird.
	 */
	private const MAX_HOPS = 5;

	/**
	 * Geheimer Wert für den Header (je Website verschieden).
	 */
	public static function token(): string {
		return hash_hmac( 'sha256', 'mbaio-link-check', wp_salt( 'nonce' ) );
	}

	/**
	 * Ist die aktuelle Anfrage ein Abruf der Link-Prüfung?
	 */
	public static function is_check_request(): bool {
		$sent = isset( $_SERVER['HTTP_X_MBAIO_LINK_CHECK'] ) ? (string) $_SERVER['HTTP_X_MBAIO_LINK_CHECK'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Wird nur verglichen.
		return '' !== $sent && hash_equals( self::token(), $sent );
	}

	/**
	 * Filter: eigene Abrufe nicht protokollieren bzw. nicht umleiten.
	 *
	 * @param mixed $skip Bisheriger Wert.
	 * @return mixed
	 */
	public static function skip_for_check( $skip ) {
		return self::is_check_request() ? true : $skip;
	}

	/**
	 * Adresse prüfen.
	 *
	 * @param string $url Adresse.
	 * @return array{status:string, code:int, final:string, message:string}
	 */
	public static function check( string $url ): array {
		if ( Contact::handles( $url ) ) {
			return Contact::check( $url );
		}
		$local = self::local_file( $url );
		if ( null === $local ) {
			return self::fetch( $url );
		}
		if ( is_file( $local ) ) {
			return self::result( 'ok', 200 );
		}
		// Fehlt die Datei auf dem Server, zählt sie nur als vorhanden, wenn sie trotzdem direkt
		// als Datei ausgeliefert wird (z. B. aus einem ausgelagerten Speicher).
		$response = self::request( $url );
		if ( ! is_wp_error( $response ) ) {
			$code = (int) wp_remote_retrieve_response_code( $response );
			$type = (string) wp_remote_retrieve_header( $response, 'content-type' );
			if ( $code >= 200 && $code < 300 && false === stripos( $type, 'text/html' ) ) {
				return self::result( 'ok', $code );
			}
		}
		return self::result( 'broken', 404, __( 'Datei nicht vorhanden', 'mediabees-all-in-one' ) );
	}

	/**
	 * Ergebnis zusammenstellen.
	 *
	 * @param string $status  ok, redirect, broken oder unknown.
	 * @param int    $code    HTTP-Code.
	 * @param string $message Hinweis.
	 * @param string $final   Ziel einer Weiterleitung.
	 * @return array{status:string, code:int, final:string, message:string}
	 */
	private static function result( string $status, int $code, string $message = '', string $final = '' ): array {
		return array(
			'status'  => $status,
			'code'    => $code,
			'final'   => $final,
			'message' => $message,
		);
	}

	/**
	 * Pfad einer Datei im Upload-Ordner oder null.
	 *
	 * @param string $url Adresse.
	 */
	private static function local_file( string $url ): ?string {
		$uploads = wp_get_upload_dir();
		$prefix  = rtrim( (string) wp_parse_url( (string) $uploads['baseurl'], PHP_URL_PATH ), '/' ) . '/';
		$path    = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( '/' === $prefix || 0 !== strpos( $path, $prefix ) || null !== wp_parse_url( $url, PHP_URL_QUERY ) ) {
			return null;
		}
		$rel = rawurldecode( substr( $path, strlen( $prefix ) ) );
		if ( '' === $rel || false !== strpos( $rel, '..' ) || false !== strpos( $rel, "\0" ) ) {
			return null;
		}
		return trailingslashit( (string) $uploads['basedir'] ) . $rel;
	}

	/**
	 * Adresse abrufen und Weiterleitungen folgen (nur intern).
	 *
	 * @param string $url Adresse.
	 * @return array{status:string, code:int, final:string, message:string}
	 */
	private static function fetch( string $url ): array {
		$current = $url;
		$first   = 0;
		$seen    = array();
		for ( $hop = 0; $hop <= self::MAX_HOPS; $hop++ ) {
			$response = self::request( $current );
			if ( is_wp_error( $response ) ) {
				/* translators: %s: Fehlermeldung */
				return self::result( 'unknown', 0, sprintf( __( 'Nicht erreichbar: %s', 'mediabees-all-in-one' ), $response->get_error_message() ) );
			}
			$code = (int) wp_remote_retrieve_response_code( $response );

			if ( $code >= 300 && $code < 400 ) {
				$location = wp_remote_retrieve_header( $response, 'location' );
				$location = is_array( $location ) ? (string) end( $location ) : (string) $location;
				if ( '' === $location ) {
					/* translators: %d: HTTP-Code */
					return self::result( 'unknown', $code, sprintf( __( 'Weiterleitung ohne Ziel (Code %d)', 'mediabees-all-in-one' ), $code ) );
				}
				$next    = WP_Http::make_absolute_url( $location, $current );
				$first   = $first ? $first : $code;
				$seen[]  = $current;
				$host    = (string) wp_parse_url( $next, PHP_URL_HOST );
				if ( '' !== $host && ( ! Extractor::is_internal( $host ) || ! Extractor::allowed_port( wp_parse_url( $next, PHP_URL_PORT ) ) ) ) {
					return self::result( 'redirect', $first, __( 'Weiterleitung auf eine andere Website', 'mediabees-all-in-one' ), $next );
				}
				if ( in_array( $next, $seen, true ) || self::MAX_HOPS === $hop ) {
					return self::result( 'broken', $first, __( 'Weiterleitungsschleife', 'mediabees-all-in-one' ), $next );
				}
				$current = $next;
				continue;
			}

			if ( $code >= 200 && $code < 300 ) {
				return $first ? self::result( 'redirect', $first, __( 'Link führt über eine Weiterleitung', 'mediabees-all-in-one' ), $current ) : self::result( 'ok', $code );
			}
			$final = $first ? $current : '';
			if ( 404 === $code ) {
				return self::result( 'broken', $code, $first ? __( 'Weiterleitung führt zu einer Seite, die es nicht gibt', 'mediabees-all-in-one' ) : __( 'Seite nicht gefunden', 'mediabees-all-in-one' ), $final );
			}
			if ( 410 === $code ) {
				return self::result( 'broken', $code, __( 'Seite wurde entfernt', 'mediabees-all-in-one' ), $final );
			}
			if ( $code >= 500 ) {
				return self::result( 'broken', $code, __( 'Serverfehler', 'mediabees-all-in-one' ), $final );
			}
			/* translators: %d: HTTP-Code */
			return self::result( 'unknown', $code, sprintf( __( 'Nicht prüfbar (Code %d)', 'mediabees-all-in-one' ), $code ), $final );
		}
		return self::result( 'broken', $first, __( 'Weiterleitungsschleife', 'mediabees-all-in-one' ), $current );
	}

	/**
	 * Einzelner Abruf (ohne Weiterleitungen, ohne Cookies, nur der Anfang der Antwort).
	 *
	 * @param string $url Adresse.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function request( string $url ) {
		return wp_remote_get(
			$url,
			array(
				'timeout'             => 15,
				'redirection'         => 0,
				'limit_response_size' => 4096,
				'sslverify'           => (bool) apply_filters( 'https_local_ssl_verify', false ),
				'user-agent'          => 'Mozilla/5.0 (compatible; MediaBees-Link-Check)',
				'headers'             => array(
					self::HEADER    => self::token(),
					'Cache-Control' => 'no-cache',
				),
			)
		);
	}

	/**
	 * Vorab prüfen, ob die Website sich selbst abrufen kann.
	 *
	 * @return true|WP_Error
	 */
	public static function preflight() {
		$result = self::fetch( home_url( '/' ) );
		if ( in_array( $result['status'], array( 'ok', 'redirect' ), true ) ) {
			return true;
		}
		if ( 401 === $result['code'] ) {
			$message = __( 'Die Website ist durch eine HTTP-Anmeldung geschützt – die Prüfung kann die Seiten nicht abrufen.', 'mediabees-all-in-one' );
		} elseif ( 503 === $result['code'] ) {
			$message = __( 'Die Startseite antwortet mit „503 – nicht verfügbar“, z. B. weil der Wartungsmodus aktiv ist. Bitte nach dem Wartungsmodus erneut prüfen.', 'mediabees-all-in-one' );
		} elseif ( 0 === $result['code'] ) {
			/* translators: %s: Fehlermeldung */
			$message = sprintf( __( 'Die Website kann sich selbst nicht abrufen (%s). Häufige Ursache: Der Server oder eine Firewall blockiert Anfragen an sich selbst.', 'mediabees-all-in-one' ), $result['message'] );
		} else {
			/* translators: %d: HTTP-Code */
			$message = sprintf( __( 'Die Startseite antwortet mit Code %d – die Prüfung wurde abgebrochen.', 'mediabees-all-in-one' ), $result['code'] );
		}
		return new WP_Error( 'mbaio_lc_preflight', $message );
	}
}
