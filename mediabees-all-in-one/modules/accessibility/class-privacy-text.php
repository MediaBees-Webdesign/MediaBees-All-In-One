<?php
/**
 * Barrierefreiheit: Abschnitt für die Datenschutzerklärung (Text und Shortcode).
 *
 * Der Shortcode ist immer registriert, auch wenn das Modul aus ist – dann gibt er
 * nichts aus. So steht nie „[mb_datenschutz_barrierefreiheit]“ als Text auf der Seite.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Accessibility;

use MediaBees\AIO\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Textbaustein „Barrierefreiheits-Einstellungen“.
 */
final class Privacy_Text {

	public const SHORTCODE = 'mb_datenschutz_barrierefreiheit';

	/**
	 * Erlaubte Überschriften (Attribut „ueberschrift“).
	 */
	private const HEADINGS = array( 'h2', 'h3', 'h4', 'h5', 'h6', 'keine' );

	/**
	 * Shortcode registrieren.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
	}

	/**
	 * Überschrift des Abschnitts.
	 */
	public static function title(): string {
		return __( 'Barrierefreiheits-Einstellungen', 'mediabees-all-in-one' );
	}

	/**
	 * Absätze des Abschnitts (Besucher-Ansprache mit „Sie“).
	 *
	 * @return string[]
	 */
	public static function paragraphs(): array {
		return array(
			__( 'Auf unserer Website können Sie über das Symbol „Barrierefreiheit“ die Darstellung anpassen, z. B. Schriftgröße, Kontrast oder Animationen. Die Funktion wird von unserem eigenen Server geladen; externe Dienste sind nicht beteiligt.', 'mediabees-all-in-one' ),
			__( 'Damit Ihre Auswahl auf allen Seiten gilt, wird sie ausschließlich im lokalen Speicher Ihres Browsers (localStorage) abgelegt – erst wenn Sie eine Einstellung ändern. Es werden keine Cookies gesetzt, und die Daten werden nicht an uns oder Dritte übertragen. Mit „Alles zurücksetzen“ im Widget oder durch Löschen der Website-Daten in Ihrem Browser entfernen Sie die Einstellungen jederzeit. Die Speicherung ist für diese von Ihnen ausdrücklich gewünschte Funktion unbedingt erforderlich (§ 25 Abs. 2 Nr. 2 TDDDG).', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Als Klartext (zum Kopieren).
	 */
	public static function plain(): string {
		return self::title() . "\n\n" . implode( "\n\n", self::paragraphs() );
	}

	/**
	 * Ist das Modul Barrierefreiheit an?
	 */
	public static function module_on(): bool {
		return Plugin::instance()->registry()->is_enabled( Accessibility_Module::ID );
	}

	/**
	 * Shortcode [mb_datenschutz_barrierefreiheit ueberschrift="h3|h2|…|keine"].
	 *
	 * @param array<string, string>|string $atts Attribute.
	 */
	public static function shortcode( $atts = array() ): string {
		if ( ! self::module_on() ) {
			return '';
		}
		$atts    = shortcode_atts( array( 'ueberschrift' => 'h3' ), is_array( $atts ) ? $atts : array(), self::SHORTCODE );
		$heading = strtolower( trim( (string) $atts['ueberschrift'] ) );
		if ( ! in_array( $heading, self::HEADINGS, true ) ) {
			$heading = 'h3';
		}

		$html = '<div class="mbaio-privacy-a11y">';
		if ( 'keine' !== $heading ) {
			$html .= '<' . $heading . '>' . esc_html( self::title() ) . '</' . $heading . '>';
		}
		foreach ( self::paragraphs() as $paragraph ) {
			$html .= '<p>' . esc_html( $paragraph ) . '</p>';
		}
		return $html . '</div>';
	}
}
