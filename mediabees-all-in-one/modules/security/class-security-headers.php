<?php
/**
 * Security-Header: kleine Anweisungen an den Browser, die bei jeder Seite mitgeschickt werden.
 *
 * Gesetzt per PHP für Frontend, Anmeldeseite und Backend. Liefert ein Cache-Plugin Seiten
 * direkt über den Webserver aus (ohne PHP), fehlen sie dort – dafür gibt es auf der
 * Einstellungsseite die Prüfung und einen fertigen nginx-Block.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Security-Header.
 */
final class Security_Headers {

	/**
	 * Erlaubte HSTS-Laufzeiten (Sekunden).
	 */
	public const HSTS_AGES = array( 300, 86400, 2592000, 31536000 );

	/**
	 * Gesperrte Browser-Funktionen (Permissions-Policy). Vollbild, Autoplay, Bewegungssensoren
	 * und Zahlungen bleiben erlaubt – sonst gehen YouTube/Vimeo bzw. Apple/Google Pay nicht.
	 */
	public const PERMISSIONS = 'camera=(), microphone=(), geolocation=(), usb=(), browsing-topics=()';

	/**
	 * Einstellungen.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings;

	/**
	 * Konstruktor.
	 *
	 * @param array<string, mixed> $settings Einstellungen des Moduls.
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Ist überhaupt ein Header eingeschaltet?
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	public static function any( array $settings ): bool {
		foreach ( array( 'hdr_nosniff', 'hdr_referrer', 'hdr_frame', 'hdr_permissions', 'hdr_csp', 'hdr_hsts', 'hdr_powered_by' ) as $key ) {
			if ( ! empty( $settings[ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_filter( 'wp_headers', array( $this, 'frontend' ), 99 );
		// Nach WordPress (send_frame_options_header, Priorität 10), das hier selbst
		// X-Frame-Options und „frame-ancestors 'self'“ sendet.
		add_action( 'login_init', array( $this, 'send' ), 11 );
		add_action( 'admin_init', array( $this, 'send' ), 11 );
	}

	/**
	 * Header, die gesendet werden sollen (Name => Wert).
	 *
	 * @param array<string, mixed> $s           Einstellungen.
	 * @param bool                 $is_ssl      Läuft die Seite über HTTPS?
	 * @param bool                 $wp_protects Anmeldeseite/Backend: WordPress verbietet dort
	 *                                          das Einbetten selbst – das bleibt erhalten.
	 * @return array<string, string>
	 */
	public static function build( array $s, bool $is_ssl, bool $wp_protects = false ): array {
		$headers = array();
		if ( ! empty( $s['hdr_nosniff'] ) ) {
			$headers['X-Content-Type-Options'] = 'nosniff';
		}
		if ( ! empty( $s['hdr_referrer'] ) ) {
			$headers['Referrer-Policy'] = 'strict-origin-when-cross-origin';
		}
		if ( ! empty( $s['hdr_frame'] ) ) {
			$headers['X-Frame-Options'] = 'SAMEORIGIN';
		}
		if ( ! empty( $s['hdr_permissions'] ) ) {
			$headers['Permissions-Policy'] = self::PERMISSIONS;
		}
		if ( ! empty( $s['hdr_csp'] ) ) {
			$csp = array( "object-src 'none'", "base-uri 'self'" );
			if ( ! empty( $s['hdr_frame'] ) || $wp_protects ) {
				$csp[] = "frame-ancestors 'self'";
			}
			if ( $is_ssl ) {
				$csp[] = 'upgrade-insecure-requests';
			}
			$headers['Content-Security-Policy'] = implode( '; ', $csp );
		}
		if ( ! empty( $s['hdr_hsts'] ) && $is_ssl ) {
			$age = in_array( (int) $s['hsts_max_age'], self::HSTS_AGES, true ) ? (int) $s['hsts_max_age'] : self::HSTS_AGES[0];
			$headers['Strict-Transport-Security'] = 'max-age=' . $age . ( ! empty( $s['hsts_subdomains'] ) ? '; includeSubDomains' : '' );
		}
		return $headers;
	}

