<?php
/**
 * Modul „Sicherheit“: Funktionen zur Härtung von WordPress, einzeln schaltbar.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Security;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sicherheits-Modul.
 */
final class Security_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'security';

	/**
	 * Option mit den Einstellungen.
	 */
	public const SETTINGS_OPTION = 'mbaio_security_settings';

	/**
	 * Funktionen (Schlüssel => Klasse). Feste Liste, nichts wird dynamisch geladen.
	 */
	private const FEATURES = array(
		'disable_xmlrpc' => Disable_Xmlrpc::class,
		'hide_version'   => Hide_Version::class,
		'disable_feeds'  => Disable_Feeds::class,
		'disable_embeds' => Disable_Embeds::class,
		'admin_shortcut' => Admin_Shortcut::class,
		'hide_usernames' => Hide_Usernames::class,
	);

	/**
	 * Zahlen des Login-Schutzes (min, max, Standard).
	 */
	public const GUARD_LIMITS = array(
		'login_attempts'   => array( 3, 20, 5 ),
		'login_window'     => array( 5, 1440, 15 ),
		'login_lockout'    => array( 5, 1440, 30 ),
		'login_long_after' => array( 2, 10, 3 ),
		'login_long_hours' => array( 1, 168, 24 ),
	);

	/**
	 * Security-Header (Schalter).
	 */
	public const HEADER_KEYS = array( 'hdr_nosniff', 'hdr_referrer', 'hdr_frame', 'hdr_permissions', 'hdr_csp', 'hdr_hsts', 'hsts_subdomains', 'hdr_powered_by' );

	/**
	 * Höchstzahl der Einträge in der Freigabeliste.
	 */
	public const MAX_ALLOWLIST = 50;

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
		return __( 'Sicherheit', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Härtet WordPress: Login-Schutz gegen Passwort-Angriffe, Security-Header, eigene Login-Adresse, Version verstecken, XML‑RPC, Feeds und Einbettungen abschalten.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-shield';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array(
			__( 'Sicherheit Härtung Schutz Angriffe XML-RPC xmlrpc.php Pingback Brute-Force', 'mediabees-all-in-one' ),
			__( 'Login Anmeldung wp-login.php wp-admin /admin Kurzadresse Adresse ändern verstecken Login-URL', 'mediabees-all-in-one' ),
			__( 'Version verstecken Generator Meta-Tag ver=', 'mediabees-all-in-one' ),
			__( 'Benutzernamen verbergen Autorenarchiv author Benutzer-Enumeration REST wp-json users Sitemap', 'mediabees-all-in-one' ),
			__( 'Feeds RSS Atom RDF abschalten Einbettungen oEmbed embed wp-embed deaktivieren', 'mediabees-all-in-one' ),
			__( 'Login-Schutz Fehlversuche Sperre sperren gesperrt IP Limit Login Attempts Brute Force Passwort falsch Protokoll Freigabeliste Whitelist', 'mediabees-all-in-one' ),
			__( 'Security-Header Sicherheits-Header HSTS HTTPS X-Frame-Options Clickjacking nosniff Referrer-Policy Permissions-Policy Content-Security-Policy CSP X-Powered-By securityheaders nginx htaccess Apache LiteSpeed Cache WP Fastest Cache', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		$settings = self::settings();
		foreach ( self::FEATURES as $key => $class ) {
			if ( ! empty( $settings[ $key ] ) ) {
				( new $class() )->register();
			}
		}
		if ( $settings['custom_login'] && '' !== $settings['login_slug'] ) {
			( new Login_Slug( $settings['login_slug'] ) )->register();
		}
		if ( $settings['login_guard'] ) {
			( new Login_Guard( $settings ) )->register();
		}
		if ( Security_Headers::any( $settings ) ) {
			( new Security_Headers( $settings ) )->register();
		}
		// .htaccess-Block mit den Einstellungen abgleichen (Speichern, Import, Selbstheilung).
		add_action( 'add_option_' . self::SETTINGS_OPTION, array( self::class, 'sync_htaccess_added' ), 10, 2 );
		add_action( 'update_option_' . self::SETTINGS_OPTION, array( self::class, 'sync_htaccess_updated' ), 10, 2 );
		if ( is_admin() ) {
			add_action(
				'admin_init',
				static function (): void {
					if ( current_user_can( 'manage_options' ) && ! wp_doing_ajax() ) {
						Htaccess_Headers::maybe_heal();
					}
				},
				20
			);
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
		Htaccess_Headers::remove();
		delete_option( Htaccess_Headers::NOTICE_OPTION );
		delete_option( self::SETTINGS_OPTION );
		Login_Guard::drop();
	}

	/**
	 * Plugin wird deaktiviert: Header-Block aus der .htaccess nehmen (beim nächsten
	 * Aufruf im Backend wird er nach einer erneuten Aktivierung wieder ergänzt).
	 */
	public static function on_plugin_deactivate(): void {
		Htaccess_Headers::remove();
	}

	/**
	 * Modul ausgeschaltet: Header-Block entfernen.
	 */
	public function on_disable(): void {
		Htaccess_Headers::remove();
	}

	/**
	 * Option neu angelegt.
	 *
	 * @param string $option Name.
	 * @param mixed  $value  Wert.
	 */
	public static function sync_htaccess_added( $option, $value ): void {
		self::sync_htaccess_updated( null, $value );
	}

	/**
	 * Option geändert: .htaccess-Block anpassen. Klappt das Schreiben nicht, wird der
	 * Schalter wieder ausgeschaltet (die Meldung erscheint auf der Einstellungsseite).
	 *
	 * @param mixed $old   Alter Wert.
	 * @param mixed $value Neuer Wert.
	 */
	public static function sync_htaccess_updated( $old, $value ): void {
		static $running = false;
		if ( $running ) {
			return;
		}
		$settings = self::normalize( is_array( $value ) ? array_merge( self::default_settings(), $value ) : array() );
		$result   = Htaccess_Headers::sync( $settings );
		if ( true !== $result && ! empty( $settings['hdr_htaccess'] ) && is_array( $value ) ) {
			$running               = true;
			$value['hdr_htaccess'] = false;
			update_option( self::SETTINGS_OPTION, $value );
			$running = false;
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public static function register_global_hooks(): void {
		if ( is_multisite() ) {
			add_filter( 'wpmu_drop_tables', array( Login_Guard::class, 'drop_tables_on_site_delete' ) );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_enable(): void {
		Login_Guard::maybe_install();
		$settings = self::settings();
		if ( ! empty( $settings['hdr_htaccess'] ) ) {
			Htaccess_Headers::sync( $settings );
		}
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
		$settings = self::settings();
		if ( $settings['custom_login'] && Login_Slug::disabled_by_constant() ) {
			return __( 'Die eigene Login-Adresse ist per wp-config.php (MBAIO_DISABLE_LOGIN_SLUG) abgeschaltet. Entferne die Zeile wieder, wenn du dich anmelden konntest.', 'mediabees-all-in-one' );
		}
		if ( $settings['login_guard'] && Login_Guard::disabled_by_constant() ) {
			return __( 'Der Login-Schutz ist per wp-config.php (MBAIO_DISABLE_LOGIN_GUARD) abgeschaltet. Entferne die Zeile wieder, wenn du dich anmelden konntest.', 'mediabees-all-in-one' );
		}
		if ( ! empty( $settings['disable_xmlrpc'] ) && Disable_Xmlrpc::needs_xmlrpc() ) {
			return __( 'Jetpack ist aktiv und braucht XML-RPC für die Verbindung zu WordPress.com. Mit abgeschaltetem XML-RPC funktioniert Jetpack nicht.', 'mediabees-all-in-one' );
		}
		return null;
	}

	/**
	 * Standardeinstellungen (sobald das Modul eingeschaltet wird).
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		return array(
			'disable_xmlrpc' => true,
			'hide_version'   => true,
			'disable_feeds'  => false,
			'disable_embeds' => false,
			'admin_shortcut' => false,
			'hide_usernames' => false,
			'custom_login'   => false,
			'login_slug'     => '',
			'login_guard'    => true,
			'login_allowlist' => array(),
			'hsts_max_age'   => Security_Headers::HSTS_AGES[0],
			'hdr_htaccess'   => false,
		) + array_fill_keys( self::HEADER_KEYS, false ) + array_map(
			static function ( array $limit ): int {
				return $limit[2];
			},
			self::GUARD_LIMITS
		);
	}

	/**
	 * Aktuelle Einstellungen.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		$value = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		return self::normalize( array_merge( self::default_settings(), $value ) );
	}

	/**
	 * Gespeicherte Werte in Form bringen (ohne Prüfung gegen Datenbank, ohne Meldungen).
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, mixed>
	 */
	private static function normalize( $value ): array {
		$value  = is_array( $value ) ? $value : array();
		$result = array();
		foreach ( array_keys( self::FEATURES ) as $key ) {
			$result[ $key ] = ! empty( $value[ $key ] );
		}
		$slug                   = Login_Slug::clean( $value['login_slug'] ?? '' );
		$result['login_slug']   = $slug;
		$result['custom_login'] = ! empty( $value['custom_login'] ) && '' !== $slug;

		$result['login_guard'] = ! empty( $value['login_guard'] );
		foreach ( self::GUARD_LIMITS as $key => $limit ) {
			$raw            = $value[ $key ] ?? null;
			$result[ $key ] = is_numeric( $raw ) ? (int) min( $limit[1], max( $limit[0], (int) round( (float) $raw ) ) ) : $limit[2];
		}
		$result['login_allowlist'] = self::clean_allowlist( $value['login_allowlist'] ?? array() )[0];

		foreach ( self::HEADER_KEYS as $key ) {
			$result[ $key ] = ! empty( $value[ $key ] );
		}
		$age                    = isset( $value['hsts_max_age'] ) && is_numeric( $value['hsts_max_age'] ) ? (int) $value['hsts_max_age'] : 0;
		$result['hsts_max_age'] = in_array( $age, Security_Headers::HSTS_AGES, true ) ? $age : Security_Headers::HSTS_AGES[0];
		$result['hdr_htaccess'] = ! empty( $value['hdr_htaccess'] );
		return $result;
	}

	/**
	 * Freigabeliste bereinigen: eine IP-Adresse oder ein Netz (CIDR) pro Zeile.
	 *
	 * @param mixed $raw Text (eine Zeile je Eintrag) oder Liste.
	 * @return array{0:string[], 1:string[]} Gültige und ungültige Einträge.
	 */
	public static function clean_allowlist( $raw ): array {
		$lines = is_array( $raw ) ? $raw : preg_split( '/[\r\n,]+/', is_string( $raw ) ? $raw : '' );
		$valid = array();
		$bad   = array();
		foreach ( (array) $lines as $line ) {
			if ( ! is_scalar( $line ) ) {
				continue;
			}
			$shown = trim( sanitize_text_field( (string) $line ) );
			$line  = trim( (string) preg_replace( '/[^0-9a-fA-F:.\/]/', '', $shown ) );
			if ( '' === $shown ) {
				continue;
			}
			if ( \MediaBees\AIO\Client_Ip::valid_range( $line ) ) {
				if ( ! in_array( strtolower( $line ), $valid, true ) && count( $valid ) < self::MAX_ALLOWLIST ) {
					$valid[] = strtolower( $line );
				}
			} else {
				$bad[] = mb_substr( $shown, 0, 50 );
			}
		}
		return array( $valid, $bad );
	}

	/**
	 * Bereinigt und prüft die Einstellungen (Speichern und Import). Ist die neue
	 * Login-Adresse ungültig, bleibt die bisherige erhalten und es erscheint eine Meldung.
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $value ): array {
		$value  = is_array( $value ) ? $value : array();
		$result = self::normalize( $value );
		$wanted = ! empty( $value['custom_login'] );

		$bad = self::clean_allowlist( $value['login_allowlist'] ?? array() )[1];
		if ( $bad ) {
			/* translators: %s: ungültige Einträge */
			self::add_error( sprintf( __( 'Diese Einträge der Freigabeliste sind keine gültigen IP-Adressen und wurden entfernt: %s', 'mediabees-all-in-one' ), implode( ', ', $bad ) ) );
		}

		if ( ! $wanted && '' === $result['login_slug'] ) {
			return $result;
		}

		$error = '' === $result['login_slug']
			? __( 'Bitte gib eine Login-Adresse ein, bevor du die Funktion einschaltest.', 'mediabees-all-in-one' )
			: Login_Slug::validate( $result['login_slug'] );

		if ( null === $error ) {
			$result['custom_login'] = $wanted;
			return $result;
		}

		// Ungültig: bisherigen Zustand behalten.
		$previous               = self::settings();
		$result['login_slug']   = $previous['login_slug'];
		$result['custom_login'] = $previous['custom_login'];
		self::add_error( $error );
		return $result;
	}

	/**
	 * Fehlermeldung einmal pro Request anzeigen.
	 *
	 * @param string $message Text.
	 */
	private static function add_error( string $message ): void {
		static $done = array();
		if ( isset( $done[ $message ] ) || ! function_exists( 'add_settings_error' ) ) {
			return;
		}
		$done[ $message ] = true;
		add_settings_error( self::SETTINGS_OPTION, 'mbaio_security_' . md5( $message ), esc_html( $message ), 'error' );
	}
}
