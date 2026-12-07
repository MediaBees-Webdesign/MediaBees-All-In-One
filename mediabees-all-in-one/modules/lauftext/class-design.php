<?php
/**
 * Lauftext: Farben und Schrift – automatisch von der Website (Elementor-Globals bzw.
 * Theme) oder eigene Angaben, mit Kontrastberechnung nach WCAG.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Lauftext;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Farben und Schrift.
 */
final class Design {

	/**
	 * Schnellauswahl für eigene Farben.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function presets(): array {
		return array(
			'dunkel' => array(
				'label'    => __( 'Dunkel', 'mediabees-all-in-one' ),
				'bg'       => '#222222',
				'fg'       => '#FFFFFF',
				'badge_bg' => '#FFFFFF',
				'badge_fg' => '#222222',
			),
			'gelb'   => array(
				'label'    => __( 'Gelb (Info)', 'mediabees-all-in-one' ),
				'bg'       => '#FFF3D1',
				'fg'       => '#4A3200',
				'badge_bg' => '#4A3200',
				'badge_fg' => '#FFF3D1',
			),
			'rot'    => array(
				'label'    => __( 'Rot (Wichtig)', 'mediabees-all-in-one' ),
				'bg'       => '#B3261E',
				'fg'       => '#FFFFFF',
				'badge_bg' => '#FFFFFF',
				'badge_fg' => '#B3261E',
			),
			'hell'   => array(
				'label'    => __( 'Hell', 'mediabees-all-in-one' ),
				'bg'       => '#F6F6F6',
				'fg'       => '#222222',
				'badge_bg' => '#222222',
				'badge_fg' => '#F6F6F6',
			),
		);
	}

	/**
	 * Gültige Hex-Farbe (#abc oder #aabbcc, Großbuchstaben) oder ''.
	 *
	 * @param mixed $value Eingabe.
	 */
	public static function hex( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' !== $value && '#' !== $value[0] ) {
			$value = '#' . $value;
		}
		$value = sanitize_hex_color( $value );
		return $value ? strtoupper( $value ) : '';
	}

	/**
	 * Sechsstellige Hex-Farbe (für <input type="color">).
	 *
	 * @param string $hex Farbe.
	 */
	public static function hex6( string $hex ): string {
		$hex = ltrim( self::hex( $hex ), '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		return 6 === strlen( $hex ) ? '#' . strtolower( $hex ) : '#000000';
	}

	/**
	 * Relative Leuchtdichte nach WCAG.
	 *
	 * @param string $hex Farbe.
	 */
	private static function luminance( string $hex ): float {
		$hex = ltrim( self::hex6( $hex ), '#' );
		$c   = array();
		foreach ( array( 0, 2, 4 ) as $i ) {
			$v   = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$c[] = $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
		}
		return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
	}

	/**
	 * Kontrastverhältnis zweier Farben.
	 *
	 * @param string $a Farbe 1.
	 * @param string $b Farbe 2.
	 */
	public static function contrast( string $a, string $b ): float {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * Gut lesbare Textfarbe (weiß oder fast schwarz) für einen Hintergrund.
	 *
	 * @param string $bg Hintergrund.
	 */
	public static function readable_on( string $bg ): string {
		return self::contrast( $bg, '#FFFFFF' ) >= self::contrast( $bg, '#111111' ) ? '#FFFFFF' : '#111111';
	}

	/**
	 * Hauptfarbe und Schrift der Website: Elementor „Globale Farben/Schriften“,
	 * sonst Theme-Einstellungen (theme.json), sonst neutraler Standard.
	 *
	 * @return array{primary:string, font:string, source:string}
	 */
	public static function detect(): array {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$primary = '';
		$font    = '';
		$source  = '';

		$kit_id = (int) get_option( 'elementor_active_kit' );
		if ( $kit_id ) {
			$kit = get_post_meta( $kit_id, '_elementor_page_settings', true );
			if ( is_array( $kit ) ) {
				foreach ( (array) ( $kit['system_colors'] ?? array() ) as $c ) {
					if ( is_array( $c ) && 'primary' === ( $c['_id'] ?? '' ) ) {
						$primary = self::hex( $c['color'] ?? '' );
					}
				}
				foreach ( array( 'text', 'primary' ) as $want ) {
					foreach ( (array) ( $kit['system_typography'] ?? array() ) as $t ) {
						if ( '' === $font && is_array( $t ) && $want === ( $t['_id'] ?? '' ) && ! empty( $t['typography_font_family'] ) && is_string( $t['typography_font_family'] ) ) {
							$font = $t['typography_font_family'];
						}
					}
				}
				if ( '' !== $primary || '' !== $font ) {
					$source = __( 'Elementor (Globale Farben/Schriften)', 'mediabees-all-in-one' );
				}
			}
		}

		if ( '' === $primary && function_exists( 'wp_get_global_settings' ) ) {
			$palette = wp_get_global_settings( array( 'color', 'palette' ) );
			$list    = array();
			foreach ( array( 'custom', 'theme' ) as $origin ) {
				if ( is_array( $palette ) && ! empty( $palette[ $origin ] ) && is_array( $palette[ $origin ] ) ) {
					$list = array_merge( $list, $palette[ $origin ] );
				}
			}
			foreach ( array( 'primary', 'accent', 'accent-1', 'vivid-red', 'secondary', 'contrast', 'foreground' ) as $slug ) {
				foreach ( $list as $entry ) {
					if ( '' === $primary && is_array( $entry ) && $slug === ( $entry['slug'] ?? '' ) ) {
						$primary = self::hex( $entry['color'] ?? '' );
					}
				}
			}
			if ( '' !== $primary ) {
				$source = __( 'Theme-Farben', 'mediabees-all-in-one' );
			}
		}
		if ( '' === $font && function_exists( 'wp_get_global_styles' ) ) {
			$family = wp_get_global_styles( array( 'typography', 'fontFamily' ) );
			if ( is_string( $family ) && preg_match( '/font-family(?:\||--)([a-z0-9-]+)/i', $family, $m ) ) {
				foreach ( (array) wp_get_global_settings( array( 'typography', 'fontFamilies' ) ) as $group ) {
					foreach ( (array) $group as $entry ) {
						if ( is_array( $entry ) && ( $entry['slug'] ?? '' ) === $m[1] ) {
							$font = (string) ( $entry['name'] ?? $entry['fontFamily'] ?? '' );
						}
					}
				}
			}
		}

		if ( '' === $primary ) {
			$primary = '#222222';
			$source  = '' !== $source ? $source : __( 'Standard (keine Website-Farbe gefunden)', 'mediabees-all-in-one' );
		}

		$cache = array(
			'primary' => $primary,
			'font'    => sanitize_text_field( $font ),
			'source'  => $source,
		);
		return $cache;
	}

	/**
	 * Automatische Farben (aus der Hauptfarbe der Website).
	 *
	 * @return array{bg:string, fg:string, badge_bg:string, badge_fg:string}
	 */
	public static function auto_colors(): array {
		$primary = self::detect()['primary'];
		return array(
			'bg'       => $primary,
			'fg'       => self::readable_on( $primary ),
			'badge_bg' => self::readable_on( $primary ),
			'badge_fg' => $primary,
		);
	}

	/**
	 * Farben, die am Ende verwendet werden (automatisch oder eigene).
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 * @return array{bg:string, fg:string, badge_bg:string, badge_fg:string}
	 */
	public static function colors( array $settings ): array {
		$auto = self::auto_colors();
		if ( 'custom' !== ( $settings['color_mode'] ?? '' ) ) {
			return $auto;
		}
		$out = $auto;
		foreach ( $auto as $key => $fallback ) {
			$value       = self::hex( $settings['colors'][ $key ] ?? '' );
			$out[ $key ] = '' !== $value ? $value : $fallback;
		}
		return $out;
	}

	/**
	 * Nur harmlose Zeichen in Schriftnamen (landen im style-Attribut).
	 *
	 * @param mixed $value Eingabe.
	 */
	public static function clean_font( $value ): string {
		$value = is_string( $value ) ? $value : '';
		$value = (string) preg_replace( '/[^A-Za-z0-9 ,\-_\'"]/u', '', $value );
		return trim( mb_substr( $value, 0, 120 ) );
	}

	/**
	 * CSS-Variablen der Leiste (für das style-Attribut).
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	public static function style_attr( array $settings ): string {
		$c   = self::colors( $settings );
		$css = '--mbl-bg:' . $c['bg'] . ';--mbl-fg:' . $c['fg'] . ';--mbl-badge-bg:' . $c['badge_bg'] . ';--mbl-badge-fg:' . $c['badge_fg'] . ';';
		$font = self::clean_font( $settings['font_family'] ?? '' );
		if ( 'custom' === ( $settings['font_mode'] ?? '' ) && '' !== $font ) {
			$css .= '--mbl-font:' . $font . ';';
		}
		return $css;
	}
}
