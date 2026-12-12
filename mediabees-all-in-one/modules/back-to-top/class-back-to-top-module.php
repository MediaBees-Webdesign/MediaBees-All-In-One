<?php
/**
 * Modul „Back to Top“: runder Button nach oben mit Scroll-Fortschritt im Rahmen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Back_To_Top;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Back-to-Top-Modul.
 */
final class Back_To_Top_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'back-to-top';

	/**
	 * Option mit den Einstellungen.
	 */
	public const SETTINGS_OPTION = 'mbaio_back_to_top_settings';

	/**
	 * Ganzzahlige Werte (min, max, Standard) in Pixeln.
	 */
	public const LIMITS = array(
		'size'       => array( 30, 120, 48 ),
		'ring_width' => array( 1, 10, 2 ),
		'offset_x'   => array( 0, 200, 24 ),
		'offset_y'   => array( 0, 200, 24 ),
		'show_after' => array( 0, 5000, 300 ),
	);

	/**
	 * Farben, die automatisch die Elementor-Primärfarbe nutzen können ('' = automatisch).
	 * Der Wert ist die Ersatzfarbe, wenn es keine Primärfarbe gibt.
	 */
	public const AUTO_COLORS = array(
		'icon_color'     => '#111111',
		'progress_color' => '#111111',
	);

	/**
	 * Farben (Ersatz- bzw. Standardwerte).
	 */
	public const COLORS = array(
		'icon_color'     => '#111111',
		'bg_color'       => '#ffffff',
		'border_color'   => '#d9d9d9',
		'progress_color' => '#111111',
	);

	/**
	 * Pfeil-Icons (Schlüssel => SVG-Pfade im 24er-Raster, Linien in currentColor).
	 * Feste Liste – es wird kein eingegebenes SVG ausgegeben.
	 */
	public const ICONS = array(
		'arrow'      => '<path d="M12 19V5"/><path d="M5 12l7-7 7 7"/>',
		'arrow-thin' => '<path d="M12 20V4"/><path d="M7.5 8.5L12 4l4.5 4.5"/>',
		'chevron'    => '<path d="M6 15l6-6 6 6"/>',
		'chevrons'   => '<path d="M7 13l5-5 5 5"/><path d="M7 18l5-5 5 5"/>',
		'arrow-bar'  => '<path d="M5 4h14"/><path d="M12 20V9"/><path d="M7 13l5-5 5 5"/>',
		'caret'      => '<path d="M6.5 15.5L12 8l5.5 7.5z" fill="currentColor"/>',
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
	public function name(): string {
		return __( 'Back to Top', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Button „Nach oben“ mit Scroll-Fortschritt im Rahmen – Icon, Farben und Position wählbar.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-arrow-up-alt';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array( __( 'Back to Top nach oben Button Pfeil Scroll Fortschritt Progress Scroll-to-top', 'mediabees-all-in-one' ) );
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
	 * Beschriftungen der Icons.
	 *
	 * @return array<string, string>
	 */
	public static function icon_labels(): array {
		return array(
			'arrow'      => __( 'Pfeil', 'mediabees-all-in-one' ),
			'arrow-thin' => __( 'Pfeil schmal', 'mediabees-all-in-one' ),
			'chevron'    => __( 'Winkel', 'mediabees-all-in-one' ),
			'chevrons'   => __( 'Doppelwinkel', 'mediabees-all-in-one' ),
			'arrow-bar'  => __( 'Pfeil mit Linie', 'mediabees-all-in-one' ),
			'caret'      => __( 'Dreieck', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * SVG eines Icons (nur aus der festen Liste).
	 *
	 * @param string $key Icon.
	 */
	public static function icon_svg( string $key ): string {
		$paths = self::ICONS[ $key ] ?? self::ICONS['arrow'];
		return '<svg class="mbaio-btt__icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>';
	}

	/**
	 * Standardeinstellungen.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		$settings = array(
			'icon'               => 'arrow',
			'custom_icon'        => 0,
			'custom_keep_colors' => false,
			'position'           => 'right',
			'hide_tablet'        => false,
			'hide_mobile'        => false,
		);
		foreach ( self::LIMITS as $key => $limit ) {
			$settings[ $key ] = $limit[2];
		}
		return array_merge( $settings, self::COLORS, array_fill_keys( array_keys( self::AUTO_COLORS ), '' ) );
	}

	/**
	 * Adresse des eigenen Icons ('' ohne gültiges Bild aus der Mediathek).
	 *
	 * @param int $id Anhang.
	 */
	public static function custom_icon_url( int $id ): string {
		if ( $id <= 0 || 'attachment' !== get_post_type( $id ) || 0 !== strpos( (string) get_post_mime_type( $id ), 'image/' ) ) {
			return '';
		}
		$url = wp_get_attachment_url( $id );
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Markup des eigenen Icons. Standard: Form des Bildes als Maske in der Icon-Farbe
	 * (wirkt bei jedem SVG, egal ob gefüllt oder mit Linien). Mit „Originalfarben behalten“
	 * wird das Bild unverändert gezeigt. Das Bild wird als Datei geladen, nicht in die Seite
	 * eingebettet – Skripte in einem SVG laufen so nie.
	 *
	 * @param string $url         Bildadresse.
	 * @param bool   $keep_colors Originalfarben behalten.
	 */
	public static function custom_icon_html( string $url, bool $keep_colors ): string {
		if ( $keep_colors ) {
			return '<img class="mbaio-btt__icon mbaio-btt__icon--img" src="' . esc_url( $url ) . '" alt="" aria-hidden="true" decoding="async" />';
		}
		return '<span class="mbaio-btt__icon mbaio-btt__icon--mask" aria-hidden="true" style="' . esc_attr( '--mbaio-btt-img:url("' . esc_url_raw( $url ) . '")' ) . '"></span>';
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
	 * Bereinigt die Einstellungen. Farben nur als #rrggbb, Zahlen nur in den Grenzen –
	 * die Werte landen im CSS, daher keine freien Texte.
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $value ): array {
		$value  = is_array( $value ) ? $value : array();
		$icon   = isset( $value['icon'] ) && is_string( $value['icon'] ) ? $value['icon'] : '';
		$result = array(
			'icon'               => isset( self::ICONS[ $icon ] ) || 'custom' === $icon ? $icon : 'arrow',
			'custom_icon'        => isset( $value['custom_icon'] ) && is_numeric( $value['custom_icon'] ) ? max( 0, (int) $value['custom_icon'] ) : 0,
			'custom_keep_colors' => ! empty( $value['custom_keep_colors'] ),
			'position'    => isset( $value['position'] ) && 'left' === $value['position'] ? 'left' : 'right',
			'hide_tablet' => ! empty( $value['hide_tablet'] ),
			'hide_mobile' => ! empty( $value['hide_mobile'] ),
		);
		foreach ( self::LIMITS as $key => $limit ) {
			$raw            = $value[ $key ] ?? null;
			$result[ $key ] = is_numeric( $raw ) ? (int) min( $limit[1], max( $limit[0], (int) round( (float) $raw ) ) ) : $limit[2];
		}
		foreach ( self::COLORS as $key => $default ) {
			$color = isset( $value[ $key ] ) && is_string( $value[ $key ] ) ? self::hex( $value[ $key ] ) : '';
			if ( isset( self::AUTO_COLORS[ $key ] ) ) {
				// Leer oder Haken „Automatisch“ = Elementor-Primärfarbe.
				$result[ $key ] = ! empty( $value[ $key . '_auto' ] ) ? '' : $color;
			} else {
				$result[ $key ] = '' !== $color ? $color : $default;
			}
		}
		return $result;
	}

	/**
	 * Farbe als #rrggbb (auch #rgb wird umgewandelt) oder ''.
	 *
	 * @param string $color Eingabe.
	 */
	private static function hex( string $color ): string {
		$color = strtolower( trim( $color ) );
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $color, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		return preg_match( '/^#[0-9a-f]{6}$/', $color ) ? $color : '';
	}

	/**
	 * Breakpoints für „Tablet“ und „Mobil“ (aus Elementor, sonst dessen Standard).
	 *
	 * @return array{mobile:int, tablet:int}
	 */
	public static function breakpoints(): array {
		$bp = array(
			'mobile' => 767,
			'tablet' => 1024,
		);
		try {
			if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->breakpoints ) && method_exists( \Elementor\Plugin::$instance->breakpoints, 'get_breakpoints' ) ) {
				$all = \Elementor\Plugin::$instance->breakpoints->get_breakpoints();
				foreach ( array( 'mobile', 'tablet' ) as $key ) {
					if ( isset( $all[ $key ] ) && is_object( $all[ $key ] ) && method_exists( $all[ $key ], 'get_value' ) ) {
						$val = (int) $all[ $key ]->get_value();
						if ( $val > 200 && $val < 3000 ) {
							$bp[ $key ] = $val;
						}
					}
				}
			}
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Dann gelten die Standardwerte.
		}
		if ( $bp['tablet'] <= $bp['mobile'] ) {
			$bp['tablet'] = $bp['mobile'] + 1;
		}
		return $bp;
	}

	/**
	 * CSS-Variablen für einen Button (Frontend und Vorschau).
	 *
	 * @param array<string, mixed> $s Einstellungen (bereinigt).
	 */
	public static function css_vars( array $s ): string {
		return sprintf(
			'--mbaio-btt-size:%1$dpx;--mbaio-btt-ring:%2$d;--mbaio-btt-x:%3$dpx;--mbaio-btt-y:%4$dpx;--mbaio-btt-icon:%5$s;--mbaio-btt-bg:%6$s;--mbaio-btt-track:%7$s;--mbaio-btt-progress:%8$s;',
			(int) $s['size'],
			(int) $s['ring_width'],
			(int) $s['offset_x'],
			(int) $s['offset_y'],
			\MediaBees\AIO\Elementor_Colors::css( (string) $s['icon_color'], self::AUTO_COLORS['icon_color'] ),
			self::hex( (string) $s['bg_color'] ),
			self::hex( (string) $s['border_color'] ),
			\MediaBees\AIO\Elementor_Colors::css( (string) $s['progress_color'], self::AUTO_COLORS['progress_color'] )
		);
	}

	/**
	 * Ring-Maße im 100er-Raster des SVG: Strichstärke und Radius (Ring liegt innen bündig).
	 *
	 * @param int $size Buttongröße in px.
	 * @param int $ring Ringstärke in px.
	 * @return array{w:string, r:string}
	 */
	public static function ring( int $size, int $ring ): array {
		$size = max( 1, $size );
		$w    = min( 40.0, $ring * 100 / $size );
		return array(
			'w' => rtrim( rtrim( number_format( $w, 3, '.', '' ), '0' ), '.' ),
			'r' => rtrim( rtrim( number_format( 50 - $w / 2, 3, '.', '' ), '0' ), '.' ),
		);
	}

	/**
	 * Markup des Buttons (Frontend und Vorschau).
	 *
	 * @param array<string, mixed> $s       Einstellungen (bereinigt).
	 * @param string               $extra   Zusätzliche CSS-Klassen.
	 * @param string               $id      ID des Elements.
	 */
	public static function button_html( array $s, string $extra = '', string $id = 'mbaio-btt' ): string {
		$classes = trim( 'mbaio-btt mbaio-btt--' . ( 'left' === $s['position'] ? 'left' : 'right' ) . ' ' . $extra );
		$ring    = self::ring( (int) $s['size'], (int) $s['ring_width'] );
		return '<button type="button" id="' . esc_attr( $id ) . '" class="' . esc_attr( $classes ) . '" style="' . esc_attr( self::css_vars( $s ) ) . '" aria-label="' . esc_attr__( 'Nach oben scrollen', 'mediabees-all-in-one' ) . '">'
			. '<svg class="mbaio-btt__ring" viewBox="0 0 100 100" aria-hidden="true" focusable="false">'
			. '<circle class="mbaio-btt__bg" cx="50" cy="50" r="' . esc_attr( $ring['r'] ) . '"/>'
			. '<circle class="mbaio-btt__track" cx="50" cy="50" r="' . esc_attr( $ring['r'] ) . '" stroke-width="' . esc_attr( $ring['w'] ) . '" pathLength="100"/>'
			. '<circle class="mbaio-btt__progress" cx="50" cy="50" r="' . esc_attr( $ring['r'] ) . '" stroke-width="' . esc_attr( $ring['w'] ) . '" pathLength="100"/>'
			. '</svg>'
			. self::icon_html( $s )
			. '</button>';
	}

	/**
	 * Icon des Buttons: eigenes Bild oder Pfeil aus der festen Liste.
	 *
	 * @param array<string, mixed> $s Einstellungen (bereinigt).
	 */
	public static function icon_html( array $s ): string {
		if ( 'custom' === $s['icon'] ) {
			$url = self::custom_icon_url( (int) $s['custom_icon'] );
			if ( '' !== $url ) {
				return self::custom_icon_html( $url, ! empty( $s['custom_keep_colors'] ) );
			}
		}
		return self::icon_svg( 'custom' === $s['icon'] ? 'arrow' : (string) $s['icon'] );
	}

	/**
	 * Gemeinsames CSS (Frontend und Vorschau).
	 */
	public static function base_css(): string {
		return '.mbaio-btt{position:fixed;bottom:var(--mbaio-btt-y);z-index:9990;display:flex;align-items:center;justify-content:center;width:var(--mbaio-btt-size);height:var(--mbaio-btt-size);margin:0;padding:0;border:0;border-radius:50%;background:transparent;color:var(--mbaio-btt-icon);cursor:pointer;opacity:0;visibility:hidden;transform:translateY(8px);transition:opacity .25s ease,visibility .25s ease,transform .25s ease;-webkit-tap-highlight-color:transparent}'
			. '.mbaio-btt--right{right:var(--mbaio-btt-x)}'
			. '.mbaio-btt--left{left:var(--mbaio-btt-x)}'
			. '.mbaio-btt.is-visible{opacity:1;visibility:visible;transform:none}'
			// Themes (z. B. Hello Elementor) und Elementor-Kits färben button:hover/:focus um –
			// beim Back-to-Top-Button bleibt alles wie im Normalzustand.
			. '.mbaio-btt.mbaio-btt,.mbaio-btt.mbaio-btt:hover,.mbaio-btt.mbaio-btt:focus,.mbaio-btt.mbaio-btt:active{min-width:0;min-height:0;margin:0;padding:0;border:0!important;border-radius:50%!important;background:transparent!important;background-image:none!important;box-shadow:none!important;color:var(--mbaio-btt-icon)!important;text-decoration:none!important;line-height:1}'
			. '.mbaio-btt .mbaio-btt__icon{color:inherit!important;stroke:currentColor}'
			. '.mbaio-btt:focus{outline:none}'
			. '.mbaio-btt:focus-visible{outline:2px solid var(--mbaio-btt-progress);outline-offset:3px}'
			. '.mbaio-btt__ring{position:absolute;inset:0;width:100%;height:100%;overflow:visible;transform:rotate(-90deg)}'
			. '.mbaio-btt__bg{fill:var(--mbaio-btt-bg)}'
			. '.mbaio-btt__track,.mbaio-btt__progress{fill:none}'
			. '.mbaio-btt__track{stroke:var(--mbaio-btt-track)}'
			. '.mbaio-btt__progress{stroke:var(--mbaio-btt-progress);stroke-dasharray:100;stroke-dashoffset:var(--mbaio-btt-offset,100);transition:stroke-dashoffset .1s linear}'
			. '.mbaio-btt__icon{position:relative;width:42%;height:42%}'
			. '.mbaio-btt__icon--mask{display:block;background:currentColor;-webkit-mask:var(--mbaio-btt-img) center/contain no-repeat;mask:var(--mbaio-btt-img) center/contain no-repeat}'
			. '.mbaio-btt__icon--img{display:block;object-fit:contain;max-width:none;border:0;box-shadow:none}'
			. '@media (prefers-reduced-motion:reduce){.mbaio-btt,.mbaio-btt__progress{transition:none}}'
			. '@media print{.mbaio-btt{display:none!important}}';
	}
}
