<?php
/**
 * Modul „Barrierefreiheit“: Widget, mit dem Besucher Schrift, Kontrast, Lesehilfen und
 * Bewegung an ihre Bedürfnisse anpassen – lokal, ohne Cookies und ohne externe Dienste.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Accessibility;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Barrierefreiheits-Modul.
 */
final class Accessibility_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'accessibility';

	/**
	 * Option mit den Einstellungen.
	 */
	public const SETTINGS_OPTION = 'mbaio_accessibility_settings';

	/**
	 * Ganzzahlige Werte (min, max, Standard) in Pixeln.
	 */
	public const LIMITS = array(
		'size'     => array( 40, 80, 52 ),
		'offset_x' => array( 0, 200, 20 ),
		'offset_y' => array( 0, 200, 20 ),
	);

	/**
	 * Ersatzfarben. Gespeichert wird '' für „automatisch“: Hintergrund = Elementor-Primärfarbe
	 * (ohne Elementor dieses Blau), Symbol = Weiß oder fast Schwarz, je nachdem, was auf dem
	 * Hintergrund besser lesbar ist. Weiß auf Blau: Kontrast 6,7 : 1.
	 */
	public const COLORS = array(
		'bg_color'   => '#1d4ed8',
		'icon_color' => '#ffffff',
	);

	/**
	 * Positionen des Buttons.
	 */
	public const POSITIONS = array( 'bottom-left', 'bottom-right', 'middle-left', 'middle-right' );

	/**
	 * Funktionen des Widgets (Schlüssel => Gruppe). Reihenfolge = Reihenfolge im Widget.
	 */
	public const FEATURES = array(
		'font_size'       => 'read',
		'line_height'     => 'read',
		'letter_spacing'  => 'read',
		'readable_font'   => 'read',
		'align_left'      => 'read',
		'contrast'        => 'contrast',
		'links'           => 'orientation',
		'headings'        => 'orientation',
		'reading_guide'   => 'orientation',
		'reading_mask'    => 'orientation',
		'big_cursor'      => 'orientation',
		'page_structure'  => 'orientation',
		'stop_animations' => 'calm',
		'hide_images'     => 'calm',
	);

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function register_global_hooks(): void {
		// Immer registriert: bei ausgeschaltetem Modul gibt der Shortcode nichts aus.
		Privacy_Text::register();
	}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return __( 'Barrierefreiheit', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Widget für Besucher: Schriftgröße, Kontrast, Lesehilfen, Animationen stoppen – ohne Cookies und externe Dienste.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-universal-access-alt';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array( __( 'Barrierefreiheit Accessibility Ally a11y Widget Schriftgröße Kontrast Lesehilfe Lesemaske Graustufen Animationen BFSG WCAG Sehbehinderung Legasthenie', 'mediabees-all-in-one' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		if ( is_admin() ) {
			$this->register_admin_page();
			return;
		}
		( new Frontend() )->register();
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_admin_page(): void {
		( new Settings_Page() )->register();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function install_defaults(): void {
		add_option( self::SETTINGS_OPTION, self::default_settings() );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		delete_option( self::SETTINGS_OPTION );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function exportable_options(): array {
		return array( self::SETTINGS_OPTION => array( self::class, 'sanitize_settings' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings_url(): ?string {
		return Admin_Dashboard::page_url( Settings_Page::SLUG );
	}

	/**
	 * Standardeinstellungen.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		$settings = array(
			'position'     => 'bottom-left',
			'hide_mobile'  => false,
			'hide_desktop' => false,
			'features'     => array_keys( self::FEATURES ),
		);
		foreach ( self::LIMITS as $key => $limit ) {
			$settings[ $key ] = $limit[2];
		}
		return array_merge( $settings, array_fill_keys( array_keys( self::COLORS ), '' ) );
	}

	/**
	 * Tatsächlicher Hintergrund (eigene Farbe oder Elementor-Primärfarbe oder Ersatz).
	 *
	 * @param array<string, mixed> $s Einstellungen.
	 */
	public static function bg( array $s ): string {
		return \MediaBees\AIO\Elementor_Colors::resolve( (string) $s['bg_color'], self::COLORS['bg_color'] );
	}

	/**
	 * Tatsächliche Symbolfarbe (eigene Farbe oder automatisch gut lesbar auf dem Hintergrund).
	 *
	 * @param array<string, mixed> $s Einstellungen.
	 */
	public static function fg( array $s ): string {
		$own = self::hex( (string) $s['icon_color'] );
		return '' !== $own ? $own : \MediaBees\AIO\Elementor_Colors::readable_on( self::bg( $s ) );
	}

	/**
	 * Aktuelle Einstellungen.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		$value = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		return self::sanitize_settings( array_merge( self::default_settings(), $value ) );
	}

	/**
	 * Bereinigt die Einstellungen. Farben nur als #rrggbb, Zahlen nur in den Grenzen,
	 * Funktionen nur aus der festen Liste.
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $value ): array {
		$value    = is_array( $value ) ? $value : array();
		$features = array();
		if ( isset( $value['features'] ) && is_array( $value['features'] ) ) {
			foreach ( array_keys( self::FEATURES ) as $key ) {
				if ( in_array( $key, $value['features'], true ) ) {
					$features[] = $key;
				}
			}
		}
		$result = array(
			'position'     => isset( $value['position'] ) && in_array( $value['position'], self::POSITIONS, true ) ? $value['position'] : 'bottom-left',
			'hide_mobile'  => ! empty( $value['hide_mobile'] ),
			'hide_desktop' => ! empty( $value['hide_desktop'] ),
			'features'     => $features,
		);
		foreach ( self::LIMITS as $key => $limit ) {
			$raw            = $value[ $key ] ?? null;
			$result[ $key ] = is_numeric( $raw ) ? (int) min( $limit[1], max( $limit[0], (int) round( (float) $raw ) ) ) : $limit[2];
		}
		foreach ( array_keys( self::COLORS ) as $key ) {
			// Leer oder Haken „Automatisch“ = automatische Farbe.
			$color          = isset( $value[ $key ] ) && is_string( $value[ $key ] ) ? self::hex( $value[ $key ] ) : '';
			$result[ $key ] = ! empty( $value[ $key . '_auto' ] ) ? '' : $color;
		}
		return $result;
	}

	/**
	 * Farbe als #rrggbb (auch #rgb wird umgewandelt) oder ''.
	 *
	 * @param string $color Eingabe.
	 */
	public static function hex( string $color ): string {
		$color = strtolower( trim( $color ) );
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $color, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		return preg_match( '/^#[0-9a-f]{6}$/', $color ) ? $color : '';
	}

	/**
	 * Kontrastverhältnis zweier Farben nach WCAG (1 bis 21).
	 *
	 * @param string $a Farbe #rrggbb.
	 * @param string $b Farbe #rrggbb.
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
	 * Smartphone-Breakpoint (aus Elementor, sonst dessen Standard 767 px).
	 */
	public static function mobile_breakpoint(): int {
		$bp = 767;
		try {
			if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->breakpoints ) && method_exists( \Elementor\Plugin::$instance->breakpoints, 'get_breakpoints' ) ) {
				$all = \Elementor\Plugin::$instance->breakpoints->get_breakpoints();
				if ( isset( $all['mobile'] ) && is_object( $all['mobile'] ) && method_exists( $all['mobile'], 'get_value' ) ) {
					$val = (int) $all['mobile']->get_value();
					if ( $val > 200 && $val < 3000 ) {
						$bp = $val;
					}
				}
			}
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Dann gilt der Standardwert.
		}
		return $bp;
	}

	/**
	 * CSS-Variablen des Buttons (Frontend und Vorschau).
	 *
	 * @param array<string, mixed> $s Einstellungen (bereinigt).
	 */
	public static function css_vars( array $s ): string {
		return sprintf(
			'--mbaio-a11y-size:%1$dpx;--mbaio-a11y-x:%2$dpx;--mbaio-a11y-y:%3$dpx;--mbaio-a11y-bg:%4$s;--mbaio-a11y-fg:%5$s;',
			(int) $s['size'],
			(int) $s['offset_x'],
			(int) $s['offset_y'],
			\MediaBees\AIO\Elementor_Colors::css( (string) $s['bg_color'], self::COLORS['bg_color'] ),
			self::fg( $s )
		);
	}

	/**
	 * Symbol „Barrierefreiheit“ (eigene Zeichnung: Figur mit ausgebreiteten Armen im Kreis).
	 */
	public static function icon_svg(): string {
		return '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
			. '<circle cx="12" cy="12" r="10.2"/>'
			. '<circle cx="12" cy="6.9" r="1.45" fill="currentColor" stroke="none"/>'
			. '<path d="M6.8 9.6c1.7.6 3.4.9 5.2.9s3.5-.3 5.2-.9"/>'
			. '<path d="M12 10.5v3.6"/>'
			. '<path d="M12 14.1l-2.3 4.3"/>'
			. '<path d="M12 14.1l2.3 4.3"/>'
			. '</svg>';
	}
}
