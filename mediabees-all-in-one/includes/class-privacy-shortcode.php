<?php
/**
 * Sammel-Shortcode [mb_datenschutz]: alle Datenschutz-Abschnitte der eingeschalteten Module.
 *
 * Die einzelnen Shortcodes [mb_datenschutz_statistik] und [mb_datenschutz_barrierefreiheit]
 * funktionieren weiter. Steht einer davon zusätzlich auf derselben Seite, lässt der
 * Sammel-Shortcode diesen Abschnitt weg – so erscheint kein Text doppelt.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sammel-Shortcode.
 */
final class Privacy_Shortcode {

	public const SHORTCODE = 'mb_datenschutz';

	/**
	 * Inhalt je Seite (für die Suche nach einzelnen Shortcodes).
	 *
	 * @var array<int, string>
	 */
	private static $haystacks = array();

	/**
	 * Shortcode registrieren (immer, auch ohne eingeschaltete Module).
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
	}

	/**
	 * Abschnitte in fester Reihenfolge: Modul-ID => [ Klasse des Textbausteins ].
	 *
	 * @return array<string, class-string>
	 */
	public static function sections(): array {
		return array(
			'statistics'    => Modules\Statistics\Privacy_Text::class,
			'accessibility' => Modules\Accessibility\Privacy_Text::class,
		);
	}

	/**
	 * Steht der Sammel-Shortcode in einem Text?
	 *
	 * @param string $text Inhalt (auch Elementor-JSON).
	 */
	public static function found_in( string $text ): bool {
		return 1 === preg_match( '/\[' . self::SHORTCODE . '(?=[\s\]\/])/i', $text );
	}

	/**
	 * Inhalt der aktuellen Seite samt Elementor-Daten.
	 */
	private static function haystack(): string {
		$post = get_post();
		if ( ! $post instanceof \WP_Post ) {
			return '';
		}
		$id = (int) $post->ID;
		if ( ! isset( self::$haystacks[ $id ] ) ) {
			$text = (string) $post->post_content;
			$data = get_post_meta( $id, '_elementor_data', true );
			if ( is_string( $data ) ) {
				$text .= "\n" . $data;
			} elseif ( is_array( $data ) ) {
				$text .= "\n" . (string) wp_json_encode( $data );
			}
			self::$haystacks[ $id ] = $text;
		}
		return self::$haystacks[ $id ];
	}

	/**
	 * Shortcode [mb_datenschutz ueberschrift="h3|h2|…|keine"].
	 *
	 * @param array<string, string>|string $atts Attribute.
	 */
	public static function shortcode( $atts = array() ): string {
		$atts     = is_array( $atts ) ? $atts : array();
		$haystack = self::haystack();
		$html     = '';
		foreach ( self::sections() as $class ) {
			if ( ! class_exists( $class ) || ! $class::module_on() ) {
				continue;
			}
			// Einzelner Shortcode steht schon auf der Seite: nicht doppelt ausgeben.
			if ( '' !== $haystack && false !== stripos( $haystack, '[' . $class::SHORTCODE ) ) {
				continue;
			}
			$html .= $class::shortcode( $atts );
		}
		return '' !== $html ? '<div class="mbaio-privacy">' . $html . '</div>' : '';
	}
}
