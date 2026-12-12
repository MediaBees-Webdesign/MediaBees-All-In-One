<?php
/**
 * Frontend: Weiterleitungen ausführen und 404-Aufrufe protokollieren.
 *
 * Ablauf pro Seitenaufruf:
 * 1. Früh (template_redirect, Priorität 1): passende Weiterleitung? → 301/302 bzw. 410.
 * 2. Spät (Priorität 99), nur bei „nicht gefunden“: protokollieren; WordPress zeigt die 404-Seite.
 *    Spät, damit WordPress zuvor selbst passende Adressen erraten kann.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Frontend-Logik.
 */
final class Handler {

	/**
	 * Einstellungen.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings;

	/**
	 * Konstruktor.
	 *
	 * @param array<string, mixed> $settings Einstellungen des Moduls.
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 1 );
		if ( ! empty( $this->settings['log_404'] ) ) {
			add_action( 'template_redirect', array( $this, 'handle_404' ), 99 );
		}
	}

	/**
	 * Normale Seitenaufrufe im Frontend (keine Vorschau, kein Admin, keine API)?
	 */
	private static function is_regular_request(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return false;
		}
		// Elementor-Editor, Vorschau und Customizer nie umleiten.
		if ( is_preview() || is_customize_preview() || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Lesen.
			return false;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		return in_array( $method, array( 'GET', 'HEAD' ), true );
	}

	/**
	 * Gespeicherte Weiterleitung ausführen.
	 */
	public function maybe_redirect(): void {
		if ( 0 === Store::count() || ! self::is_regular_request() ) {
			return;
		}

		$request = Path::current_request();
		$rule    = null;
		$exact   = false;

		if ( '' !== $request['query'] ) {
			$rule  = Store::find_by_key( Path::key( $request['full'] ) );
			$exact = null !== $rule;
		}
		if ( null === $rule ) {
			$rule = Store::find_by_key( Path::key( $request['path'] ) );
		}
		if ( null === $rule ) {
			return;
		}

		$type = (int) $rule['type'];

		if ( 410 === $type ) {
			Store::record_hit( (int) $rule['id'] );
			$this->send_gone();
			return;
		}

		$url = Path::target_url( (string) $rule['target'] );
		if ( '' === $url ) {
			return;
		}

		// Parameter (z. B. utm_source) an das Ziel weitergeben, wenn die Regel keine eigenen hat.
		if ( ! $exact && '' !== $request['query'] && false === strpos( $url, '?' ) ) {
			$raw = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Wird von wp_redirect() bereinigt.
			$pos = strpos( $raw, '?' );
			if ( false !== $pos ) {
				$fragment = strpos( $url, '#' );
				$query    = (string) preg_replace( '/#.*$/s', '', substr( $raw, $pos ) );
				$url      = false === $fragment ? $url . $query : substr( $url, 0, $fragment ) . $query . substr( $url, $fragment );
			}
		}

		// Schutz vor Schleifen: niemals auf die gerade aufgerufene Adresse umleiten.
		$target_key = Path::internal_target_key( (string) $rule['target'] );
		if ( '' !== $target_key && ( Path::key( $request['path'] ) === $target_key || Path::key( $request['full'] ) === $target_key ) ) {
			return;
		}

		Store::record_hit( (int) $rule['id'] );

		if ( 302 === $type ) {
			nocache_headers();
		}

		// Ziele wurden beim Speichern geprüft (nur http/https), externe Ziele sind gewollt.
		wp_redirect( $url, $type, 'MediaBees All In One' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Vom Administrator festgelegtes Ziel.
		exit;
	}

	/**
	 * 410 „endgültig gelöscht“: Die 404-Vorlage des Themes wird mit Status 410 ausgegeben.
	 */
	private function send_gone(): void {
		global $wp_query;
		if ( $wp_query instanceof \WP_Query ) {
			$wp_query->set_404();
		}
		status_header( 410 );
		nocache_headers();
		// Nicht zusätzlich im 404-Protokoll erfassen.
		remove_action( 'template_redirect', array( $this, 'handle_404' ), 99 );
		// WordPress soll keine „ähnliche“ Seite erraten und nicht auf eine umbenannte
		// Adresse (alter Titelform/Slug) weiterleiten – 410 ist ausdrücklich gewollt.
		remove_action( 'template_redirect', 'redirect_canonical' );
		remove_action( 'template_redirect', 'wp_old_slug_redirect' );
	}

	/**
	 * Nicht gefundene Seite protokollieren. WordPress zeigt danach die normale 404-Seite –
	 * eine pauschale Umleitung auf die Startseite gibt es bewusst nicht (Google wertet sie als
	 * „Soft 404“).
	 */
	public function handle_404(): void {
		if ( ! is_404() || is_feed() || ! self::is_regular_request() ) {
			return;
		}

		if ( ! empty( $this->settings['log_404'] ) ) {
			$request  = Path::current_request( true );
			$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Wird in Log::clean_referrer() bereinigt.
			if ( '' !== $request['valid'] ) {
				Log::record( $request['valid'], $referrer );
			}
		}
	}
}
