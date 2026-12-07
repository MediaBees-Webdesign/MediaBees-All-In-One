<?php
/**
 * XML-RPC vollständig abschalten.
 *
 * XML-RPC (xmlrpc.php) ist eine alte Schnittstelle, die heute kaum gebraucht wird, aber
 * häufig für Passwort-Angriffe (viele Logins in einer Anfrage) und Pingback-Missbrauch
 * genutzt wird. Die REST-API, der Block-Editor und Elementor sind davon nicht betroffen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * XML-RPC aus.
 */
final class Disable_Xmlrpc {

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		// Anfragen an xmlrpc.php sofort beenden (noch bevor Methoden ausgeführt werden).
		add_action( 'init', array( $this, 'block_request' ), 0 );

		// Zusätzlich alle Methoden und die Anmeldung über XML-RPC abschalten.
		add_filter( 'xmlrpc_enabled', '__return_false', 999 );
		add_filter( 'xmlrpc_methods', '__return_empty_array', 999 );

		// Hinweise auf XML-RPC aus dem Quelltext und den HTTP-Headern entfernen.
		add_filter( 'wp_headers', array( $this, 'remove_pingback_header' ), 999 );
		add_action( 'init', array( $this, 'remove_head_links' ) );
		add_filter( 'bloginfo_url', array( $this, 'remove_pingback_url' ), 10, 2 );
	}

	/**
	 * Braucht ein aktives Plugin XML-RPC (z. B. Jetpack)?
	 */
	public static function needs_xmlrpc(): bool {
		return defined( 'JETPACK__VERSION' ) || class_exists( 'Jetpack', false );
	}

	/**
	 * Anfrage an xmlrpc.php mit 403 beenden.
	 */
	public function block_request(): void {
		if ( ! defined( 'XMLRPC_REQUEST' ) || ! XMLRPC_REQUEST ) {
			return;
		}
		status_header( 403 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		echo 'XML-RPC ist auf dieser Website deaktiviert.';
		exit;
	}

	/**
	 * X-Pingback-Header entfernen.
	 *
	 * @param array<string, string> $headers Header.
	 * @return array<string, string>
	 */
	public function remove_pingback_header( $headers ) {
		if ( is_array( $headers ) ) {
			unset( $headers['X-Pingback'] );
		}
		return $headers;
	}

	/**
	 * RSD-Link (Really Simple Discovery) aus dem Seitenkopf entfernen.
	 */
	public function remove_head_links(): void {
		remove_action( 'wp_head', 'rsd_link' );
	}

	/**
	 * Pingback-Adresse (z. B. im Theme-Kopf) leeren.
	 *
	 * @param string $output Wert.
	 * @param string $show   Angefragte Information.
	 * @return string
	 */
	public function remove_pingback_url( $output, $show ) {
		return 'pingback_url' === $show ? '' : $output;
	}
}
