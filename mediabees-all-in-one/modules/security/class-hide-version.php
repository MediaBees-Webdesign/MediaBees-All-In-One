<?php
/**
 * WordPress-Version verstecken.
 *
 * Angreifer suchen gezielt nach Websites mit bestimmten Versionen. WordPress verrät
 * die Version im Seitenkopf („generator“), in Feeds und als „?ver=…“ an Skripten und
 * Stylesheets. Statt der Version hängt hier ein Kürzel an, das sich bei jedem Update
 * ändert – so laden Browser nach Updates trotzdem die neuen Dateien.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Version verstecken.
 */
final class Hide_Version {

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		remove_action( 'wp_head', 'wp_generator' );
		// Deckt Seitenkopf, RSS/Atom-Feeds und OPML ab.
		add_filter( 'the_generator', '__return_empty_string', 999 );
		add_filter( 'get_the_generator_html', '__return_empty_string', 999 );
		add_filter( 'get_the_generator_xhtml', '__return_empty_string', 999 );

		// Die Anmeldeseite fasst Core-Dateien sonst zu load-styles.php?…&ver=<Version> zusammen.
		add_action( 'login_init', array( $this, 'disable_concatenation' ) );

		if ( ! is_admin() ) {
			add_filter( 'style_loader_src', array( $this, 'replace_version' ), 999 );
			add_filter( 'script_loader_src', array( $this, 'replace_version' ), 999 );
			add_filter( 'script_module_loader_src', array( $this, 'replace_version' ), 999 );
		}
	}

	/**
	 * Zusammenfassen der Core-Skripte auf der Anmeldeseite abschalten, damit jede Datei
	 * einzeln (mit verstecktem ver=) geladen wird.
	 */
	public function disable_concatenation(): void {
		$GLOBALS['concatenate_scripts'] = false; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Gewollt, nur auf der Anmeldeseite.
	}

	/**
	 * Aktuelle WordPress-Version.
	 */
	private static function wp_version(): string {
		return (string) get_bloginfo( 'version' );
	}

	/**
	 * Kürzel statt Version (ändert sich mit jedem Update, verrät die Version aber nicht).
	 */
	public static function token(): string {
		return substr( wp_hash( 'mbaio-ver-' . self::wp_version(), 'nonce' ), 0, 8 );
	}

	/**
	 * „ver=<WordPress-Version>“ in Skript- und Stylesheet-Adressen ersetzen.
	 * Versionen von Plugins und Themes bleiben unverändert.
	 *
	 * @param string $src Adresse.
	 * @return string
	 */
	public function replace_version( $src ) {
		if ( ! is_string( $src ) || false === strpos( $src, 'ver=' ) ) {
			return $src;
		}
		$query = wp_parse_url( $src, PHP_URL_QUERY );
		if ( ! is_string( $query ) ) {
			return $src;
		}
		parse_str( $query, $args );
		if ( ! isset( $args['ver'] ) || ! is_string( $args['ver'] ) || $args['ver'] !== self::wp_version() ) {
			return $src;
		}
		return add_query_arg( 'ver', self::token(), $src );
	}
}
