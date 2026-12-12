<?php
/**
 * Debug-Modus und debug.log: Sind PHP-Fehler für Besucher sichtbar? Ist die debug.log öffentlich
 * abrufbar oder sehr groß? Dazu „debug.log löschen“ für das Dashboard.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Debug-Informationen.
 */
final class Debug_Info {

	public const DELETE_ACTION = 'mbaio_debuglog_delete';

	/**
	 * Ab dieser Größe gilt die debug.log als „sehr groß“ (Bytes).
	 */
	public const LARGE = 50 * 1024 * 1024;

	/**
	 * Zwischenspeicher für den Abruf-Test (1 Stunde).
	 */
	private const PUBLIC_CACHE = 'mbaio_debuglog_public';

	/**
	 * Hooks registrieren.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::DELETE_ACTION, array( self::class, 'handle_delete' ) );
	}

	/**
	 * Werden PHP-Fehler im Browser angezeigt (WP_DEBUG + WP_DEBUG_DISPLAY)?
	 */
	public static function display_on(): bool {
		$on = defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY;
		return (bool) apply_filters( 'mbaio_debug_display', $on );
	}

	/**
	 * Ist der Debug-Modus an?
	 */
	public static function debug_on(): bool {
		return defined( 'WP_DEBUG' ) && WP_DEBUG;
	}

	/**
	 * Pfad der debug.log (eigener Pfad aus WP_DEBUG_LOG oder wp-content/debug.log).
	 */
	public static function log_path(): string {
		$path = WP_CONTENT_DIR . '/debug.log';
		if ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) && '' !== WP_DEBUG_LOG && ! in_array( strtolower( WP_DEBUG_LOG ), array( 'true', 'false', '1', '0' ), true ) ) {
			$path = WP_DEBUG_LOG;
		}
		return (string) apply_filters( 'mbaio_debug_log_path', $path );
	}

	/**
	 * Größe der debug.log in Bytes (null = keine Datei).
	 */
	public static function size(): ?int {
		$path = self::log_path();
		if ( ! is_file( $path ) ) {
			return null;
		}
		clearstatcache( true, $path );
		$size = filesize( $path );
		return false === $size ? null : (int) $size;
	}

	/**
	 * Adresse der debug.log im Web (leer, wenn sie außerhalb des WordPress-Ordners liegt).
	 */
	public static function public_url(): string {
		$file = realpath( self::log_path() );
		$root = realpath( ABSPATH );
		if ( false === $file || false === $root ) {
			return '';
		}
		$root = rtrim( wp_normalize_path( $root ), '/' ) . '/';
		$file = wp_normalize_path( $file );
		if ( 0 !== strpos( $file, $root ) ) {
			return '';
		}
		$relative = substr( $file, strlen( $root ) );
		return site_url( '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) ) );
	}

	/**
	 * Lässt sich die debug.log von außen abrufen? (Ergebnis 1 Stunde zwischengespeichert.)
	 */
	public static function is_public(): bool {
		if ( null === self::size() ) {
			return false;
		}
		$url = self::public_url();
		if ( '' === $url ) {
			return false;
		}
		$cached = get_transient( self::PUBLIC_CACHE );
		if ( is_array( $cached ) && ( $cached['url'] ?? '' ) === $url ) {
			return ! empty( $cached['public'] );
		}
		$response = wp_remote_head(
			$url,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'sslverify'   => false, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout -- Abruf der eigenen Website.
			)
		);
		$public = ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response );
		set_transient(
			self::PUBLIC_CACHE,
			array(
				'url'    => $url,
				'public' => $public,
			),
			HOUR_IN_SECONDS
		);
		return $public;
	}

	/**
	 * Zwischenspeicher des Abruf-Tests leeren.
	 */
	public static function forget(): void {
		delete_transient( self::PUBLIC_CACHE );
	}

	/**
	 * Link zum Löschen der debug.log.
	 */
	public static function delete_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DELETE_ACTION ), self::DELETE_ACTION );
	}

	/**
	 * debug.log löschen (WordPress legt sie bei der nächsten Meldung neu an).
	 */
	public static function delete(): bool {
		$path = self::log_path();
		self::forget();
		if ( ! is_file( $path ) ) {
			return true;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Datei im eigenen Ordner.
		return @unlink( $path ) || ( false !== @file_put_contents( $path, '' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Admin-Aktion „debug.log löschen“.
	 */
	public static function handle_delete(): void {
		if ( ! current_user_can( Admin_Dashboard::CAPABILITY ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung für diese Seite.', 'mediabees-all-in-one' ), 403 );
		}
		check_admin_referer( self::DELETE_ACTION );
		$ok = self::delete();
		delete_transient( 'mbaio_ov_problems' );
		wp_safe_redirect( add_query_arg( 'mbaio_debuglog', $ok ? 'deleted' : 'failed', Admin_Dashboard::url() ) );
		exit;
	}

	/**
	 * Größe lesbar.
	 *
	 * @param int $bytes Bytes.
	 */
	public static function human( int $bytes ): string {
		return (string) size_format( $bytes, $bytes >= MB_IN_BYTES ? 1 : 0 );
	}
}