	/**
	 * Frontend: über WordPress (wp_headers), damit Cache-Plugins, die Header mitspeichern,
	 * sie übernehmen.
	 *
	 * @param mixed $headers Bisherige Header.
	 * @return mixed
	 */
	public function frontend( $headers ) {
		if ( ! is_array( $headers ) ) {
			return $headers;
		}
		foreach ( self::build( $this->settings, is_ssl() ) as $name => $value ) {
			$headers[ $name ] = $value;
		}
		if ( ! empty( $this->settings['hdr_powered_by'] ) && function_exists( 'header_remove' ) && ! headers_sent() ) {
			header_remove( 'X-Powered-By' );
		}
		return $headers;
	}

	/**
	 * Anmeldeseite und Backend.
	 */
	public function send(): void {
		if ( headers_sent() ) {
			return;
		}
		foreach ( self::build( $this->settings, is_ssl(), true ) as $name => $value ) {
			header( $name . ': ' . $value );
		}
		if ( ! empty( $this->settings['hdr_powered_by'] ) && function_exists( 'header_remove' ) ) {
			header_remove( 'X-Powered-By' );
		}
	}

	/**
	 * nginx-Block mit denselben Headern (für Seiten, die ein Cache ohne PHP ausliefert).
	 *
	 * @param array<string, mixed> $s Einstellungen.
	 */
	public static function nginx( array $s ): string {
		$lines = array( '# MediaBees All In One – Security-Header (in den server { … }-Block der Website)' );
		foreach ( self::build( $s, true ) as $name => $value ) {
			$lines[] = 'add_header ' . $name . ' "' . str_replace( '"', '\"', $value ) . '" always;';
		}
		if ( ! empty( $s['hdr_powered_by'] ) ) {
			$lines[] = 'fastcgi_hide_header X-Powered-By;';
		}
		return implode( "\n", $lines );
	}

	/**
	 * Startseite abrufen und die tatsächlich gesendeten Header prüfen.
	 *
	 * @param array<string, mixed> $s Einstellungen.
	 * @return array<string, mixed>
	 */
	public static function check( array $s ): array {
		$url      = home_url( '/' );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 5,
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
				'user-agent'  => 'Mozilla/5.0 (MediaBees Header-Check)',
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'error' => $response->get_error_message(),
				'time'  => time(),
			);
		}

		$values = array();
		$obj    = isset( $response['http_response'] ) && is_object( $response['http_response'] ) && method_exists( $response['http_response'], 'get_response_object' ) ? $response['http_response']->get_response_object() : null;
		$names  = array( 'X-Content-Type-Options', 'Referrer-Policy', 'X-Frame-Options', 'Permissions-Policy', 'Content-Security-Policy', 'Strict-Transport-Security', 'X-Powered-By' );
		foreach ( $names as $name ) {
			$list = array();
			if ( $obj && isset( $obj->headers ) && method_exists( $obj->headers, 'getValues' ) ) {
				$got = $obj->headers->getValues( $name );
				$list = is_array( $got ) ? $got : array();
			} else {
				$got  = wp_remote_retrieve_header( $response, $name );
				$list = '' === $got ? array() : (array) $got;
			}
			$values[ $name ] = array_values( array_map( 'strval', $list ) );
		}

		$expected = self::build( $s, 0 === strpos( $url, 'https://' ) );
		$rows     = array();
		foreach ( $names as $name ) {
			$got  = $values[ $name ];
			$want = $expected[ $name ] ?? null;
			if ( 'X-Powered-By' === $name ) {
				$status = $got ? ( ! empty( $s['hdr_powered_by'] ) ? 'present' : 'info' ) : 'removed';
			} elseif ( null === $want ) {
				$status = $got ? 'info' : 'off';
			} elseif ( ! $got ) {
				$status = 'missing';
			} elseif ( count( $got ) > 1 ) {
				$status = 'duplicate';
			} elseif ( strtolower( trim( $got[0] ) ) !== strtolower( $want ) ) {
				$status = 'different';
			} else {
				$status = 'ok';
			}
			$rows[] = array(
				'name'   => $name,
				'want'   => (string) $want,
				'got'    => $got,
				'status' => $status,
			);
		}
		return array(
			'url'  => $url,
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'rows' => $rows,
			'time' => time(),
		);
	}
}
