<?php
/**
 * SVG-Bereinigung nach dem Positivlisten-Prinzip: Erhalten bleiben nur bekannte SVG-Elemente
 * und -Attribute. Skripte, Event-Handler (onclick …), externe Verweise, eingebettetes HTML
 * (foreignObject), Entitäten und Verarbeitungsanweisungen werden entfernt.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Media_Folders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SVG-Bereinigung.
 */
final class Svg_Sanitizer {

	/**
	 * Höchstgröße einer SVG-Datei (Bytes).
	 */
	public const MAX_BYTES = 2097152;

	/**
	 * Erlaubte Elemente (Kleinschreibung).
	 */
	private const ELEMENTS = array(
		'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'switch',
		'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
		'text', 'tspan', 'textpath',
		'lineargradient', 'radialgradient', 'stop', 'pattern', 'clippath', 'mask', 'marker', 'image', 'style',
		'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite', 'feconvolvematrix',
		'fediffuselighting', 'fedisplacementmap', 'fedistantlight', 'fedropshadow', 'feflood',
		'fefunca', 'fefuncb', 'fefuncg', 'fefuncr', 'fegaussianblur', 'femerge', 'femergenode',
		'femorphology', 'feoffset', 'fepointlight', 'fespecularlighting', 'fespotlight', 'fetile', 'feturbulence',
	);

	/**
	 * Erlaubte Attribute (Kleinschreibung, ohne Namensraum außer xlink:href/xml:space).
	 */
	private const ATTRIBUTES = array(
		'id', 'class', 'style', 'lang', 'xml:space', 'xml:lang', 'xmlns', 'xmlns:xlink', 'version', 'role',
		'x', 'y', 'x1', 'x2', 'y1', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'fr', 'dx', 'dy',
		'width', 'height', 'viewbox', 'preserveaspectratio', 'transform', 'd', 'points', 'pathlength',
		'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-linecap',
		'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'opacity',
		'color', 'display', 'visibility', 'overflow', 'clip', 'clip-path', 'clip-rule', 'clippathunits',
		'mask', 'maskunits', 'maskcontentunits', 'filter', 'filterunits', 'primitiveunits',
		'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform', 'spreadmethod',
		'patternunits', 'patterncontentunits', 'patterntransform',
		'marker-start', 'marker-mid', 'marker-end', 'markerwidth', 'markerheight', 'markerunits', 'refx', 'refy', 'orient',
		'font-family', 'font-size', 'font-weight', 'font-style', 'font-variant', 'font-stretch',
		'text-anchor', 'dominant-baseline', 'alignment-baseline', 'baseline-shift', 'letter-spacing',
		'word-spacing', 'text-decoration', 'writing-mode', 'direction', 'unicode-bidi', 'textlength', 'lengthadjust',
		'startoffset', 'method', 'spacing', 'rotate',
		'href', 'xlink:href', 'xlink:title',
		'in', 'in2', 'result', 'stddeviation', 'values', 'type', 'mode', 'operator', 'k1', 'k2', 'k3', 'k4',
		'scale', 'xchannelselector', 'ychannelselector', 'basefrequency', 'numoctaves', 'seed', 'stitchtiles',
		'flood-color', 'flood-opacity', 'lighting-color', 'surfacescale', 'diffuseconstant', 'specularconstant',
		'specularexponent', 'kernelmatrix', 'kernelunitlength', 'order', 'divisor', 'bias', 'targetx', 'targety',
		'edgemode', 'preservealpha', 'azimuth', 'elevation', 'pointsatx', 'pointsaty', 'pointsatz',
		'limitingconeangle', 'tablevalues', 'slope', 'intercept', 'amplitude', 'exponent', 'radius',
		'shape-rendering', 'image-rendering', 'color-interpolation', 'color-interpolation-filters',
		'color-rendering', 'paint-order', 'vector-effect', 'mix-blend-mode', 'isolation', 'focusable',
		'requiredfeatures', 'systemlanguage',
	);

