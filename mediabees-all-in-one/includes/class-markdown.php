<?php
/**
 * Kleiner, sicherer Markdown-Leser – für die Patchnotes im Fenster „Details ansehen“ bei Updates.
 *
 * Unterstützt bewusst nur das, was Patchnotes brauchen:
 * ## und ### Überschriften, Absätze, Aufzählungen (- und 1.), Hinweiskästen (> **Achtung:** …),
 * **fett**, `Code` und Neu-Markierungen ({neu 1.40}). Aller Text wird vor der Umwandlung escaped,
 * HTML in den Dateien wird also nie ausgeführt.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Markdown.
 */
final class Markdown {

	/**
	 * Wandelt Markdown in HTML um. Jede Überschrift beginnt einen eigenen Abschnitt
	 * (div.mbaio-guide__chunk), damit die Suche einzelne Abschnitte ein- und ausblenden kann.
	 *
	 * @param string $markdown  Inhalt.
	 * @param string $id_prefix Präfix für die IDs der Überschriften (Sprungmarken).
	 * @param int    $level     HTML-Ebene für „##“ (### ist eine Ebene tiefer).
	 * @return array{html:string, headings:array<int, array{level:int, id:string, text:string}>}
	 */
	public static function render( string $markdown, string $id_prefix, int $level = 3 ): array {
		$lines    = preg_split( '/\R/u', $markdown ) ?: array();
		$html     = '';
		$headings = array();
		$used     = array();
		$block    = null; // Offener Block: p, ul, ol, quote.
		$buffer   = array(); // Zeilen bzw. Listenpunkte des offenen Blocks.
		$chunk    = false;

		$flush = static function () use ( &$block, &$buffer, &$html ): void {
			if ( null === $block || ! $buffer ) {
				$block  = null;
				$buffer = array();
				return;
			}
			if ( 'p' === $block ) {
				$html .= '<p>' . self::inline( implode( ' ', $buffer ) ) . '</p>';
			} elseif ( 'ul' === $block || 'ol' === $block ) {
				$html .= '<' . $block . '>';
				foreach ( $buffer as $item ) {
					$html .= '<li>' . self::inline( $item ) . '</li>';
				}
				$html .= '</' . $block . '>';
			} elseif ( 'quote' === $block ) {
				$text = implode( ' ', $buffer );
				$type = 'info';
				if ( preg_match( '/^\*\*(Achtung|Wichtig|Vorsicht)\b/u', $text ) ) {
					$type = 'warning';
				} elseif ( preg_match( '/^\*\*Tipp\b/u', $text ) ) {
					$type = 'tip';
				}
				$icon  = 'warning' === $type ? 'dashicons-warning' : ( 'tip' === $type ? 'dashicons-lightbulb' : 'dashicons-info-outline' );
				$html .= '<div class="mbaio-guide__callout mbaio-guide__callout--' . $type . '"><span class="dashicons ' . $icon . '" aria-hidden="true"></span><p>' . self::inline( $text ) . '</p></div>';
			}
			$block  = null;
			$buffer = array();
		};

		foreach ( $lines as $line ) {
			$trim = trim( $line );

			if ( '' === $trim ) {
				$flush();
				continue;
			}

			if ( preg_match( '/^(#{2,3})\s+(.+)$/u', $trim, $m ) ) {
				$flush();
				$depth = strlen( $m[1] ) - 2 + $level;
				$text  = trim( $m[2] );
				$plain = trim( (string) preg_replace( '/\{neu\s+[0-9.]+\}/u', '', $text ) );
				$id    = self::unique_id( $id_prefix . '-' . self::slug( $plain ), $used );
				if ( $chunk ) {
					$html .= '</div>';
				}
				$html      .= '<div class="mbaio-guide__chunk">';
				$chunk      = true;
				$html      .= '<h' . $depth . ' class="mbaio-guide__h' . ( strlen( $m[1] ) ) . '" id="' . esc_attr( $id ) . '">' . self::inline( $text ) . '</h' . $depth . '>';
				$headings[] = array(
					'level' => strlen( $m[1] ),
					'id'    => $id,
					'text'  => $plain,
				);
				continue;
			}

			if ( ! $chunk ) {
				$html .= '<div class="mbaio-guide__chunk">';
				$chunk = true;
			}

			if ( preg_match( '/^>\s?(.*)$/u', $trim, $m ) ) {
				if ( 'quote' !== $block ) {
					$flush();
					$block = 'quote';
				}
				$buffer[] = $m[1];
				continue;
			}

			if ( preg_match( '/^[-*]\s+(.+)$/u', $trim, $m ) ) {
				if ( 'ul' !== $block ) {
					$flush();
					$block = 'ul';
				}
				$buffer[] = $m[1];
				continue;
			}

			if ( preg_match( '/^\d+[.)]\s+(.+)$/u', $trim, $m ) ) {
				if ( 'ol' !== $block ) {
					$flush();
					$block = 'ol';
				}
				$buffer[] = $m[1];
				continue;
			}

			// Fortsetzungszeile: gehört zum offenen Block (bei Listen zum letzten Punkt).
			if ( ( 'ul' === $block || 'ol' === $block ) && $buffer ) {
				$buffer[ count( $buffer ) - 1 ] .= ' ' . $trim;
				continue;
			}
			if ( 'p' !== $block && 'quote' !== $block ) {
				$flush();
				$block = 'p';
			}
			$buffer[] = $trim;
		}

		$flush();
		if ( $chunk ) {
			$html .= '</div>';
		}

		return array(
			'html'     => $html,
			'headings' => $headings,
		);
	}

