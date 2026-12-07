<?php
/**
 * Security-Header zusätzlich über die .htaccess setzen (Apache/LiteSpeed).
 *
 * Cache-Plugins wie WP Fastest Cache liefern Seiten direkt über den Webserver aus, ohne
 * PHP – dann fehlen die per PHP gesetzten Header. Ein markierter Block in der .htaccess
 * lässt den Webserver sie bei jeder Antwort setzen. „Header set“ ersetzt gleichnamige
 * Header aus PHP, es entstehen also keine doppelten Header.
 *
 * Sicherheit: Vor jeder Änderung wird der alte Inhalt gemerkt. Antwortet die Startseite
 * danach mit einem Serverfehler (5xx), wird der alte Stand sofort wiederhergestellt.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * .htaccess-Block für die Security-Header.
 */
final class Htaccess_Headers {

	/**
	 * Markierung des Blocks (BEGIN/END).
	 */
	public const MARKER = 'MB All-In-One Sicherheits-Header';

	/**
	 * Letzte Meldung nach einem Schreibversuch (für die Einstellungsseite).
	 */
	public const NOTICE_OPTION = 'mbaio_sec_htaccess_notice';

	/**
	 * Zuletzt geprüft (Selbstheilung höchstens alle 12 Stunden).
	 */
	private const HEAL_TRANSIENT = 'mbaio_sec_htaccess_heal';

	/**
	 * Pfad der .htaccess im Hauptordner von WordPress.
	 */
	public static function path(): string {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return get_home_path() . '.htaccess';
	}

	/**
	 * Läuft die Website auf Apache oder LiteSpeed (die .htaccess auswerten)?
	 */
	public static function server_reads_htaccess(): bool {
		/**
		 * Filter: Liest der Server die .htaccess? (null = selbst erkennen; für Tests).
		 *
		 * @param bool|null $reads Vorgabe.
		 */
		$forced = apply_filters( 'mbaio_htaccess_server', null );
		if ( is_bool( $forced ) ) {
			return $forced;
		}
		global $is_apache;
		if ( ! empty( $is_apache ) ) {
			return true;
		}
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
		return false !== strpos( $software, 'apache' ) || false !== strpos( $software, 'litespeed' );
	}

	/**
	 * Kann der Block geschrieben werden? Liefert null oder den Grund, warum nicht.
	 */
	public static function unavailable_reason(): ?string {
		if ( is_multisite() ) {
			return __( 'In einem Multisite-Netzwerk teilen sich alle Websites eine .htaccess – dort bitte den Block unten vom Hoster eintragen lassen.', 'mediabees-all-in-one' );
		}
		if ( ! self::server_reads_htaccess() ) {
			return __( 'Der Server liest keine .htaccess (vermutlich nginx). Bitte den nginx-Block unten beim Hoster eintragen lassen.', 'mediabees-all-in-one' );
		}
		$path = self::path();
		if ( file_exists( $path ) ? ! wp_is_writable( $path ) : ! wp_is_writable( dirname( $path ) ) ) {
			return __( 'Die .htaccess ist nicht beschreibbar. Bitte die Dateirechte prüfen oder den Block unten von Hand eintragen.', 'mediabees-all-in-one' );
		}
		return null;
	}

	/**
	 * Zeilen des Blocks (ohne BEGIN/END).
	 *
	 * @param array<string, mixed> $settings Einstellungen des Moduls.
	 * @return string[]
	 */
	public static function lines( array $settings ): array {
		$ssl     = 0 === strpos( home_url(), 'https://' ) || is_ssl();
		$headers = Security_Headers::build( $settings, $ssl );
		$lines   = array(
			'# Damit die Header auch bei Seiten aus dem Cache ankommen (ohne PHP).',
			'# Wird von MB All-In-One verwaltet – Änderungen bitte im Modul „Sicherheit“.',
			'<IfModule mod_headers.c>',
		);
		foreach ( $headers as $name => $value ) {
			// Werte stammen aus festen Bausteinen; Anführungszeichen und Zeilenumbrüche trotzdem ausschließen.
			$value   = str_replace( array( '"', "\r", "\n" ), '', $value );
			$lines[] = "\tHeader set " . $name . ' "' . $value . '"';
		}
		if ( ! empty( $settings['hdr_powered_by'] ) ) {
			$lines[] = "\tHeader unset X-Powered-By";
			$lines[] = "\tHeader always unset X-Powered-By";
		}
		$lines[] = '</IfModule>';
		return $lines;
	}

