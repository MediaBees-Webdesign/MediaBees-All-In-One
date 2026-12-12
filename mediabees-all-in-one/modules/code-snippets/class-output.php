<?php
/**
 * Code Snippets: Ausgabe auf der Website.
 *
 * Kopfbereich: wp_head (früh). Anfang des Body: wp_body_open – ruft ein Theme das nicht auf,
 * erscheinen diese Snippets ersatzweise am Ende. Ende des Body: wp_footer (spät).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Code_Snippets;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ausgabe.
 */
final class Output {

	/**
	 * Wurden die Snippets für den Body-Anfang schon ausgegeben?
	 *
	 * @var bool
	 */
	private static bool $body_done = false;

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'head' ), 1 );
		add_action( 'wp_body_open', array( $this, 'body_open' ), 1 );
		add_action( 'wp_footer', array( $this, 'footer' ), 100 );
	}

	/**
	 * Kopfbereich.
	 */
	public function head(): void {
		self::print_location( 'head' );
	}

	/**
	 * Anfang des Body.
	 */
	public function body_open(): void {
		if ( self::$body_done ) {
			return;
		}
		self::$body_done = true;
		self::print_location( 'body_open' );
	}

	/**
	 * Ende des Body (und Ersatz für den Body-Anfang).
	 */
	public function footer(): void {
		if ( ! self::$body_done ) {
			self::$body_done = true;
			self::print_location( 'body_open' );
		}
		self::print_location( 'footer' );
	}

	/**
	 * Werden auf dieser Anfrage Snippets ausgegeben?
	 */
	private static function enabled(): bool {
		if ( is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		// Nicht im Elementor-Editor (Vorschau): keine Tracking-Aufrufe und keine Störungen beim Bearbeiten.
		if ( isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Erkennung.
			return false;
		}
		/**
		 * Snippets auf einzelnen Seiten unterdrücken.
		 *
		 * @param bool $enabled Snippets ausgeben?
		 */
		return (bool) apply_filters( 'mbaio_snippets_enabled', true );
	}

	/**
	 * Passt der Geltungsbereich zur aktuellen Seite?
	 *
	 * @param array<string, mixed> $s Snippet.
	 */
	public static function matches( array $s ): bool {
		switch ( $s['scope'] ) {
			case 'front':
				return is_front_page();
			case 'include':
			case 'exclude':
				$object = get_queried_object();
				$hit    = $object instanceof WP_Post && in_array( (int) $object->ID, $s['posts'], true );
				return 'include' === $s['scope'] ? $hit : ! $hit;
			default:
				return true;
		}
	}

	/**
	 * Code eines Snippets für die Ausgabe (JavaScript/CSS bei Bedarf eingepackt).
	 *
	 * @param array<string, mixed> $s Snippet.
	 */
	public static function render( array $s ): string {
		$code = trim( (string) $s['code'] );
		if ( 'js' === $s['type'] && ! preg_match( '/^<\s*script\b/i', $code ) ) {
			return "<script>\n" . $code . "\n</script>";
		}
		if ( 'css' === $s['type'] && ! preg_match( '/^<\s*style\b/i', $code ) ) {
			return "<style>\n" . $code . "\n</style>";
		}
		return $code;
	}

	/**
	 * Alle passenden Snippets einer Position ausgeben.
	 *
	 * @param string $location Position.
	 */
	private static function print_location( string $location ): void {
		if ( ! self::enabled() ) {
			return;
		}
		foreach ( Store::active_for( $location ) as $snippet ) {
			if ( self::matches( $snippet ) ) {
				// Bewusst ungefiltert: Snippets können nur Administratoren mit „unfiltered_html“ anlegen.
				echo self::render( $snippet ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
	}
}