	/**
	 * Inline-Formatierung. Der Text wird zuerst escaped.
	 *
	 * @param string $text Text.
	 */
	public static function inline( string $text ): string {
		$text  = esc_html( $text );
		$codes = array();

		// Code zuerst herausnehmen, damit ** darin nicht als fett gilt.
		$text = preg_replace_callback(
			'/`([^`]+)`/u',
			static function ( array $m ) use ( &$codes ): string {
				$codes[] = '<code>' . $m[1] . '</code>';
				return "\x1A" . ( count( $codes ) - 1 ) . "\x1A";
			},
			$text
		) ?? $text;

		$text = preg_replace( '/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $text ) ?? $text;
		$text = preg_replace_callback(
			'/\s*\{neu\s+([0-9]+\.[0-9]+)(?:\.[0-9]+)?\}/u',
			static function ( array $m ): string {
				return self::is_recent( $m[1] )
					/* translators: %s: Versionsnummer, z. B. 1.40 */
					? ' <span class="mbaio-badge-new">' . esc_html( sprintf( __( 'Neu in %s', 'mediabees-all-in-one' ), $m[1] ) ) . '</span>'
					: '';
			},
			$text
		) ?? $text;

		return preg_replace_callback(
			"/\x1A(\d+)\x1A/",
			static function ( array $m ) use ( $codes ): string {
				return $codes[ (int) $m[1] ] ?? '';
			},
			$text
		) ?? $text;
	}

	/**
	 * Neu-Markierungen gelten für die installierte und die vorige Minor-Version.
	 *
	 * @param string $version Version (Major.Minor).
	 */
	public static function is_recent( string $version ): bool {
		$current = array_map( 'intval', explode( '.', MBAIO_VERSION ) );
		$marked  = array_map( 'intval', explode( '.', $version ) );
		if ( count( $current ) < 2 || count( $marked ) < 2 || $current[0] !== $marked[0] ) {
			return false;
		}
		return $marked[1] <= $current[1] && $marked[1] >= $current[1] - 1;
	}

	/**
	 * Sprungmarke aus einer Überschrift.
	 *
	 * @param string $text Text.
	 */
	public static function slug( string $text ): string {
		$text = mb_strtolower( $text, 'UTF-8' );
		$text = strtr(
			$text,
			array(
				'ä' => 'ae',
				'ö' => 'oe',
				'ü' => 'ue',
				'ß' => 'ss',
			)
		);
		$text = (string) preg_replace( '/[^a-z0-9]+/', '-', $text );
		$text = trim( $text, '-' );
		return '' !== $text ? $text : 'abschnitt';
	}

	/**
	 * Eindeutige ID innerhalb einer Datei.
	 *
	 * @param string            $id   Wunsch-ID.
	 * @param array<string,int> $used Bereits vergebene IDs.
	 */
	private static function unique_id( string $id, array &$used ): string {
		if ( ! isset( $used[ $id ] ) ) {
			$used[ $id ] = 1;
			return $id;
		}
		++$used[ $id ];
		return $id . '-' . $used[ $id ];
	}
}