	/**
	 * Inhalt der .htaccess (leer, wenn es sie nicht gibt).
	 */
	private static function read(): string {
		$path = self::path();
		if ( ! is_readable( $path ) ) {
			return '';
		}
		$content = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei.
		return false === $content ? '' : $content;
	}

	/**
	 * Steht der Block in der .htaccess? Liefert die Zeilen dazwischen oder null.
	 *
	 * @return string[]|null
	 */
	public static function current_lines(): ?array {
		$content = self::read();
		$pattern = '/^# BEGIN ' . preg_quote( self::MARKER, '/' ) . '\R(.*?)^# END ' . preg_quote( self::MARKER, '/' ) . '\R?/ms';
		if ( ! preg_match( $pattern, $content, $m ) ) {
			return null;
		}
		return array_values( array_filter( array_map( 'rtrim', preg_split( '/\R/', $m[1] ) ), static fn( $l ) => '' !== $l ) );
	}

	/**
	 * Ist der Block aktuell (passt zu den Einstellungen)?
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 */
	public static function is_current( array $settings ): bool {
		return self::current_lines() === array_map( 'rtrim', self::lines( $settings ) );
	}

	/**
	 * Datei schreiben (mit Sperre).
	 *
	 * @param string $content Neuer Inhalt.
	 */
	private static function put( string $content ): bool {
		return false !== file_put_contents( self::path(), $content, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- .htaccess wie insert_with_markers().
	}

	/**
	 * Block an den Anfang der .htaccess schreiben (bzw. ersetzen).
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 * @return true|string True oder Fehlermeldung.
	 */
	public static function write( array $settings ) {
		$reason = self::unavailable_reason();
		if ( null !== $reason ) {
			return $reason;
		}
		if ( self::is_current( $settings ) ) {
			return true;
		}
		$before  = self::read();
		$without = self::strip( $before );
		$block   = '# BEGIN ' . self::MARKER . "\n" . implode( "\n", self::lines( $settings ) ) . "\n# END " . self::MARKER . "\n";
		$new     = $block . ( '' !== trim( $without ) ? "\n" . ltrim( $without, "\r\n" ) : '' );
		if ( ! self::put( $new ) ) {
			return __( 'Die .htaccess konnte nicht geschrieben werden.', 'mediabees-all-in-one' );
		}
		if ( ! self::site_works() ) {
			self::put( $before );
			return __( 'Nach dem Eintragen meldete der Server einen Fehler. Der alte Stand der .htaccess wurde sofort wiederhergestellt. Bitte den Block beim Hoster eintragen lassen.', 'mediabees-all-in-one' );
		}
		return true;
	}

	/**
	 * Block entfernen (Ausschalten, Modul aus, Deaktivierung, Deinstallation).
	 */
	public static function remove(): bool {
		if ( is_multisite() ) {
			return false;
		}
		$path = self::path();
		if ( ! file_exists( $path ) || ! wp_is_writable( $path ) ) {
			return false;
		}
		$before = self::read();
		$after  = self::strip( $before );
		if ( $after === $before ) {
			return true;
		}
		return self::put( $after );
	}

	/**
	 * Inhalt ohne unseren Block.
	 *
	 * @param string $content Inhalt.
	 */
	private static function strip( string $content ): string {
		$pattern = '/^# BEGIN ' . preg_quote( self::MARKER, '/' ) . '\R.*?^# END ' . preg_quote( self::MARKER, '/' ) . '\R?(\R)?/ms';
		return (string) preg_replace( $pattern, '', $content );
	}

	/**
	 * Antwortet die Startseite noch ohne Serverfehler? Ist der Abruf vom Server aus nicht
	 * möglich (manche Hoster sperren das), gilt das nicht als Fehler.
	 */
	private static function site_works(): bool {
		/**
		 * Filter für Tests: Ergebnis des Selbsttests vorgeben (true/false) oder null.
		 *
		 * @param bool|null $result Vorgabe.
		 */
		$forced = apply_filters( 'mbaio_htaccess_selftest', null );
		if ( is_bool( $forced ) ) {
			return $forced;
		}
		$response = wp_remote_get(
			add_query_arg( 'mbaio-htaccess-test', (string) time(), home_url( '/' ) ),
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
				'sslverify'   => false,
			)
		);
		if ( is_wp_error( $response ) ) {
			return true;
		}
		return (int) wp_remote_retrieve_response_code( $response ) < 500;
	}

