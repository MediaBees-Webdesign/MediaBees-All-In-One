<?php
/**
 * Benutzernamen verbergen.
 *
 * WordPress verrät Benutzernamen an mehreren Stellen öffentlich – ein halber Schritt für
 * Passwort-Angriffe. Gedacht für Websites ohne Autorenseiten:
 *  - Autorenarchive (/author/name/ und ?author=1) liefern „Seite nicht gefunden“ (404),
 *    ohne vorher auf die Adresse mit dem Namen weiterzuleiten; Autoren-Links zeigen auf die Startseite.
 *  - Die Benutzerliste der REST-Schnittstelle (/wp-json/wp/v2/users) ist für nicht angemeldete
 *    Besucher gesperrt. Angemeldete (z. B. im Block-Editor) nutzen sie weiter.
 *  - Die Benutzer-Sitemap von WordPress (wp-sitemap-users-1.xml) entfällt.
 *  - Einbettungen (oEmbed) nennen statt des Autors den Namen der Website.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Security;

use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Benutzernamen verbergen.
 */
final class Hide_Usernames {

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( self::class, 'author_404' ), 1 );
		add_filter( 'author_link', array( self::class, 'author_link' ), 99 );
		add_filter( 'rest_pre_dispatch', array( self::class, 'rest' ), 10, 3 );
		add_filter( 'wp_sitemaps_add_provider', array( self::class, 'sitemap' ), 10, 2 );
		add_filter( 'oembed_response_data', array( self::class, 'oembed' ), 99 );
	}

	/**
	 * Autorenarchive: 404 statt Seite (und keine Weiterleitung auf /author/name/).
	 */
	public static function author_404(): void {
		if ( is_admin() || ! is_author() ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		remove_action( 'template_redirect', 'redirect_canonical' );
	}

	/**
	 * Autoren-Links zeigen auf die Startseite.
	 *
	 * @param string $link Link.
	 */
	public static function author_link( $link ): string {
		return home_url( '/' );
	}

	/**
	 * REST: Benutzer-Endpunkte für nicht angemeldete Besucher sperren.
	 *
	 * @param mixed           $result  Bisheriges Ergebnis.
	 * @param mixed           $server  Server.
	 * @param WP_REST_Request $request Anfrage.
	 * @return mixed
	 */
	public static function rest( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof WP_REST_Request || is_user_logged_in() ) {
			return $result;
		}
		// WordPress löst REST-Adressen ohne Rücksicht auf Groß- und Kleinschreibung auf (/wp/v2/USERS).
		if ( preg_match( '#^/+wp/v2/users(/|$)#i', (string) $request->get_route() ) ) {
			return new WP_Error( 'rest_user_cannot_view', __( 'Die Benutzerliste ist nicht öffentlich.', 'mediabees-all-in-one' ), array( 'status' => 401 ) );
		}
		return $result;
	}

	/**
	 * Benutzer-Sitemap entfernen.
	 *
	 * @param mixed  $provider Anbieter.
	 * @param string $name     Name.
	 * @return mixed
	 */
	public static function sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * oEmbed: Autor durch Website ersetzen.
	 *
	 * @param mixed $data Daten.
	 * @return mixed
	 */
	public static function oembed( $data ) {
		if ( is_array( $data ) && isset( $data['author_name'] ) ) {
			$data['author_name'] = (string) get_bloginfo( 'name' );
			$data['author_url']  = home_url( '/' );
		}
		return $data;
	}
}
