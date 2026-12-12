<?php
/**
 * Modul „Stammdateien“: Dateien im Stammverzeichnis der Domain (zum Start: robots.txt),
 * virtuell von WordPress ausgeliefert – es wird keine Datei auf den Server geschrieben.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Root_Files;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stammdateien-Modul.
 */
final class Root_Files_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'root-files';

	/**
	 * Option mit den Einstellungen.
	 */
	public const SETTINGS_OPTION = 'mbaio_root_files_settings';

	/**
	 * Maximale Größe der robots.txt (Google wertet bis 500 KiB aus; mehr braucht niemand).
	 */
	public const MAX_BYTES = 65536;

	/**
	 * Bekannte Anweisungen der robots.txt (klein geschrieben).
	 */
	private const DIRECTIVES = array( 'user-agent', 'disallow', 'allow', 'sitemap', 'crawl-delay', 'host', 'clean-param', 'content-signal' );

	/**
	 * {@inheritDoc}
	 */
	public static function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return __( 'Stammdateien', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'robots.txt direkt im Backend bearbeiten – ohne FTP und ohne Dateien auf dem Server.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-media-text';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array( __( 'robots.txt Stammverzeichnis Root Datei Crawler Suchmaschinen Disallow Sitemap Dateimanager', 'mediabees-all-in-one' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		add_filter( 'robots_txt', array( self::class, 'filter_robots' ), PHP_INT_MAX - 10, 2 );
		if ( is_admin() ) {
			$this->register_admin_page();
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_admin_page(): void {
		( new Settings_Page() )->register();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function install_defaults(): void {
		add_option( self::SETTINGS_OPTION, self::default_settings() );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		delete_option( self::SETTINGS_OPTION );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function exportable_options(): array {
		return array( self::SETTINGS_OPTION => array( self::class, 'sanitize_settings' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings_url(): ?string {
		return Admin_Dashboard::page_url( Settings_Page::SLUG );
	}

	/**
	 * {@inheritDoc}
	 */
	public function status_notice(): ?string {
		$s = self::settings();
		if ( ( $s['robots_enabled'] || $s['ai_enabled'] ) && null !== self::physical_robots() ) {
			return __( 'Auf dem Server liegt eine echte robots.txt – sie wird statt der hier gepflegten ausgeliefert.', 'mediabees-all-in-one' );
		}
		return null;
	}

	/**
	 * Standardeinstellungen.
	 *
	 * @return array{robots_enabled:bool, robots_content:string}
	 */
	public static function default_settings(): array {
		return array(
			'robots_enabled' => false,
			'robots_content' => '',
			'ai_enabled'     => false,
			'ai_preset'      => 'recommended',
		);
	}

	/**
	 * Aktuelle Einstellungen.
	 *
	 * @return array{robots_enabled:bool, robots_content:string, ai_enabled:bool, ai_preset:string}
	 */
	public static function settings(): array {
		$value = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		return self::sanitize_settings( array_merge( self::default_settings(), $value ) );
	}

	/**
	 * Bereinigt die Einstellungen.
	 *
	 * @param mixed $value Rohwert.
	 * @return array{robots_enabled:bool, robots_content:string, ai_enabled:bool, ai_preset:string}
	 */
	public static function sanitize_settings( $value ): array {
		$value  = is_array( $value ) ? $value : array();
		$preset = isset( $value['ai_preset'] ) && is_string( $value['ai_preset'] ) ? $value['ai_preset'] : 'recommended';
		return array(
			'robots_enabled' => ! empty( $value['robots_enabled'] ),
			'robots_content' => self::clean_text( $value['robots_content'] ?? '' ),
			'ai_enabled'     => ! empty( $value['ai_enabled'] ),
			'ai_preset'      => in_array( $preset, Ai_Rules::PRESETS, true ) ? $preset : 'recommended',
		);
	}

	/**
	 * Reiner Text: einheitliche Zeilenumbrüche, keine Steuerzeichen, gültiges UTF-8, Größenlimit.
	 *
	 * @param mixed $raw Eingabe.
	 */
	public static function clean_text( $raw ): string {
		$text = is_scalar( $raw ) ? (string) $raw : '';
		$text = wp_check_invalid_utf8( $text, true );
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = (string) preg_replace( '/[\x00-\x08\x0B-\x1F\x7F]/', '', $text );
		if ( strlen( $text ) > self::MAX_BYTES ) {
			$text = mb_strcut( $text, 0, self::MAX_BYTES, 'UTF-8' );
		}
		$text = rtrim( $text );
		return '' === $text ? '' : $text . "\n";
	}

	/**
	 * Eigene robots.txt statt der von WordPress erzeugten ausgeben.
	 *
	 * @param string $output Ausgabe von WordPress (bzw. anderer Plugins).
	 * @param bool   $public Website für Suchmaschinen sichtbar?
	 */
	public static function filter_robots( $output, $public = true ): string {
		$s    = self::settings();
		$text = (string) $output;
		if ( $s['robots_enabled'] && '' !== trim( $s['robots_content'] ) ) {
			if ( ! headers_sent() ) {
				header( 'X-Content-Type-Options: nosniff' );
			}
			$text = $s['robots_content'];
		}
		if ( $s['ai_enabled'] ) {
			$text = Ai_Rules::apply( $text, $s['ai_preset'] );
		}
		return $text;
	}

	/**
	 * Die robots.txt, wie sie ausgeliefert wird (echte Datei oder von WordPress erzeugt inkl. aller Filter).
	 *
	 * @return array{content:string, physical:bool}
	 */
	public static function delivered_robots(): array {
		$physical = self::physical_robots();
		if ( null !== $physical ) {
			return array(
				'content'  => $physical,
				'physical' => true,
			);
		}
		// So baut WordPress die virtuelle robots.txt (do_robots() ohne Ausgabe).
		$public  = (string) get_option( 'blog_public', '1' );
		$content = "User-agent: *\n";
		if ( '0' === $public ) {
			$content .= "Disallow: /\n";
		} else {
			$path     = (string) wp_parse_url( site_url(), PHP_URL_PATH );
			$content .= "Disallow: $path/wp-admin/\nAllow: $path/wp-admin/admin-ajax.php\n";
		}
		return array(
			'content'  => (string) apply_filters( 'robots_txt', $content, $public ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress-Filter.
			'physical' => false,
		);
	}

	/**
	 * Vorlage für die robots.txt.
	 */
	public static function template(): string {
		$admin   = (string) wp_parse_url( admin_url(), PHP_URL_PATH );
		$ajax    = (string) wp_parse_url( admin_url( 'admin-ajax.php' ), PHP_URL_PATH );
		$sitemap = function_exists( 'get_sitemap_url' ) ? get_sitemap_url( 'index' ) : false;

		$lines = array(
			'User-agent: *',
			'Disallow: ' . $admin,
			'Allow: ' . $ajax,
		);
		if ( is_string( $sitemap ) && '' !== $sitemap ) {
			$lines[] = '';
			$lines[] = 'Sitemap: ' . $sitemap;
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Inhalt einer echten robots.txt im Stammverzeichnis oder null.
	 */
	public static function physical_robots(): ?string {
		$file = self::root_path() . 'robots.txt';
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			return null;
		}
		$content = file_get_contents( $file, false, null, 0, self::MAX_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Nur Lesen einer lokalen Datei.
		return false === $content ? '' : $content;
	}

	/**
	 * Stammverzeichnis der Website (wo die Domain hinzeigt).
	 */
	public static function root_path(): string {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return trailingslashit( (string) get_home_path() );
	}

	/**
	 * Prüft die robots.txt und liefert Hinweise (Zeilennummer => Text).
	 *
	 * @param string $content Inhalt.
	 * @return array<int, array{line:int, text:string, level:string}>
	 */
	public static function check( string $content ): array {
		$notes      = array();
		$has_agent  = false;
		$agent_all  = false;
		$group_open = false;
		foreach ( explode( "\n", $content ) as $index => $line ) {
			$nr   = $index + 1;
			$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line ) {
				continue;
			}
			if ( ! preg_match( '/^([A-Za-z-]+)\s*:\s*(.*)$/', $line, $m ) ) {
				$notes[] = array(
					'line'  => $nr,
					/* translators: %s: Zeile */
					'text'  => sprintf( __( 'Unverständliche Zeile „%s“ – erwartet wird „Anweisung: Wert“.', 'mediabees-all-in-one' ), mb_substr( $line, 0, 60 ) ),
					'level' => 'warning',
				);
				continue;
			}
			$key   = strtolower( $m[1] );
			$value = trim( $m[2] );
			if ( ! in_array( $key, self::DIRECTIVES, true ) ) {
				$notes[] = array(
					'line'  => $nr,
					/* translators: %s: Anweisung */
					'text'  => sprintf( __( 'Unbekannte Anweisung „%s“ – wird von Suchmaschinen vermutlich ignoriert.', 'mediabees-all-in-one' ), $m[1] ),
					'level' => 'info',
				);
				continue;
			}
			if ( 'user-agent' === $key ) {
				$has_agent  = true;
				$group_open = true;
				$agent_all  = '*' === $value;
				continue;
			}
			if ( in_array( $key, array( 'disallow', 'allow' ), true ) && ! $group_open ) {
				$notes[] = array(
					'line'  => $nr,
					'text'  => __( 'Regel ohne vorheriges „User-agent:“ – sie gilt für niemanden.', 'mediabees-all-in-one' ),
					'level' => 'warning',
				);
			}
			if ( 'disallow' === $key && '/' === $value && $agent_all ) {
				$notes[] = array(
					'line'  => $nr,
					'text'  => __( '„Disallow: /“ für alle Crawler sperrt die komplette Website für Suchmaschinen.', 'mediabees-all-in-one' ),
					'level' => 'danger',
				);
			}
			if ( 'sitemap' === $key && ! preg_match( '#^https?://#i', $value ) ) {
				$notes[] = array(
					'line'  => $nr,
					'text'  => __( 'Die Sitemap muss als vollständige Adresse angegeben werden (https://…).', 'mediabees-all-in-one' ),
					'level' => 'warning',
				);
			}
		}
		if ( '' !== trim( $content ) && ! $has_agent ) {
			array_unshift(
				$notes,
				array(
					'line'  => 0,
					'text'  => __( 'Es fehlt eine Zeile „User-agent:“ – ohne sie gelten Allow/Disallow für keinen Crawler.', 'mediabees-all-in-one' ),
					'level' => 'warning',
				)
			);
		}
		return $notes;
	}
}
