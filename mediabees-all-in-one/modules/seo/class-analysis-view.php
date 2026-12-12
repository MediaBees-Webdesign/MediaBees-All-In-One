<?php
/**
 * Darstellung der Analyse-Ergebnisse (barrierefrei: Status immer auch als Text).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Analyse-Ansicht.
 */
final class Analysis_View {

	/**
	 * Erlaubte Statuswerte für CSS-Klassen.
	 */
	private const STATUSES = array( Analysis::GOOD, Analysis::OK, Analysis::BAD, Analysis::INFO, Analysis::NONE );

	/**
	 * HTML der Ergebnisse. Alle Werte werden escaped.
	 *
	 * @param array<string, mixed>|null $result Ergebnis aus Analysis::run().
	 */
	public static function render( ?array $result ): string {
		if ( null === $result ) {
			return '<p class="mbaio-analysis__empty">' . esc_html__( 'Noch keine Analyse vorhanden. Speichere die Seite oder klicke auf „Analyse aktualisieren“.', 'mediabees-all-in-one' ) . '</p>';
		}

		$score = self::status( $result['score'] ?? Analysis::NONE );
		$html  = '<div class="mbaio-analysis">';

		$html .= '<p class="mbaio-analysis__summary">';
		$html .= '<span class="mbaio-analysis__summary-label">' . esc_html__( 'Gesamtbewertung:', 'mediabees-all-in-one' ) . '</span> ';
		$html .= self::badge( $score );
		$html .= '</p>';

		$keywords = isset( $result['keywords'] ) && is_array( $result['keywords'] ) ? $result['keywords'] : array();

		if ( ! $keywords ) {
			$html .= '<p>' . esc_html__( 'Trage oben ein Fokus-Keyword ein, damit der Inhalt darauf geprüft werden kann.', 'mediabees-all-in-one' ) . '</p>';
		}

		foreach ( $keywords as $index => $keyword ) {
			$kw_status = self::status( $keyword['score'] ?? Analysis::NONE );
			$label     = ! empty( $keyword['main'] ) ? __( 'Haupt-Keyword', 'mediabees-all-in-one' ) : __( 'Weiteres Keyword', 'mediabees-all-in-one' );

			$html .= '<details class="mbaio-analysis__group"' . ( 0 === $index ? ' open' : '' ) . '>';
			$html .= '<summary>';
			$html .= self::badge( $kw_status );
			$html .= ' <span>' . esc_html( $label ) . ': „' . esc_html( (string) ( $keyword['keyword'] ?? '' ) ) . '“</span>';
			$html .= '</summary>';
			$html .= self::list( isset( $keyword['checks'] ) && is_array( $keyword['checks'] ) ? $keyword['checks'] : array() );
			$html .= '</details>';
		}

		$general = isset( $result['general'] ) && is_array( $result['general'] ) ? $result['general'] : array();
		if ( $general ) {
			$html .= '<details class="mbaio-analysis__group" open>';
			$html .= '<summary><span>' . esc_html__( 'Allgemein', 'mediabees-all-in-one' ) . '</span></summary>';
			$html .= self::list( $general );
			$html .= '</details>';
		}

		if ( ! empty( $result['time'] ) ) {
			$html .= '<p class="mbaio-analysis__time">';
			$html .= esc_html(
				sprintf(
					/* translators: %s: Datum und Uhrzeit */
					__( 'Stand der Analyse: %s', 'mediabees-all-in-one' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $result['time'] )
				)
			);
			$html .= '</p>';
		}

		$html .= '</div>';
		return $html;
	}

	/**
	 * Liste von Prüfergebnissen, schlechteste zuerst.
	 *
	 * @param array<int, array<string, string>> $checks Prüfungen.
	 */
	private static function list( array $checks ): string {
		$order = array(
			Analysis::BAD  => 0,
			Analysis::OK   => 1,
			Analysis::INFO => 2,
			Analysis::GOOD => 3,
		);
		usort(
			$checks,
			static function ( $a, $b ) use ( $order ) {
				return ( $order[ $a['status'] ?? '' ] ?? 4 ) <=> ( $order[ $b['status'] ?? '' ] ?? 4 );
			}
		);

		$html = '<ul class="mbaio-checks">';
		foreach ( $checks as $check ) {
			$status = self::status( $check['status'] ?? '' );
			$html  .= '<li class="mbaio-check mbaio-check--' . esc_attr( $status ) . '">';
			$html  .= self::badge( $status );
			$html  .= ' <span>' . esc_html( (string) ( $check['message'] ?? '' ) ) . '</span>';
			$html  .= '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Statusmarke: Form + Text (nicht nur Farbe).
	 *
	 * @param string $status Bewertung.
	 */
	public static function badge( string $status ): string {
		$status = self::status( $status );
		return '<span class="mbaio-badge mbaio-badge--' . esc_attr( $status ) . '"><span class="mbaio-badge__icon" aria-hidden="true"></span>'
			. '<span class="mbaio-badge__text">' . esc_html( Analysis::label( $status ) ) . '</span></span>';
	}

	/**
	 * Nur bekannte Statuswerte zulassen.
	 *
	 * @param mixed $status Wert.
	 */
	private static function status( $status ): string {
		return in_array( $status, self::STATUSES, true ) ? $status : Analysis::NONE;
	}
}