	/**
	 * Bereinigt den SVG-Code. Gibt null zurück, wenn die Datei kein gültiges SVG ist oder
	 * gefährliche Konstrukte enthält, die sich nicht sicher entfernen lassen.
	 *
	 * @param string $svg SVG-Code.
	 */
	public static function sanitize( string $svg ): ?string {
		if ( '' === trim( $svg ) || strlen( $svg ) > self::MAX_BYTES ) {
			return null;
		}
		// Komprimierte SVGs (svgz) werden nicht angenommen.
		if ( 0 === strncmp( $svg, "\x1f\x8b", 2 ) ) {
			return null;
		}
		// Keine DOCTYPE-Angaben und Entitäten (XXE, „Billion Laughs“).
		if ( preg_match( '/<!DOCTYPE|<!ENTITY/i', $svg ) ) {
			return null;
		}
		if ( ! class_exists( '\DOMDocument' ) ) {
			return null;
		}

		$dom                     = new \DOMDocument();
		$dom->preserveWhiteSpace = true;
		$prev                    = libxml_use_internal_errors( true );
		$ok                      = $dom->loadXML( $svg, LIBXML_NONET | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( ! $ok || null !== $dom->doctype || ! $dom->documentElement || 'svg' !== strtolower( $dom->documentElement->localName ) ) {
			return null;
		}
		$root_ns = (string) $dom->documentElement->namespaceURI;
		if ( '' !== $root_ns && 'http://www.w3.org/2000/svg' !== $root_ns ) {
			return null;
		}
		// Zu tief verschachtelt (Schutz vor Speicher-/Rechenlast).
		if ( self::depth( $dom->documentElement ) > 64 ) {
			return null;
		}

		self::clean_node( $dom->documentElement );

		$root = $dom->documentElement;
		if ( ! $root->hasAttribute( 'xmlns' ) ) {
			$root->setAttribute( 'xmlns', 'http://www.w3.org/2000/svg' );
		}
		$out = $dom->saveXML( $root );
		return is_string( $out ) && '' !== $out ? '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $out . "\n" : null;
	}

	/**
	 * Element und Kinder bereinigen.
	 *
	 * @param \DOMElement $el Element.
	 */
	private static function clean_node( \DOMElement $el ): void {
		// Attribute.
		$remove = array();
		foreach ( iterator_to_array( $el->attributes ) as $attr ) {
			/** @var \DOMAttr $attr */
			$name  = strtolower( $attr->nodeName );
			$value = (string) $attr->value;
			if ( ! self::attribute_allowed( $name, $value, strtolower( $el->localName ) ) ) {
				$remove[] = $attr;
			} elseif ( 'style' === $name ) {
				$clean = self::clean_css( $value );
				if ( '' === $clean ) {
					$remove[] = $attr;
				} else {
					$attr->value = $clean;
				}
			}
		}
		foreach ( $remove as $attr ) {
			$el->removeAttributeNode( $attr );
		}

		// Kinder.
		foreach ( iterator_to_array( $el->childNodes ) as $child ) {
			if ( $child instanceof \DOMElement ) {
				$local = strtolower( $child->localName );
				// Nur Elemente im SVG-Namensraum (oder ohne) zulassen.
				$ns = (string) $child->namespaceURI;
				if ( in_array( $local, self::ELEMENTS, true ) && ( '' === $ns || 'http://www.w3.org/2000/svg' === $ns ) ) {
					if ( 'style' === $local ) {
						$css = self::clean_css( (string) $child->textContent );
						while ( $child->firstChild ) {
							$child->removeChild( $child->firstChild );
						}
						if ( '' === $css ) {
							$el->removeChild( $child );
						} else {
							$child->appendChild( $child->ownerDocument->createTextNode( $css ) );
							foreach ( iterator_to_array( $child->attributes ) as $attr ) {
								if ( ! in_array( strtolower( $attr->nodeName ), array( 'type', 'id' ), true ) ) {
									$child->removeAttributeNode( $attr );
								}
							}
						}
						continue;
					}
					self::clean_node( $child );
				} elseif ( 'a' === $local && ( '' === $ns || 'http://www.w3.org/2000/svg' === $ns ) ) {
					// Links entfernen, Inhalt behalten.
					self::clean_node( $child );
					while ( $child->firstChild ) {
						$el->insertBefore( $child->firstChild, $child );
					}
					$el->removeChild( $child );
				} else {
					$el->removeChild( $child );
				}
			} elseif ( $child instanceof \DOMText || $child instanceof \DOMCdataSection ) {
				if ( $child instanceof \DOMCdataSection ) {
					$el->replaceChild( $el->ownerDocument->createTextNode( $child->data ), $child );
				}
			} else {
				// Kommentare, Verarbeitungsanweisungen, Entitäts-Verweise.
				$el->removeChild( $child );
			}
		}
	}

	/**
	 * Ist das Attribut mit diesem Wert erlaubt?
	 *
	 * @param string $name    Attributname (klein).
	 * @param string $value   Wert.
	 * @param string $element Element (klein).
	 */
	private static function attribute_allowed( string $name, string $value, string $element ): bool {
		if ( 0 === strpos( $name, 'on' ) ) {
			return false;
		}
		$is_data = 0 === strpos( $name, 'data-' ) || 0 === strpos( $name, 'aria-' );
		if ( ! $is_data && ! in_array( $name, self::ATTRIBUTES, true ) ) {
			return false;
		}
		$flat = strtolower( (string) preg_replace( '/[\s\x00-\x1f]+/', '', html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		if ( false !== strpos( $flat, 'javascript:' ) || false !== strpos( $flat, 'vbscript:' ) || false !== strpos( $flat, 'expression(' ) ) {
			return false;
		}
		if ( 'href' === $name || 'xlink:href' === $name ) {
			// Nur interne Verweise (#id) – bei <image> zusätzlich eingebettete Rasterbilder.
			if ( 0 === strpos( $flat, '#' ) ) {
				return true;
			}
			return 'image' === $element && 1 === preg_match( '#^data:image/(png|jpe?g|gif|webp);base64,#', $flat );
		}
		// url(...) nur mit internem Verweis.
		if ( false !== strpos( $flat, 'url(' ) && preg_match_all( '/url\(([^)]*)\)/', $flat, $m ) ) {
			foreach ( $m[1] as $target ) {
				if ( 0 !== strpos( trim( $target, '\'"' ), '#' ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Verschachtelungstiefe (iterativ, ohne Rekursion).
	 *
	 * @param \DOMElement $root Wurzel.
	 */
	private static function depth( \DOMElement $root ): int {
		$max   = 0;
		$stack = array( array( $root, 1 ) );
		while ( $stack ) {
			[ $node, $level ] = array_pop( $stack );
			$max = max( $max, $level );
			if ( $level > 64 ) {
				return $level;
			}
			foreach ( $node->childNodes as $child ) {
				if ( $child instanceof \DOMElement ) {
					$stack[] = array( $child, $level + 1 );
				}
			}
		}
		return $max;
	}

	/**
	 * CSS streng bereinigen: Regeln werden zerlegt und nur harmlose Selektoren und
	 * Deklarationen neu zusammengesetzt. Keine @-Regeln, keine Escape-Zeichen, keine
	 * externen Adressen, nur bekannte Funktionen (rgb(), url(#id) …).
	 *
	 * @param string $css CSS.
	 */
	private static function clean_css( string $css ): string {
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		// Escape-Zeichen und spitze Klammern: nicht sicher prüfbar – alles verwerfen.
		if ( false !== strpos( $css, '\\' ) || false !== strpos( $css, '<' ) || false !== strpos( $css, '>' ) && false !== stripos( $css, 'script' ) ) {
			return '';
		}
		// @-Regeln (Importe, Schriften, Media-Queries) samt Inhalt entfernen.
		$css = (string) preg_replace( '/@[a-z-]+[^{;]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/i', '', $css );
		$css = (string) preg_replace( '/@[a-z-]+[^;{]*;?/i', '', $css );

		if ( false === strpos( $css, '{' ) ) {
			// Style-Attribut: nur Deklarationen.
			return self::clean_declarations( $css );
		}
		$out = array();
		if ( preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER ) ) {
			foreach ( $rules as $rule ) {
				$selector = trim( $rule[1] );
				if ( '' === $selector || ! self::selector_allowed( $selector ) ) {
					continue;
				}
				$decls = self::clean_declarations( $rule[2] );
				if ( '' !== $decls ) {
					$out[] = $selector . '{' . $decls . '}';
				}
			}
		}
		return implode( ' ', $out );
	}

	/**
	 * Selektor erlaubt? Nur SVG-Elemente, Klassen und IDs – kein body/html/* o. Ä., damit ein
	 * direkt in die Seite eingebettetes SVG (z. B. Elementor-Icons) nicht die Seite verändert.
	 *
	 * @param string $selector Selektor (ggf. mehrere, durch Komma getrennt).
	 */
	private static function selector_allowed( string $selector ): bool {
		if ( ! preg_match( '/^[a-zA-Z0-9_\-.#,\s>+~:()\[\]="\']+$/', $selector ) ) {
			return false;
		}
		// Attribut-Selektoren und Pseudo-Klassen entfernen, dann jeden Teil prüfen.
		$plain = (string) preg_replace( '/\[[^\]]*\]|::?[a-zA-Z-]+(\([^)]*\))?/', '', $selector );
		foreach ( preg_split( '/[\s,>+~]+/', trim( $plain ) ) as $compound ) {
			if ( '' === $compound ) {
				continue;
			}
			$element = strtolower( (string) preg_replace( '/[.#].*$/', '', $compound ) );
			if ( '' !== $element && ! in_array( $element, self::ELEMENTS, true ) ) {
				return false;
			}
			if ( '' === $element && ! preg_match( '/^([.#][a-zA-Z0-9_-]+)+$/', $compound ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Einzelne CSS-Deklarationen prüfen.
	 *
	 * @param string $decls z. B. „fill:#fff;stroke:red“.
	 */
	private static function clean_declarations( string $decls ): string {
		$allowed_functions = array( 'rgb', 'rgba', 'hsl', 'hsla', 'url', 'translate', 'translatex', 'translatey', 'rotate', 'scale', 'scalex', 'scaley', 'matrix', 'skewx', 'skewy', 'calc' );
		$out               = array();
		foreach ( explode( ';', $decls ) as $decl ) {
			$parts = explode( ':', $decl, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$prop  = strtolower( trim( $parts[0] ) );
			$value = trim( $parts[1] );
			if ( ! preg_match( '/^-?[a-z][a-z-]*$/', $prop ) || '' === $value || in_array( $prop, array( 'behavior', '-moz-binding', 'content', 'cursor' ), true ) ) {
				continue;
			}
			$flat = strtolower( (string) preg_replace( '/\s+/', '', $value ) );
			if ( false !== strpos( $flat, 'javascript:' ) || false !== strpos( $flat, 'expression' ) || false !== strpos( $flat, 'image-set' ) ) {
				continue;
			}
			$ok = true;
			if ( preg_match_all( '/([a-z-]+)\(/', $flat, $fn ) ) {
				foreach ( $fn[1] as $name ) {
					if ( ! in_array( $name, $allowed_functions, true ) ) {
						$ok = false;
					}
				}
			}
			if ( $ok && preg_match_all( '/url\(([^)]*)\)/', $flat, $urls ) ) {
				foreach ( $urls[1] as $target ) {
					if ( 0 !== strpos( trim( $target, '\'"' ), '#' ) ) {
						$ok = false;
					}
				}
			}
			if ( $ok ) {
				$out[] = $prop . ':' . $value;
			}
		}
		return implode( ';', $out );
	}

	/**
	 * Breite und Höhe aus width/height oder viewBox.
	 *
	 * @param string $svg SVG-Code.
	 * @return array{0:int, 1:int}
	 */
	public static function dimensions( string $svg ): array {
		$w = 0;
		$h = 0;
		if ( preg_match( '/<svg\b[^>]*>/is', $svg, $tag ) ) {
			if ( preg_match( '/\swidth\s*=\s*["\']\s*([\d.]+)\s*(px)?\s*["\']/i', $tag[0], $m ) ) {
				$w = (int) round( (float) $m[1] );
			}
			if ( preg_match( '/\sheight\s*=\s*["\']\s*([\d.]+)\s*(px)?\s*["\']/i', $tag[0], $m ) ) {
				$h = (int) round( (float) $m[1] );
			}
			if ( ( ! $w || ! $h ) && preg_match( '/\sviewBox\s*=\s*["\']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*["\']/i', $tag[0], $m ) ) {
				$vw = (float) $m[1];
				$vh = (float) $m[2];
				if ( $vw > 0 && $vh > 0 ) {
					if ( $w && ! $h ) {
						$h = (int) round( $w * $vh / $vw );
					} elseif ( $h && ! $w ) {
						$w = (int) round( $h * $vw / $vh );
					} else {
						$w = (int) round( $vw );
						$h = (int) round( $vh );
					}
				}
			}
		}
		return array( max( 0, $w ), max( 0, $h ) );
	}
}
