<?php
/**
 * Ermittelt den tatsächlichen Inhalt eines Beitrags als HTML – auch bei Elementor-Seiten.
 *
 * Elementor speichert bei jedem Speichern eine HTML-Fassung der Seite in post_content.
 * Diese wird bevorzugt verwendet. Fehlt sie, wird der Text aus den Elementor-Daten
 * (_elementor_data) gelesen. Es wird nichts gerendert und nichts ausgeführt.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inhalts-Ermittlung.
 */
final class Content_Resolver {

	/**
	 * Maximale Größe von Inhalten, die analysiert werden (Schutz vor sehr großen Eingaben).
	 */
	public const MAX_BYTES = 2097152;

	/**
	 * Elementor-Einstellungen, die sichtbaren Text enthalten.
	 */
	private const ELEMENTOR_TEXT_KEYS = array(
		'title',
		'title_text',
		'description_text',
		'description',
		'editor',
		'text',
		'content',
		'tab_title',
		'tab_content',
		'testimonial_content',
		'item_description',
		'inner_text',
		'alert_title',
		'alert_description',
		'before_text',
		'highlighted_text',
		'rotating_text',
		'after_text',
		'prefix',
		'suffix',
		'heading',
		'sub_heading',
	);

	/**
	 * Wurde der Beitrag mit Elementor gebaut?
	 *
	 * @param int $post_id Beitrags-ID.
	 */
	public static function is_elementor( int $post_id ): bool {
		return 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true );
	}

	/**
	 * Inhalt als HTML.
	 *
	 * @param WP_Post     $post     Beitrag.
	 * @param string|null $override Ungespeicherter Inhalt aus dem Classic Editor (wird bei Elementor-Seiten ignoriert).
	 */
	public static function get_html( WP_Post $post, ?string $override = null ): string {
		$is_elementor = self::is_elementor( $post->ID );
		$html         = ( ! $is_elementor && null !== $override ) ? $override : (string) $post->post_content;

		if ( $is_elementor && '' === trim( Text::html_to_text( $html ) ) ) {
			$html = self::elementor_html( $post->ID );
		}

		if ( strlen( $html ) > self::MAX_BYTES ) {
			$html = mb_strcut( $html, 0, self::MAX_BYTES, 'UTF-8' );
		}

		$html = strip_shortcodes( $html );

		if ( function_exists( 'has_blocks' ) && has_blocks( $html ) ) {
			// Fremde Blöcke könnten etwas ausgeben – das darf JSON-Antworten und Header nicht stören.
			ob_start();
			$html = do_blocks( $html );
			ob_end_clean();
		} elseif ( ! $is_elementor ) {
			$html = wpautop( $html );
		}

		/**
		 * Filtert das HTML, das für Analyse und llms-full.txt verwendet wird.
		 *
		 * @param string  $html HTML.
		 * @param WP_Post $post Beitrag.
		 */
		return (string) apply_filters( 'mbaio_seo_content_html', $html, $post );
	}

	/**
	 * Baut HTML aus den Elementor-Daten (Fallback).
	 *
	 * @param int $post_id Beitrags-ID.
	 */
	public static function elementor_html( int $post_id ): string {
		$raw  = get_post_meta( $post_id, '_elementor_data', true );
		$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $data ) ) {
			return '';
		}
		return self::walk_elements( $data, 0 );
	}

	/**
	 * Läuft rekursiv durch die Elementor-Elemente.
	 *
	 * @param array<int, mixed> $elements Elemente.
	 * @param int               $depth    Tiefe (Schutz vor Endlosschleifen).
	 */
	private static function walk_elements( array $elements, int $depth ): string {
		if ( $depth > 30 ) {
			return '';
		}
		$html = '';
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
			if ( isset( $element['elType'] ) && 'widget' === $element['elType'] ) {
				$type  = isset( $element['widgetType'] ) && is_string( $element['widgetType'] ) ? $element['widgetType'] : '';
				$html .= self::widget_html( $type, $settings );
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$html .= self::walk_elements( $element['elements'], $depth + 1 );
			}
		}
		return $html;
	}

	/**
	 * HTML eines einzelnen Widgets.
	 *
	 * @param string               $type     Widget-Typ.
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	private static function widget_html( string $type, array $settings ): string {
		switch ( $type ) {
			case 'heading':
				$tag = isset( $settings['header_size'] ) && is_string( $settings['header_size'] ) && preg_match( '/^h[1-6]$/', $settings['header_size'] ) ? $settings['header_size'] : 'h2';
				$txt = isset( $settings['title'] ) && is_string( $settings['title'] ) ? wp_strip_all_tags( $settings['title'] ) : '';
				return '' !== $txt ? '<' . $tag . '>' . esc_html( $txt ) . '</' . $tag . '>' : '';

			case 'text-editor':
				return isset( $settings['editor'] ) && is_string( $settings['editor'] ) ? wpautop( wp_kses_post( $settings['editor'] ) ) : '';

			case 'image':
				$alt = '';
				if ( isset( $settings['image']['id'] ) ) {
					$alt = (string) get_post_meta( (int) $settings['image']['id'], '_wp_attachment_image_alt', true );
				}
				return '<img alt="' . esc_attr( $alt ) . '">';
		}

		$texts = array();
		self::collect_texts( $settings, $texts, 0 );
		$html = '';
		foreach ( $texts as $text ) {
			$html .= '<p>' . esc_html( $text ) . '</p>';
		}
		return $html;
	}

	/**
	 * Sammelt Texte aus bekannten Text-Einstellungen (auch in Wiederholungsfeldern).
	 *
	 * @param array<string|int, mixed> $settings Einstellungen.
	 * @param string[]                 $texts    Ergebnis.
	 * @param int                      $depth    Tiefe.
	 */
	private static function collect_texts( array $settings, array &$texts, int $depth ): void {
		if ( $depth > 5 ) {
			return;
		}
		foreach ( $settings as $key => $value ) {
			if ( is_array( $value ) ) {
				self::collect_texts( $value, $texts, $depth + 1 );
			} elseif ( is_string( $value ) && is_string( $key ) && in_array( $key, self::ELEMENTOR_TEXT_KEYS, true ) ) {
				$text = Text::single_line( Text::html_to_text( $value ) );
				if ( '' !== $text ) {
					$texts[] = $text;
				}
			}
		}
	}
}
