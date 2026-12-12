<?php
/**
 * Elementor-Farben: Primärfarbe des aktiven Kits lesen und als CSS-Wert ausgeben.
 *
 * Ein leerer Farbwert in den Moduleinstellungen bedeutet „automatisch“: Auf der Website
 * steht dann `var(--e-global-color-primary, …)` – Elementor setzt diese Variable selbst,
 * Änderungen an der Primärfarbe wirken also sofort. Für Vorschau und Kontrastprüfung im
 * Backend liest das Plugin die Farbe aus den Kit-Einstellungen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor-Farben.
 */
final class Elementor_Colors {

	/**
	 * Zwischenspeicher.
	 *
	 * @var string|null
	 */
	private static ?string $primary = null;

	/**
	 * Primärfarbe des aktiven Elementor-Kits als #rrggbb ('' ohne Elementor bzw. ohne Farbe).
	 */
	public static function primary(): string {
		if ( null === self::$primary ) {
			self::$primary = '';
			$kit           = (int) get_option( 'elementor_active_kit', 0 );
			$settings      = $kit > 0 ? get_post_meta( $kit, '_elementor_page_settings', true ) : array();
			foreach ( (array) ( is_array( $settings ) ? ( $settings['system_colors'] ?? array() ) : array() ) as $color ) {
				if ( is_array( $color ) && 'primary' === ( $color['_id'] ?? '' ) ) {
					self::$primary = self::hex( (string) ( $color['color'] ?? '' ) );
					break;
				}
			}
			/**
			 * Primärfarbe anpassen (z. B. ohne Elementor).
			 *
			 * @param string $primary Farbe #rrggbb oder ''.
			 */
			self::$primary = self::hex( (string) apply_filters( 'mbaio_elementor_primary', self::$primary ) );
		}
		return self::$primary;
	}

	/**
	 * Zwischenspeicher leeren (Tests, nach Änderungen am Kit).
	 */
	public static function flush(): void {
		self::$primary = null;
	}

	/**
	 * CSS-Wert einer Farbeinstellung: eigene Farbe oder die Elementor-Variable mit Ersatzfarbe.
	 *
	 * @param string $value    Gespeicherte Farbe ('' = automatisch).
	 * @param string $fallback Ersatz, wenn es keine Primärfarbe gibt.
	 */
	public static function css( string $value, string $fallback ): string {
		$value = self::hex( $value );
		if ( '' !== $value ) {
			return $value;
		}
		$primary = self::primary();
		return 'var(--e-global-color-primary, ' . ( '' !== $primary ? $primary : self::hex( $fallback ) ) . ')';
	}

	/**
	 * Tatsächliche Farbe (für Vorschau und Kontrast): eigene Farbe, sonst Primärfarbe, sonst Ersatz.
	 *
	 * @param string $value    Gespeicherte Farbe ('' = automatisch).
	 * @param string $fallback Ersatz.
	 */
	public static function resolve( string $value, string $fallback ): string {
		$value = self::hex( $value );
		if ( '' !== $value ) {
			return $value;
		}
		$primary = self::primary();
		return '' !== $primary ? $primary : self::hex( $fallback );
	}

	/**
	 * Gut lesbare Schriftfarbe auf einem Hintergrund: Weiß oder fast Schwarz.
	 *
	 * @param string $background Hintergrund #rrggbb.
	 */
	public static function readable_on( string $background ): string {
		return self::contrast( $background, '#ffffff' ) >= self::contrast( $background, '#111111' ) ? '#ffffff' : '#111111';
	}

	/**
	 * Kontrastverhältnis nach WCAG (1 bis 21).
	 *
	 * @param string $a Farbe.
	 * @param string $b Farbe.
	 */
	public static function contrast( string $a, string $b ): float {
		$lum = static function ( string $hex ): float {
			$hex = ltrim( self::hex( $hex ) ?: '#000000', '#' );
			$c   = array();
			foreach ( array( 0, 2, 4 ) as $i ) {
				$v   = hexdec( substr( $hex, $i, 2 ) ) / 255;
				$c[] = $v <= 0.04045 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
			}
			return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
		};
		$l1 = $lum( $a );
		$l2 = $lum( $b );
		return ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
	}

	/**
	 * Farbe als #rrggbb oder '' (#rgb und #rrggbbaa werden umgewandelt, Transparenz entfällt).
	 *
	 * @param string $color Eingabe.
	 */
	public static function hex( string $color ): string {
		$color = strtolower( trim( $color ) );
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $color, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		if ( preg_match( '/^(#[0-9a-f]{6})(?:[0-9a-f]{2})?$/', $color, $m ) ) {
			return $m[1];
		}
		return '';
	}
}
