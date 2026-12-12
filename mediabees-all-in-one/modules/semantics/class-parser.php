<?php
/**
 * Semantik: Überschriften aus dem fertigen HTML einer Seite lesen.
 *
 * Jede Überschrift wird als kurze Liste gespeichert:
 *   [ 0 => Ebene 1–6, 1 => Text, 2 => Herkunft, 3 => Elementor-Vorlage (ID oder 0), 4 => versteckt auf ]
 * Herkunft: header, footer, theme (Seitentitel des Themes), content.
 * „versteckt auf“: Buchstaben d/t/m für Elementor-„Ausblenden auf Desktop/Tablet/Mobil“.
 *
 * Nicht gezählt werden Überschriften in Popups, in <template>/<noscript> und in Bereichen mit
 * hidden bzw. aria-hidden="true".
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Semantics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parser.
 */
final class Parser {

	/**
	 * Höchstzahl Überschriften je Seite.
	 */
	private const MAX = 300;

	/**
	 * Überschriften einer HTML-Seite.
	 *
	 * @param string $html HTML.
	 * @return array<int, array{0:int, 1:string, 2:string, 3:int, 4:string}>
	 */
	public static function headings( string $html ): array {
		if ( '' === trim( $html ) || ! class_exists( '\DOMDocument' ) ) {
			return array();
		}
		$previous = libxml_use_internal_errors( true );
		$doc      = new \DOMDocument();
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT | LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$xpath = new \DOMXPath( $doc );
		$nodes = $xpath->query( '//body//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]' );
		$out   = array();
		if ( ! $nodes ) {
			return $out;
		}
		foreach ( $nodes as $node ) {
			if ( ! $node instanceof \DOMElement ) {
				continue;
			}
			$context = self::context( $node );
			if ( null === $context ) {
				continue;
			}
			$out[] = array(
				(int) substr( strtolower( $node->nodeName ), 1 ),
				self::text( $node ),
				$context['origin'],
				$context['template'],
				$context['hide'],
			);
			if ( count( $out ) >= self::MAX ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Sichtbarer Text (bei reinen Bild-Überschriften wie einem Logo: der Alt-Text).
	 *
	 * @param \DOMElement $node Überschrift.
	 */
	private static function text( \DOMElement $node ): string {
		$text = trim( (string) preg_replace( '/[\s\x{00A0}\x{200B}]+/u', ' ', $node->textContent ) );
		if ( '' !== $text ) {
			return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 300 ) : substr( $text, 0, 300 );
		}
		foreach ( $node->getElementsByTagName( 'img' ) as $img ) {
			$alt = trim( (string) $img->getAttribute( 'alt' ) );
			if ( '' !== $alt ) {
				/* translators: %s: Alt-Text */
				return sprintf( __( '[Bild: %s]', 'mediabees-all-in-one' ), $alt );
			}
			return __( '[Bild ohne Alt-Text]', 'mediabees-all-in-one' );
		}
		return '';
	}

	/**
	 * Herkunft der Überschrift; null = nicht zählen (Popup, versteckt …).
	 *
	 * @param \DOMElement $node Überschrift.
	 * @return array{origin:string, template:int, hide:string}|null
	 */
	private static function context( \DOMElement $node ): ?array {
		$origin   = '';
		$template = 0;
		$hide     = '';
		$classes  = ' ' . $node->getAttribute( 'class' ) . ' ';
		if ( 'h1' === strtolower( $node->nodeName ) && preg_match( '~\s(?:entry-title|page-title|wp-block-post-title)\s~', $classes ) ) {
			$origin = 'theme';
		}
		for ( $el = $node; $el instanceof \DOMElement; $el = $el->parentNode ) {
			$tag = strtolower( $el->nodeName );
			if ( in_array( $tag, array( 'template', 'noscript', 'dialog' ), true ) || $el->hasAttribute( 'hidden' ) || 'true' === $el->getAttribute( 'aria-hidden' ) ) {
				return null;
			}
			$class = ' ' . $el->getAttribute( 'class' ) . ' ';
			foreach ( array( 'desktop' => 'd', 'tablet' => 't', 'mobile' => 'm' ) as $device => $letter ) {
				if ( false !== strpos( $class, ' elementor-hidden-' . $device . ' ' ) && false === strpos( $hide, $letter ) ) {
					$hide .= $letter;
				}
			}
			$type = $el->getAttribute( 'data-elementor-type' );
			if ( '' !== $type ) {
				if ( 'popup' === $type ) {
					return null;
				}
				if ( 0 === $template ) {
					$template = (int) $el->getAttribute( 'data-elementor-id' );
				}
				if ( '' === $origin && in_array( $type, array( 'header', 'footer' ), true ) ) {
					$origin = $type;
				}
			}
			if ( '' === $origin ) {
				if ( preg_match( '~\s(?:elementor-location-header|site-header)\s~', $class ) || ( 'header' === $tag && ( preg_match( '~^(?:masthead|site-header|header)$~', $el->getAttribute( 'id' ) ) || false !== strpos( $class, ' wp-block-template-part ' ) ) ) ) {
					$origin = 'header';
				} elseif ( preg_match( '~\s(?:elementor-location-footer|site-footer)\s~', $class ) || ( 'footer' === $tag && ( preg_match( '~^(?:colophon|site-footer|footer)$~', $el->getAttribute( 'id' ) ) || false !== strpos( $class, ' wp-block-template-part ' ) ) ) ) {
					$origin = 'footer';
				} elseif ( preg_match( '~\s(?:page-header|entry-header)\s~', $class ) && 'h1' === strtolower( $node->nodeName ) ) {
					$origin = 'theme';
				}
			}
		}
		return array(
			'origin'   => '' !== $origin ? $origin : 'content',
			'template' => $template,
			'hide'     => $hide,
		);
	}
}
