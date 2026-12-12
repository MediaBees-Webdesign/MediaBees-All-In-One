<?php
/**
 * Kurzadresse /admin zur Anmeldung.
 *
 * Nicht angemeldete Besucher landen auf der Anmeldeseite (bei eigener Login-Adresse
 * auf dieser), Angemeldete direkt im Dashboard. Gibt es eine echte Seite „admin“,
 * bleibt diese erreichbar.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * /admin → Anmeldung.
 */
final class Admin_Shortcut {

	/**
	 * Kurzadresse (ohne Schrägstriche).
	 */
	public const PATH = 'admin';

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 0 );
	}

	/**
	 * Ruft der Besucher /admin auf (relativ zur Startseite, Groß-/Kleinschreibung egal)?
	 */
	public static function is_shortcut_request(): bool {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Wird nur verglichen.
		$path = wp_parse_url( 'http://placeholder' . ( '' !== $uri && '/' === $uri[0] ? $uri : '/' . $uri ), PHP_URL_PATH );
		$path = strtolower( rawurldecode( is_string( $path ) ? $path : '/' ) );
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home = trailingslashit( is_string( $home ) && '' !== $home ? strtolower( $home ) : '/' );
		if ( 0 !== strpos( $path, $home ) ) {
			return false;
		}
		return self::PATH === trim( substr( $path, strlen( $home ) ), '/' );
	}

	/**
	 * Weiterleiten – nur wenn es unter /admin keine echte Seite gibt.
	 */
	public function maybe_redirect(): void {
		if ( ! is_404() || ! self::is_shortcut_request() ) {
			return;
		}
		$target = is_user_logged_in() ? admin_url() : wp_login_url( admin_url() );
		nocache_headers();
		wp_safe_redirect( $target, 302, 'MB All-In-One' );
		exit;
	}
}
