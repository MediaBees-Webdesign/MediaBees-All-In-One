<?php
/**
 * E-Mail-Adressen verschleiern: E-Mail-Adressen und mailto:-Links im Seiteninhalt werden als
 * HTML-Entities ausgegeben. Besucher und Screenreader sehen die Adresse unverändert, einfache
 * Sammel-Bots finden sie nicht mehr im Quelltext.
 *
 * Kein Output-Buffer, kein JavaScript, keine Bilder. Nur Textstellen und href="mailto:…" werden
 * geändert – Skripte, Styles, Formularfelder und andere Attribute bleiben unberührt (auch Schema-Daten
 * im <head>). Telefonnummern bleiben bewusst lesbar. Mehrfaches Anwenden ändert nichts mehr.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Spam_Protection;

defined( 'ABSPATH' ) || exit;

/**
 * E-Mail-Verschleierung.
 */
final class Email_Obfuscator {

	/**
	 * E-Mail-Adresse im Text.
	 */
	private const EMAIL_RE = '/(?<![\w.%+\-@])[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,24}(?![\w\-])/';

	/**
	 * Inhalte dieser Elemente bleiben unverändert.
	 */
	private const SKIP_TAGS = array( 'script', 'style', 'textarea', 'template', 'noscript', 'svg', 'math', 'title', 'head' );

	/**
	 * Filter anmelden (nur im Frontend).
	 */
	public static function register(): void {
		$filters = array(
			'the_content'                    => 999,
			'the_excerpt'                    => 999,
			'widget_text'                    => 999,
			'widget_block_content'           => 999,
			'render_block'                   => 999,
			'comment_text'                   => 999,
			'elementor/widget/render_content' => 999,
		);
		foreach ( $filters as $hook => $priority ) {
			add_filter( $hook, array( self::class, 'filter' ), $priority );
		}
	}

	/**
	 * Soll in dieser Anfrage verschleiert werden?
	 */
	public static function active(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return false;
		}
		// Elementor-Editor und -Vorschau: Inhalte unverändert lassen.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Erkennung.
		if ( isset( $_GET['elementor-preview'] ) || ( isset( $_GET['elementor_library'] ) && isset( $_GET['preview'] ) ) ) {
			return false;
		}
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && is_object( \Elementor\Plugin::$instance->preview ) && method_exists( \Elementor\Plugin::$instance->preview, 'is_preview_mode' ) && \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			return false;
		}
		return (bool) apply_filters( 'mbaio_obfuscate_emails', true );
	}

	/**
	 * Filter-Rückruf.
	 *
	 * @param mixed $content Inhalt.
	 * @return mixed
	 */
	public static function filter( $content ) {
		if ( ! is_string( $content ) || false === strpos( $content, '@' ) || ! self::active() ) {
			return $content;
		}
		return self::obfuscate_html( $content );
	}

	/**
	 * HTML verschleiern: Textstellen und href="mailto:…".
	 *
	 * @param string $html HTML.
	 */
	public static function obfuscate_html( string $html ): string {
		if ( false === strpos( $html, '@' ) ) {
			return $html;
		}
		$parts = preg_split( '/(<!--.*?-->|<[^>]*>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $html;
		}
		$skip = null;
		$out  = '';
		foreach ( $parts as $i => $part ) {
			if ( 1 === $i % 2 ) {
				// Tag oder Kommentar.
				if ( 0 === strpos( $part, '<!--' ) ) {
					$out .= $part;
					continue;
				}
				if ( preg_match( '#^<\s*(/)?\s*([a-zA-Z][a-zA-Z0-9\-]*)#', $part, $m ) ) {
					$name = strtolower( $m[2] );
					if ( null !== $skip ) {
						if ( '/' === $m[1] && $name === $skip ) {
							$skip = null;
						}
						$out .= $part;
						continue;
					}
					if ( '/' !== $m[1] && in_array( $name, self::SKIP_TAGS, true ) && '/>' !== substr( rtrim( $part ), -2 ) ) {
						$skip = $name;
						$out .= $part;
						continue;
					}
					if ( 'a' === $name && '/' !== $m[1] ) {
						$part = self::obfuscate_mailto( $part );
					}
				}
				$out .= $part;
				continue;
			}
			$out .= null === $skip ? self::obfuscate_text( $part ) : $part;
		}
		return $out;
	}

	/**
	 * Adressen in einem Textstück.
	 *
	 * @param string $text Text (kann Entities enthalten).
	 */
	public static function obfuscate_text( string $text ): string {
		if ( false === strpos( $text, '@' ) ) {
			return $text;
		}
		return (string) preg_replace_callback( self::EMAIL_RE, static fn( $m ) => self::encode( $m[0] ), $text );
	}

	/**
	 * href="mailto:…" in einem <a>-Tag.
	 *
	 * @param string $tag Tag.
	 */
	private static function obfuscate_mailto( string $tag ): string {
		return (string) preg_replace_callback(
			'/(\shref\s*=\s*)(["\'])\s*mailto:([^"\'?]*)([^"\']*)\2/i',
			static function ( $m ) {
				if ( '' === $m[3] || false === strpos( $m[3], '@' ) ) {
					return $m[0];
				}
				return $m[1] . $m[2] . self::encode( 'mailto:' ) . self::encode( $m[3] ) . $m[4] . $m[2];
			},
			$tag
		);
	}

	/**
	 * Zeichenweise als HTML-Entities (abwechselnd dezimal und hexadezimal, immer gleich).
	 *
	 * @param string $text Klartext.
	 */
	public static function encode( string $text ): string {
		$out   = '';
		$chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		foreach ( (array) $chars as $i => $char ) {
			$code = function_exists( 'mb_ord' ) ? mb_ord( (string) $char, 'UTF-8' ) : ord( (string) $char );
			$out .= 0 === $i % 2 ? '&#' . $code . ';' : '&#x' . dechex( (int) $code ) . ';';
		}
		return $out;
	}
}
