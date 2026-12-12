<?php
/**
 * Adressen vereinheitlichen: alte Adressen (Quelle), Ziele und aufgerufene Adressen.
 *
 * Eine Adresse wird immer relativ zur Startseite gespeichert (bei Installationen in
 * Unterordnern ohne den Ordner), ohne abschließenden Schrägstrich und dekodiert
 * (Umlaute lesbar). Für den Vergleich zählt die Kleinschreibung nicht.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Redirects;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hilfsfunktionen für Adressen.
 */
final class Path {

	/**
	 * Maximale Länge einer Adresse.
	 */
	public const MAX_LENGTH = 2000;

	/**
	 * Bereiche von WordPress, die nicht weitergeleitet werden dürfen.
	 */
	private const RESERVED = '#^/(?:wp-admin|wp-includes|wp-json|wp-login\.php|wp-cron\.php|xmlrpc\.php)(?:[/?]|$)#i';

	/**
	 * Parameter, die im 404-Protokoll weggelassen werden: Tracking-Kennungen und Namen,
	 * hinter denen sich persönliche Daten oder Zugangsdaten verbergen können.
	 */
	private const TRACKING = '/^(?:utm_[a-z_]+|fbclid|gclid|gbraid|wbraid|msclkid|dclid|mc_cid|mc_eid|_ga|_gl|igshid|yclid|ttclid|srsltid|e-?mail|mail|token|access_token|auth|code|key|api_?key|pass(?:wor[dt])?|pwd|session|sid|phone|tel|name|vorname|nachname)$/i';

	/**
	 * Alte Adresse aus einer Eingabe (Formular oder CSV).
	 *
	 * @param mixed $input Eingabe, z. B. „/alte-seite/“ oder „https://example.de/alte-seite/“.
	 * @return string|WP_Error Vereinheitlichte Adresse, z. B. „/alte-seite“.
	 */
	public static function source_from_input( $input ) {
		$input = is_scalar( $input ) ? trim( (string) $input ) : '';
		if ( '' === $input ) {
			return new WP_Error( 'mbaio_source_empty', __( 'Bitte gib die alte Adresse an.', 'mediabees-all-in-one' ) );
		}
		if ( strlen( $input ) > self::MAX_LENGTH ) {
			return new WP_Error( 'mbaio_source_long', __( 'Die alte Adresse ist zu lang.', 'mediabees-all-in-one' ) );
		}

		$input = self::add_scheme( $input );

		if ( preg_match( '#^(?:[a-z][a-z0-9+.\-]*:)?//#i', $input ) ) {
			$parts = wp_parse_url( $input );
			if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) {
				return new WP_Error( 'mbaio_source_invalid', __( 'Die alte Adresse ist ungültig.', 'mediabees-all-in-one' ) );
			}
			if ( ! self::is_own_host( (string) $parts['host'] ) ) {
				return new WP_Error( 'mbaio_source_foreign', __( 'Die alte Adresse muss auf dieser Website liegen. Gib am besten nur den Pfad an, z. B. /alte-seite/.', 'mediabees-all-in-one' ) );
			}
			$path  = (string) ( $parts['path'] ?? '/' );
			$query = (string) ( $parts['query'] ?? '' );
		} else {
			$input = (string) preg_replace( '/#.*$/s', '', $input );
			$split = explode( '?', $input, 2 );
			$path  = $split[0];
			$query = $split[1] ?? '';
		}

