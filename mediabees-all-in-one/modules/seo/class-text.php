<?php
/**
 * Text-Hilfsfunktionen für Analyse und llms.txt (UTF-8, deutsche Umlaute).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Seo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Text-Werkzeuge.
 */
final class Text {

	/**
	 * Für Vergleiche normalisieren: Entities auflösen, Kleinbuchstaben, Leerraum zusammenfassen.
	 *
	 * @param string $text Text.
	 */
	public static function normalize( string $text ): string {
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( array( "\u{00A0}", "\u{2019}", "\u{2018}", "\u{00AD}" ), array( ' ', "'", "'", '' ), $text );
		$text = mb_strtolower( $text, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text ) ?? $text;
		return trim( $text );
	}

	/**
	 * HTML in lesbaren Text umwandeln (Absätze bleiben als Zeilenumbrüche erhalten).
	 *
	 * @param string $html HTML.
	 */
	public static function html_to_text( string $html ): string {
		$html = self::remove_invisible( $html );
		$html = preg_replace( '#<br\s*/?>#i', "\n", $html ) ?? $html;
		$html = preg_replace( '#</(p|div|h[1-6]|li|tr|blockquote|section|article|ul|ol|table|figure|figcaption)>#i', "$0\n\n", $html ) ?? $html;
		$text = strip_tags( $html ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Skripte wurden oben entfernt.
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( "\u{00A0}", ' ', $text );
		$text = preg_replace( '/[ \t]+/u', ' ', $text ) ?? $text;
		$text = preg_replace( '/ *\n */u', "\n", $text ) ?? $text;
		$text = preg_replace( '/\n{3,}/u', "\n\n", $text ) ?? $text;
		return trim( $text );
	}

	/**
	 * Entfernt Skripte, Styles und ähnliche unsichtbare Bereiche.
	 *
	 * @param string $html HTML.
	 */
	public static function remove_invisible( string $html ): string {
		// Ohne Regex, damit auch sehr große Bereiche (z. B. Inline-SVG) sicher entfernt werden.
		foreach ( array( 'script', 'style', 'noscript', 'template', 'svg', 'iframe' ) as $tag ) {
			$html = self::remove_between( $html, '<' . $tag, '</' . $tag . '>', true );
		}
		return self::remove_between( $html, '<!--', '-->', false );
	}

	/**
	 * Entfernt alle Bereiche zwischen Start- und Endmarke (ohne Groß-/Kleinschreibung).
	 *
	 * @param string $html     HTML.
	 * @param string $start    Startmarke.
	 * @param string $end      Endmarke.
	 * @param bool   $is_tag   Startmarke ist ein Tag-Name (Wortgrenze prüfen).
	 */
	private static function remove_between( string $html, string $start, string $end, bool $is_tag ): string {
		$offset = 0;
		$result = '';
		$length = strlen( $start );
		while ( false !== ( $pos = stripos( $html, $start, $offset ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$next = $html[ $pos + $length ] ?? '';
			if ( $is_tag && '' !== $next && ! in_array( $next, array( ' ', '>', '/', "\t", "\n", "\r" ), true ) ) {
				$result .= substr( $html, $offset, $pos + $length - $offset );
				$offset  = $pos + $length;
				continue;
			}
			$result .= substr( $html, $offset, $pos - $offset ) . ' ';
			$close   = stripos( $html, $end, $pos + $length );
			if ( false === $close ) {
				return $result;
			}
			$offset = $close + strlen( $end );
		}
		return $result . substr( $html, $offset );
	}

	/**
	 * Text auf eine Zeile bringen.
	 *
	 * @param string $text Text.
	 */
	public static function single_line( string $text ): string {
		return trim( preg_replace( '/\s+/u', ' ', $text ) ?? $text );
	}

	/**
	 * Wörter zählen.
	 *
	 * @param string $text Reiner Text.
	 */
	public static function word_count( string $text ): int {
		return (int) preg_match_all( "/[\p{L}\p{N}]+(?:['’\-][\p{L}\p{N}]+)*/u", $text );
	}

	/**
	 * Zählt, wie oft eine Phrase als ganze Wortfolge vorkommt.
	 *
	 * @param string $text   Text (beliebig, wird normalisiert).
	 * @param string $phrase Gesuchte Phrase.
	 */
	public static function count_phrase( string $text, string $phrase ): int {
		$phrase = self::normalize( $phrase );
		if ( '' === $phrase ) {
			return 0;
		}
		$words   = preg_split( '/\s+/u', $phrase ) ?: array( $phrase );
		$pattern = implode(
			'[\s\-]+',
			array_map(
				static function ( string $word ): string {
					return preg_quote( $word, '/' );
				},
				$words
			)
		);
		return (int) preg_match_all( '/(?<![\p{L}\p{N}])' . $pattern . '(?![\p{L}\p{N}])/u', self::normalize( $text ) );
	}

	/**
	 * Füllwörter, die bei der flexiblen Keyword-Suche ignoriert werden.
	 */
	private const STOPWORDS = array(
		'der', 'die', 'das', 'den', 'dem', 'des', 'ein', 'eine', 'einen', 'einem', 'einer', 'eines',
		'und', 'oder', 'in', 'im', 'am', 'an', 'auf', 'aus', 'bei', 'mit', 'von', 'vom', 'zu', 'zum', 'zur',
		'für', 'über', 'unter', 'nach', 'vor', 'ist', 'sind', 'als', 'wie', 'the', 'a', 'of', 'and', 'for', 'to',
	);

	/**
	 * Steht das Keyword in Anführungszeichen (= nur exakte Wortfolge)?
	 *
	 * @param string $keyword Keyword.
	 */
	public static function is_exact( string $keyword ): bool {
		return (bool) preg_match( '/^\s*["„“”«»\'].+["„“”«»\']\s*$/u', $keyword );
	}

	/**
	 * Keyword ohne Anführungszeichen.
	 *
	 * @param string $keyword Keyword.
	 */
	public static function strip_quotes( string $keyword ): string {
		return trim( $keyword, " \t\"„“”«»'" );
	}

	/**
	 * Inhaltswörter eines Keywords (ohne Füllwörter, außer das Keyword besteht nur aus solchen).
	 *
	 * @param string $keyword Keyword.
	 * @return string[]
	 */
	public static function keyword_words( string $keyword ): array {
		$normalized = self::normalize( self::strip_quotes( $keyword ) );
		preg_match_all( "/[\p{L}\p{N}]+(?:['’][\p{L}\p{N}]+)*/u", $normalized, $m );
		$words   = array_values( array_unique( $m[0] ) );
		$content = array_values( array_diff( $words, self::STOPWORDS ) );
		return $content ? $content : $words;
	}

	/**
	 * Kommt das Keyword vor? Wie bei Yoast: alle Wörter des Keywords (in beliebiger Reihenfolge,
	 * Füllwörter dazwischen erlaubt). In Anführungszeichen nur als exakte Wortfolge.
	 *
	 * @param string $text    Text.
	 * @param string $keyword Keyword.
	 */
	public static function contains( string $text, string $keyword ): bool {
		if ( self::count_phrase( $text, self::strip_quotes( $keyword ) ) > 0 ) {
			return true;
		}
		return ! self::is_exact( $keyword ) && self::has_all_words( $text, self::keyword_words( $keyword ) );
	}

	/**
	 * Wie oft kommt das Keyword vor? Exakte Treffer zählen einzeln; sonst zählt jeder Satz,
	 * der alle Wörter des Keywords enthält, einmal.
	 *
	 * @param string $text    Text.
	 * @param string $keyword Keyword.
	 */
	public static function count_keyword( string $text, string $keyword ): int {
		$phrase    = self::strip_quotes( $keyword );
		$exact     = self::is_exact( $keyword );
		$words     = self::keyword_words( $keyword );
		$sentences = preg_split( '/(?<=[.!?…])\s+|\n+/u', $text ) ?: array( $text );
		$count     = 0;
		foreach ( $sentences as $sentence ) {
			$hits = self::count_phrase( $sentence, $phrase );
			if ( 0 === $hits && ! $exact && self::has_all_words( $sentence, $words ) ) {
				$hits = 1;
			}
			$count += $hits;
		}
		return $count;
	}

	/**
	 * Enthält der Text alle Wörter als ganze Wörter?
	 *
	 * @param string   $text  Text.
	 * @param string[] $words Wörter (normalisiert).
	 */
	private static function has_all_words( string $text, array $words ): bool {
		if ( ! $words ) {
			return false;
		}
		$text = self::normalize( $text );
		foreach ( $words as $word ) {
			if ( ! preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $word, '/' ) . '(?![\p{L}\p{N}])/u', $text ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Text des ersten nicht leeren Absatzes.
	 *
	 * @param string $html HTML.
	 */
	public static function first_paragraph( string $html ): string {
		$html = self::remove_invisible( $html );
		if ( preg_match_all( '#<p\b[^>]*>(.*?)</p>#is', $html, $matches ) ) {
			foreach ( $matches[1] as $paragraph ) {
				$text = self::single_line( self::html_to_text( $paragraph ) );
				if ( '' !== $text ) {
					return $text;
				}
			}
		}
		$text  = self::html_to_text( $html );
		$parts = preg_split( '/\n{2,}/u', $text ) ?: array();
		foreach ( $parts as $part ) {
			if ( self::word_count( $part ) >= 8 ) {
				return self::single_line( $part );
			}
		}
		return '';
	}

	/**
	 * Texte der Überschriften bestimmter Ebenen.
	 *
	 * @param string $html   HTML.
	 * @param int[]  $levels Ebenen, z. B. [2, 3].
	 * @return string[]
	 */
	public static function headings( string $html, array $levels = array( 2, 3 ) ): array {
		$levels = array_filter( array_map( 'intval', $levels ), static fn( $l ) => $l >= 1 && $l <= 6 );
		if ( ! $levels ) {
			return array();
		}
		$pattern = '#<h(' . implode( '|', $levels ) . ')\b[^>]*>(.*?)</h\1>#is';
		$result  = array();
		if ( preg_match_all( $pattern, self::remove_invisible( $html ), $matches ) ) {
			foreach ( $matches[2] as $heading ) {
				$text = self::single_line( self::html_to_text( $heading ) );
				if ( '' !== $text ) {
					$result[] = $text;
				}
			}
		}
		return $result;
	}

	/**
	 * Alt-Texte aller Bilder.
	 *
	 * @param string $html HTML.
	 * @return array{count:int, alts:string[]}
	 */
	public static function images( string $html ): array {
		$alts  = array();
		$count = 0;
		if ( preg_match_all( '#<img\b[^>]*>#i', self::remove_invisible( $html ), $matches ) ) {
			foreach ( $matches[0] as $tag ) {
				++$count;
				if ( preg_match( '/\salt\s*=\s*(["\'])(.*?)\1/is', $tag, $alt ) ) {
					$value = trim( html_entity_decode( $alt[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
					if ( '' !== $value ) {
						$alts[] = $value;
					}
				}
			}
		}
		return array(
			'count' => $count,
			'alts'  => $alts,
		);
	}

	/**
	 * E-Mail-Adresse (auch mit Umlauten und „mailto:“ davor).
	 */
	private const EMAIL_RE = '/(?:mailto:)?[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}\-]+(?:\.[\p{L}\p{N}\-]+)*\.\p{L}{2,}/iu';

	/**
	 * Entfernt Sätze mit E-Mail-Adressen (für automatisch erzeugte Beschreibungen – eine Adresse
	 * gehört nicht in Suchergebnisse und stünde dort unverschleiert im Quelltext).
	 * Ganze Sätze statt nur der Adresse, damit keine Satzreste wie „Schreiben Sie an oder an.“ bleiben.
	 *
	 * @param string $text Einzeiliger Text.
	 */
	public static function without_emails( string $text ): string {
		if ( false === strpos( $text, '@' ) || ! preg_match( self::EMAIL_RE, $text ) ) {
			return $text;
		}
		$parts = preg_split( '/(?<=[.!?…])\s+/u', $text );
		if ( ! is_array( $parts ) ) {
			return '';
		}
		$keep = array();
		foreach ( $parts as $part ) {
			if ( ! preg_match( self::EMAIL_RE, $part ) ) {
				$keep[] = $part;
			}
		}
		return self::single_line( implode( ' ', $keep ) );
	}

	/**
	 * Kürzt an einer Wortgrenze und hängt „…“ an.
	 *
	 * @param string $text Text.
	 * @param int    $max  Maximale Zeichenzahl inkl. „…“.
	 */
	public static function truncate( string $text, int $max ): string {
		$text = self::single_line( $text );
		if ( mb_strlen( $text, 'UTF-8' ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max - 1, 'UTF-8' );
		$space = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
		if ( false !== $space && $space > $max * 0.6 ) {
			$cut = mb_substr( $cut, 0, $space, 'UTF-8' );
		}
		return ( preg_replace( '/[\s,.;:–\-]+$/u', '', $cut ) ?? $cut ) . '…';
	}

	/**
	 * Einfaches HTML → Markdown für llms-full.txt.
	 *
	 * @param string $html HTML.
	 */
	public static function html_to_markdown( string $html ): string {
		$html = self::remove_invisible( $html );

		// Überschriften.
		$html = preg_replace_callback(
			'#<h([1-6])\b[^>]*>(.*?)</h\1>#is',
			static function ( array $m ): string {
				$level = max( 2, min( 6, (int) $m[1] + 1 ) ); // H1 der Seite wird zu ###, da ## der Seitentitel ist.
				return "\n\n" . str_repeat( '#', $level ) . ' ' . self::single_line( self::html_to_text( $m[2] ) ) . "\n\n";
			},
			$html
		) ?? $html;

		// Listenpunkte.
		$html = preg_replace_callback(
			'#<li\b[^>]*>(.*?)</li>#is',
			static function ( array $m ): string {
				return "\n- " . self::single_line( self::html_to_text( $m[1] ) ) . "\n";
			},
			$html
		) ?? $html;

		// Links: [Text](URL), nur http(s).
		$html = preg_replace_callback(
			'#<a\b[^>]*href\s*=\s*(["\'])(https?://[^"\']+)\1[^>]*>(.*?)</a>#is',
			static function ( array $m ): string {
				$text = self::single_line( self::html_to_text( $m[3] ) );
				if ( '' === $text ) {
					return '';
				}
				return '[' . self::escape_markdown( $text ) . '](' . self::markdown_url( html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . ')';
			},
			$html
		) ?? $html;

		$text = self::html_to_text( $html );
		$text = preg_replace( '/\n(- [^\n]*)\n\n(?=- )/u', "\n$1\n", $text ) ?? $text;
		return trim( $text );
	}

	/**
	 * Maskiert eckige Klammern für Markdown-Linktexte.
	 *
	 * @param string $text Text.
	 */
	public static function escape_markdown( string $text ): string {
		return str_replace( array( '\\', '[', ']' ), array( '\\\\', '\\[', '\\]' ), $text );
	}

	/**
	 * Kodiert Leerzeichen und Klammern in URLs für Markdown.
	 *
	 * @param string $url URL.
	 */
	public static function markdown_url( string $url ): string {
		return str_replace( array( ' ', '(', ')', '<', '>' ), array( '%20', '%28', '%29', '%3C', '%3E' ), $url );
	}
}
