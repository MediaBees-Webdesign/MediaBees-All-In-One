<?php
/**
 * Statistik: Abschnitt für die Datenschutzerklärung (Text und Shortcode).
 *
 * Der Shortcode ist immer registriert, auch wenn das Modul aus ist – dann gibt er
 * nichts aus. So steht nie „[mb_datenschutz_statistik]“ als Text auf der Seite.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Statistics;

use MediaBees\AIO\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Textbaustein „Reichweitenmessung ohne Cookies“.
 */
final class Privacy_Text {

	public const SHORTCODE = 'mb_datenschutz_statistik';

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
		return __( 'Reichweitenmessung ohne Cookies', 'mediabees-all-in-one' );
	}

	/**
	 * Absätze des Abschnitts (Besucher-Ansprache mit „Sie“).
	 *
	 * @return string[]
	 */
	public static function paragraphs(): array {
		return array(
			__( 'Um zu erfahren, wie oft unsere Seiten aufgerufen werden, nutzen wir eine eigene, datenschutzfreundliche Statistik. Sie läuft direkt auf dem Server unseres Hosting-Anbieters; externe Analysedienste setzen wir dafür nicht ein. Es werden keine Cookies gesetzt und keine Daten auf Ihrem Gerät gespeichert.', 'mediabees-all-in-one' ),
			__( 'Erfasst werden die aufgerufene Seite, die Website, von der Sie gekommen sind (nur deren Name), und die Geräteart (Smartphone, Tablet oder Desktop), die wir aus der Browserkennung ableiten. Ihre IP-Adresse wird nicht gespeichert: Um Besucher eines Tages zu zählen, wird aus IP-Adresse und Browserkennung mit einem täglich wechselnden Schlüssel ein nicht umkehrbarer Prüfwert gebildet, der zusammen mit dem Schlüssel am Folgetag gelöscht wird. Eine Wiedererkennung über mehrere Tage oder eine Zuordnung zu Ihrer Person ist damit nicht möglich.', 'mediabees-all-in-one' ),
			sprintf(
				/* translators: %d: Monate bis zur Löschung. */
				__( 'Gespeichert werden ausschließlich zusammengefasste Tageszahlen; sie werden nach %d Monaten gelöscht. Die Daten werden nicht an Dritte weitergegeben. Rechtsgrundlage ist unser berechtigtes Interesse an der Auswertung der Nutzung unserer Website (Art. 6 Abs. 1 lit. f DSGVO).', 'mediabees-all-in-one' ),
				Db::RETENTION_MONTHS
			),
			__( 'Sie können dieser Verarbeitung jederzeit aus Gründen, die sich aus Ihrer besonderen Situation ergeben, widersprechen (Art. 21 DSGVO). Nutzen Sie dafür die in dieser Datenschutzerklärung genannten Kontaktdaten.', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Als Klartext (zum Kopieren).
	 */
	public static function plain(): string {
		return self::title() . "\n\n" . implode( "\n\n", self::paragraphs() );
	}

	/**
	 * Ist das Statistik-Modul an?
	 */
	public static function module_on(): bool {
		return Plugin::instance()->registry()->is_enabled( Statistics_Module::ID );
	}

	/**
	 * Shortcode [mb_datenschutz_statistik ueberschrift="h3|h2|…|keine"].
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

		$html = '<div class="mbaio-privacy-stats">';
		if ( 'keine' !== $heading ) {
			$html .= '<' . $heading . '>' . esc_html( self::title() ) . '</' . $heading . '>';
		}
		foreach ( self::paragraphs() as $paragraph ) {
			$html .= '<p>' . esc_html( $paragraph ) . '</p>';
		}
		return $html . '</div>';
	}
}