		$normalized = self::normalize( $path, $query, true );
		if ( '' === $normalized ) {
			return new WP_Error( 'mbaio_source_invalid', __( 'Die alte Adresse ist ungültig.', 'mediabees-all-in-one' ) );
		}
		if ( '/' === $normalized ) {
			return new WP_Error( 'mbaio_source_home', __( 'Die Startseite kann nicht weitergeleitet werden.', 'mediabees-all-in-one' ) );
		}
		if ( preg_match( self::RESERVED, $normalized ) ) {
			return new WP_Error( 'mbaio_source_reserved', __( 'Adressen des WordPress-Systems (z. B. /wp-admin/ oder /wp-login.php) können nicht weitergeleitet werden.', 'mediabees-all-in-one' ) );
		}
		return $normalized;
	}

	/**
	 * Ziel aus einer Eingabe: Pfad dieser Website („/neue-seite/“) oder vollständige URL.
	 *
	 * @param mixed $input Eingabe.
	 * @return string|WP_Error Ziel, wie es gespeichert wird.
	 */
	public static function target_from_input( $input ) {
		$input = is_scalar( $input ) ? trim( (string) $input ) : '';
		if ( '' === $input ) {
			return new WP_Error( 'mbaio_target_empty', __( 'Bitte gib das Ziel an.', 'mediabees-all-in-one' ) );
		}
		if ( strlen( $input ) > self::MAX_LENGTH ) {
			return new WP_Error( 'mbaio_target_long', __( 'Das Ziel ist zu lang.', 'mediabees-all-in-one' ) );
		}
		if ( preg_match( '/[\x00-\x1F\x7F\s]/', $input ) ) {
			return new WP_Error( 'mbaio_target_invalid', __( 'Das Ziel darf keine Leerzeichen oder Steuerzeichen enthalten.', 'mediabees-all-in-one' ) );
		}

		$input = self::add_scheme( $input );

		if ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $input ) ) {
			$parts = wp_parse_url( $input );
			if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
				return new WP_Error( 'mbaio_target_scheme', __( 'Das Ziel muss mit https:// oder http:// beginnen oder ein Pfad dieser Website sein (z. B. /neue-seite/).', 'mediabees-all-in-one' ) );
			}
			$url = esc_url_raw( $input, array( 'http', 'https' ) );
			if ( '' === $url ) {
				return new WP_Error( 'mbaio_target_invalid', __( 'Das Ziel ist ungültig.', 'mediabees-all-in-one' ) );
			}
			return $url;
		}

		// Pfad dieser Website. Führende (Back-)Slashes auf einen reduzieren, sonst würde
		// z. B. „//andere-domain.de“ oder „\/andere-domain.de“ auf eine fremde Domain führen.
		$input = '/' . ltrim( str_replace( '\\', '/', $input ), '/' );
		$url = esc_url_raw( 'http://x.invalid' . $input, array( 'http' ) );
		if ( '' === $url ) {
			return new WP_Error( 'mbaio_target_invalid', __( 'Das Ziel ist ungültig.', 'mediabees-all-in-one' ) );
		}
		$path = substr( $url, strlen( 'http://x.invalid' ) );
		$path = '/' . ltrim( $path, '/' );
		return $path;
	}

	/**
	 * Ergänzt https://, wenn eine Adresse ohne Protokoll mit „www.“ oder dem Namen dieser
	 * Website beginnt (z. B. „www.example.de/seite“). Sonst würde sie als Pfad gelten.
	 * „//host/pfad“ wird ebenfalls als vollständige Adresse behandelt.
	 *
	 * @param string $input Eingabe.
	 */
	private static function add_scheme( string $input ): string {
		if ( 0 === strpos( $input, '//' ) ) {
			return 'https:' . $input;
		}
		if ( preg_match( '#^([a-z0-9][a-z0-9.\-]*\.[a-z0-9\-]+)(?::\d+)?(?:[/?\#]|$)#i', $input, $m ) && ( 0 === stripos( $m[1], 'www.' ) || self::is_own_host( $m[1] ) ) ) {
			return 'https://' . $input;
		}
		return $input;
	}

	/**
	 * Vollständige URL eines gespeicherten Ziels.
	 *
	 * @param string $target Gespeichertes Ziel.
	 */
	public static function target_url( string $target ): string {
		if ( '' === $target ) {
			return '';
		}
		if ( '/' === $target[0] && 0 !== strpos( $target, '//' ) ) {
			return home_url( $target );
		}
		return $target;
	}

	/**
	 * Vergleichsschlüssel eines internen Ziels (oder '' bei externen Zielen).
	 *
	 * @param string $target Gespeichertes Ziel.
	 */
	public static function internal_target_key( string $target ): string {
		if ( '' === $target ) {
			return '';
		}
		if ( '/' === $target[0] && 0 !== strpos( $target, '//' ) ) {
			$parts = explode( '?', (string) preg_replace( '/#.*$/s', '', $target ), 2 );
			return self::key( self::normalize( $parts[0], $parts[1] ?? '', true ) );
		}
		$parts = wp_parse_url( $target );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! self::is_own_host( (string) $parts['host'] ) ) {
			return '';
		}
		return self::key( self::normalize( (string) ( $parts['path'] ?? '/' ), (string) ( $parts['query'] ?? '' ), true ) );
	}

	/**
	 * Die aufgerufene Adresse (relativ zur Startseite).
	 *
	 * @param bool $strip_tracking Tracking-Parameter entfernen (für das Protokoll).
	 * @return array{path:string, query:string, full:string, valid:string} „valid“ ist leer, wenn die Adresse ungültig ist.
	 */
	public static function current_request( bool $strip_tracking = false ): array {
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Wird in normalize() bereinigt.
		$uri   = (string) preg_replace( '/#.*$/s', '', $uri );
		$split = explode( '?', $uri, 2 );
		$query = $split[1] ?? '';
		if ( $strip_tracking ) {
			$query = self::strip_tracking( $query );
		}
		$path = self::normalize( $split[0], '', true );
		$full = self::normalize( $split[0], $query, true );
		return array(
			'path'  => '' === $path ? '/' : $path,
			'query' => $query,
			'full'  => '' === $full ? '/' : $full,
			'valid' => $full,
		);
	}

	/**
	 * Vergleichsschlüssel (unabhängig von Groß-/Kleinschreibung).
	 *
	 * @param string $normalized Vereinheitlichte Adresse.
	 */
	public static function key( string $normalized ): string {
		return md5( mb_strtolower( $normalized, 'UTF-8' ) );
	}

	/**
	 * Vereinheitlicht Pfad und Abfrage.
	 *
	 * @param string $path           Pfad (evtl. kodiert, evtl. mit Unterordner der Installation).
	 * @param string $query          Abfrage ohne „?“.
	 * @param bool   $strip_home     Unterordner der Installation entfernen.
	 * @return string Adresse oder '' bei ungültigen Zeichen.
	 */
	public static function normalize( string $path, string $query, bool $strip_home ): string {
		$path = self::decode( str_replace( '\\', '/', $path ) );
		$path = '/' . ltrim( $path, '/' );
		$path = (string) preg_replace( '#/{2,}#', '/', $path );

		if ( $strip_home ) {
			$home = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
			if ( '' !== $home ) {
				$lower_home = mb_strtolower( $home, 'UTF-8' );
				$lower_path = mb_strtolower( $path, 'UTF-8' );
				if ( $lower_path === $lower_home ) {
					$path = '/';
				} elseif ( 0 === strpos( $lower_path, $lower_home . '/' ) ) {
					$path = substr( $path, strlen( $home ) );
				}
			}
		}

		if ( '/' !== $path ) {
			$path = rtrim( $path, '/' );
			if ( '' === $path ) {
				$path = '/';
			}
		}

		$query = self::decode( trim( $query ) );
		$value = '' !== $query ? $path . '?' . $query : $path;

		if ( ! mb_check_encoding( $value, 'UTF-8' ) ) {
			return '';
		}
		return mb_substr( $value, 0, self::MAX_LENGTH, 'UTF-8' );
	}

	/**
	 * Dekodiert %XX lesbar (z. B. Umlaute), lässt aber Zeichen mit Sonderbedeutung kodiert
	 * (% + ? # & = / \ Leerzeichen, Steuerzeichen). Leerzeichen und Steuerzeichen werden
	 * kodiert. Dadurch ergibt mehrfaches Anwenden immer dasselbe Ergebnis – wichtig, weil
	 * gespeicherte Adressen beim Bearbeiten, beim CSV-Export/-Import und aus dem
	 * 404-Protokoll erneut geprüft werden.
	 *
	 * @param string $value Pfad oder Abfrage.
	 */
	private static function decode( string $value ): string {
		$decoded = (string) preg_replace_callback(
			'/%([0-9A-Fa-f]{2})/',
			static function ( array $m ): string {
				$code = hexdec( $m[1] );
				if ( $code <= 0x20 || 0x7F === $code || false !== strpos( '%+?#&=/\\', chr( $code ) ) ) {
					return '%' . strtoupper( $m[1] );
				}
				return chr( $code );
			},
			$value
		);
		// Ergeben die Bytes kein gültiges UTF-8, bleibt die kodierte Form erhalten.
		if ( ! mb_check_encoding( $decoded, 'UTF-8' ) ) {
			$decoded = (string) preg_replace_callback(
				'/%([0-9a-f]{2})/i',
				static function ( array $m ): string {
					return '%' . strtoupper( $m[1] );
				},
				$value
			);
			if ( ! mb_check_encoding( $decoded, 'UTF-8' ) ) {
				// Rohe ungültige Bytes kodieren.
				$decoded = (string) preg_replace_callback(
					'/[\x80-\xFF]/',
					static function ( array $m ): string {
						return sprintf( '%%%02X', ord( $m[0] ) );
					},
					$decoded
				);
			}
		}
		// Leer- und Steuerzeichen einheitlich kodieren.
		return (string) preg_replace_callback(
			'/[\x00-\x20\x7F]/',
			static function ( array $m ): string {
				return sprintf( '%%%02X', ord( $m[0] ) );
			},
			$decoded
		);
	}

	/**
	 * Entfernt Tracking-Parameter aus einer Abfrage.
	 *
	 * @param string $query Abfrage ohne „?“.
	 */
	public static function strip_tracking( string $query ): string {
		if ( '' === $query ) {
			return '';
		}
		$keep = array();
		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}
			$name = rawurldecode( explode( '=', $pair, 2 )[0] );
			if ( ! preg_match( self::TRACKING, $name ) ) {
				$keep[] = $pair;
			}
		}
		return implode( '&', $keep );
	}

	/**
	 * Gehört der Host zu dieser Website (mit oder ohne „www.“)?
	 *
	 * @param string $host Host.
	 */
	public static function is_own_host( string $host ): bool {
		$own  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host = strtolower( $host );
		$bare = static function ( string $h ): string {
			return 0 === strpos( $h, 'www.' ) ? substr( $h, 4 ) : $h;
		};
		return '' !== $own && $bare( $own ) === $bare( $host );
	}
}