	/**
	 * Zustand mit den Einstellungen abgleichen und Meldung für die Einstellungsseite merken.
	 *
	 * @param array<string, mixed> $settings Einstellungen.
	 * @return true|string True oder Fehlermeldung.
	 */
	public static function sync( array $settings ) {
		$wanted = ! empty( $settings['hdr_htaccess'] ) && Security_Headers::any( $settings );
		if ( ! $wanted ) {
			self::remove();
			delete_option( self::NOTICE_OPTION );
			return true;
		}
		$result = self::write( $settings );
		if ( true === $result ) {
			delete_option( self::NOTICE_OPTION );
		} else {
			update_option( self::NOTICE_OPTION, $result, false );
		}
		delete_transient( self::HEAL_TRANSIENT );
		return $result;
	}

	/**
	 * Selbstheilung im Backend (höchstens alle 12 Stunden): Hat ein anderes Plugin oder ein
	 * Update die .htaccess neu geschrieben, wird der Block wieder ergänzt.
	 */
	public static function maybe_heal(): void {
		if ( get_transient( self::HEAL_TRANSIENT ) ) {
			return;
		}
		set_transient( self::HEAL_TRANSIENT, 1, 12 * HOUR_IN_SECONDS );
		$settings = Security_Module::settings();
		$wanted   = ! empty( $settings['hdr_htaccess'] ) && Security_Headers::any( $settings );
		if ( $wanted ? ! self::is_current( $settings ) : null !== self::current_lines() ) {
			self::sync( $settings );
		}
	}

	/**
	 * Aktives Cache-Plugin (Name) oder null.
	 */
	public static function cache_plugin(): ?string {
		$known = array(
			'WP Fastest Cache'       => static fn() => class_exists( 'WpFastestCache' ) || defined( 'WPFC_WP_CONTENT_DIR' ),
			'WP Rocket'              => static fn() => defined( 'WP_ROCKET_VERSION' ),
			'LiteSpeed Cache'        => static fn() => defined( 'LSCWP_V' ),
			'W3 Total Cache'         => static fn() => defined( 'W3TC' ),
			'WP Super Cache'         => static fn() => defined( 'WPCACHEHOME' ) && function_exists( 'wp_cache_phase2' ),
			'Cache Enabler'          => static fn() => defined( 'CACHE_ENABLER_VERSION' ) || class_exists( 'Cache_Enabler' ),
			'SiteGround Optimizer'   => static fn() => defined( '\SiteGround_Optimizer\VERSION' ) || class_exists( 'SiteGround_Optimizer\Loader\Loader' ),
			'Breeze'                 => static fn() => defined( 'BREEZE_VERSION' ),
			'Hummingbird'            => static fn() => defined( 'WPHB_VERSION' ),
			'Comet Cache'            => static fn() => class_exists( 'WebSharks\CometCache\Classes\Plugin' ) || defined( 'COMET_CACHE_PLUGIN_FILE' ),
		);
		foreach ( $known as $name => $test ) {
			if ( $test() ) {
				return $name;
			}
		}
		return null;
	}
}
