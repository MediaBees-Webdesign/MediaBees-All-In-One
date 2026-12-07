<?php
/**
 * Modul „SMTP“: eigener Absender, Versand über einen SMTP-Server, Test-E-Mail und
 * Versandprotokoll.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Smtp;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SMTP-Modul.
 */
final class Smtp_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'smtp';

	/**
	 * Option mit den Einstellungen (ohne Passwort – wird exportiert).
	 */
	public const SETTINGS_OPTION = 'mbaio_smtp_settings';

	/**
	 * Option mit dem verschlüsselten Passwort (wird nie exportiert).
	 */
	public const PASSWORD_OPTION = 'mbaio_smtp_password';

	/**
	 * Täglicher Aufräum-Job des Protokolls.
	 */
	public const CRON_HOOK = 'mbaio_smtp_daily';

	/**
	 * Konstanten in der wp-config.php (Feld => Konstante).
	 */
	public const CONSTANTS = array(
		'host'     => 'MBAIO_SMTP_HOST',
		'port'     => 'MBAIO_SMTP_PORT',
		'security' => 'MBAIO_SMTP_SECURE',
		'username' => 'MBAIO_SMTP_USER',
		'password' => 'MBAIO_SMTP_PASS',
	);

	/**
	 * Verschlüsselungsarten (Wert => Standard-Port).
	 */
	public const SECURITY_PORTS = array(
		'none' => 25,
		'ssl'  => 465,
		'tls'  => 587,
	);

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
		return __( 'SMTP', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Eigener Absender und Versand über SMTP – mit Test-E-Mail und Versandprotokoll.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-email-alt';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array( __( 'SMTP E-Mail Mail Zustellung Versand Absender From PHPMailer Test-E-Mail Protokoll Log Spam IONOS Strato All-Inkl Brevo', 'mediabees-all-in-one' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		Mail_Log::maybe_install();
		( new Mailer() )->register();

		$settings = self::settings();
		if ( $settings['log_enabled'] ) {
			add_action( 'wp_mail_succeeded', array( Mail_Log::class, 'on_success' ) );
			add_action( 'wp_mail_failed', array( Mail_Log::class, 'on_failure' ) );
		}
		add_action( self::CRON_HOOK, array( self::class, 'daily_cleanup' ) );
		add_action( 'init', array( self::class, 'schedule' ) );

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
	public static function register_global_hooks(): void {
		if ( is_multisite() ) {
			add_filter( 'wpmu_drop_tables', array( Mail_Log::class, 'drop_tables_on_site_delete' ) );
		}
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
	public function on_enable(): void {
		Mail_Log::maybe_install();
		self::schedule();
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_disable(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function on_plugin_deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		delete_option( self::SETTINGS_OPTION );
		delete_option( self::PASSWORD_OPTION );
		Mail_Log::drop();
	}

	/**
	 * Exportiert werden nur die Einstellungen – das Passwort nie.
	 */
	public static function exportable_options(): array {
		return array( self::SETTINGS_OPTION => array( self::class, 'sanitize_import' ) );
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
		$other = self::other_plugin();
		if ( null !== $other ) {
			/* translators: %s: Plugin-Name */
			return sprintf( __( 'Das Plugin „%s“ ist ebenfalls aktiv. Zwei Mail-Plugins stören sich gegenseitig – bitte nur eines verwenden.', 'mediabees-all-in-one' ), $other );
		}
		if ( '' === self::server()['host'] ) {
			return __( 'Noch kein SMTP-Server eingetragen – E-Mails werden weiter über den Server der Website verschickt.', 'mediabees-all-in-one' );
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function nav_badge(): ?array {
		if ( null !== self::other_plugin() ) {
			return array(
				'type'  => 'warning',
				'label' => __( 'Ein anderes Mail-Plugin ist aktiv', 'mediabees-all-in-one' ),
			);
		}
		if ( Mail_Log::last_failed() ) {
			return array(
				'type'  => 'warning',
				'label' => __( 'Die letzte E-Mail konnte nicht gesendet werden', 'mediabees-all-in-one' ),
			);
		}
		return null;
	}

	/**
	 * Anderes aktives Mail-Plugin oder null.
	 */
	public static function other_plugin(): ?string {
		if ( function_exists( 'wp_mail_smtp' ) || defined( 'WPMS_PLUGIN_VER' ) ) {
			return 'WP Mail SMTP';
		}
		if ( defined( 'FLUENTMAIL' ) || defined( 'FLUENTMAIL_PLUGIN_VERSION' ) ) {
			return 'FluentSMTP';
		}
		if ( class_exists( 'PostmanWpMail', false ) || defined( 'POST_SMTP_VER' ) ) {
			return 'Post SMTP';
		}
		if ( class_exists( 'EasyWPSMTP', false ) || defined( 'EasyWPSMTP_PLUGIN_VERSION' ) ) {
			return 'Easy WP SMTP';
		}
		return null;
	}

	/**
	 * Planen des täglichen Aufräumens.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Alte Protokolleinträge löschen.
	 */
	public static function daily_cleanup(): void {
		Mail_Log::maybe_install();
		Mail_Log::prune( (int) self::settings()['log_retention'] );
	}

	/**
	 * Standardeinstellungen.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		return array(
			'from_name'       => '',
			'from_email'      => '',
			'force_from'      => false,
			'host'            => '',
			'port'            => 587,
			'security'        => 'tls',
			'username'        => '',
			'skip_ssl_verify' => false,
			'debug'           => false,
			'log_enabled'     => true,
			'log_retention'   => 30,
		);
	}

	/**
	 * Aktuelle Einstellungen (ohne Passwort).
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		$value = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		return self::clean( array_merge( self::default_settings(), $value ) );
	}

	/**
	 * Server-Angaben ohne Passwort: Konstanten aus der wp-config.php haben Vorrang.
	 * Bei Multisite gelten ausschließlich Konstanten – sonst könnten Administratoren einzelner
	 * Websites E-Mails (z. B. Passwort-Links von Super-Admins) über eigene Server umleiten.
	 *
	 * @return array{host:string, port:int, security:string, username:string, locked:array<string, bool>, network:bool}
	 */
	public static function server(): array {
		$s       = self::settings();
		$network = is_multisite();
		$locked  = array();
		$config  = array(
			'host'     => $network ? '' : (string) $s['host'],
			'port'     => $network ? 587 : (int) $s['port'],
			'security' => $network ? 'tls' : (string) $s['security'],
			'username' => $network ? '' : (string) $s['username'],
		);
		foreach ( self::CONSTANTS as $field => $constant ) {
			$locked[ $field ] = $network || defined( $constant );
			if ( 'password' === $field || ! defined( $constant ) ) {
				continue;
			}
			$value = constant( $constant );
			switch ( $field ) {
				case 'port':
					$config['port'] = min( 65535, max( 1, (int) $value ) );
					break;
				case 'security':
					$value              = strtolower( (string) $value );
					$config['security'] = isset( self::SECURITY_PORTS[ $value ] ) ? $value : ( '' === $value ? 'none' : 'tls' );
					break;
				case 'host':
					$config['host'] = self::clean_host( (string) $value );
					break;
				default:
					$config[ $field ] = (string) $value;
			}
		}
		$config['locked']  = $locked;
		$config['network'] = $network;
		return $config;
	}

	/**
	 * Wirksame Server-Angaben inklusive Passwort.
	 *
	 * @return array{host:string, port:int, security:string, username:string, password:string, locked:array<string, bool>, network:bool}
	 */
	public static function config(): array {
		$config = self::server();
		if ( defined( self::CONSTANTS['password'] ) ) {
			$config['password'] = (string) constant( self::CONSTANTS['password'] );
		} elseif ( $config['network'] ) {
			$config['password'] = '';
		} else {
			$config['password'] = (string) self::stored_password();
		}
		return $config;
	}

	/**
	 * Bindung des Passworts an Server und Konto: Ein gespeichertes Passwort wird nur für den
	 * Host/Benutzer verwendet, für den es eingegeben wurde – und nicht unverschlüsselt, wenn
	 * es für eine verschlüsselte Verbindung gespeichert wurde. So kann z. B. ein Import mit
	 * anderem Host das Passwort nicht an einen fremden Server schicken.
	 *
	 * @param string $host     Host.
	 * @param string $username Benutzername.
	 * @param string $security Verschlüsselung.
	 */
	private static function binding( string $host, string $username, string $security ): string {
		return hash( 'sha256', strtolower( $host ) . '|' . strtolower( $username ) . '|' . ( 'none' === $security ? 'plain' : 'encrypted' ) );
	}

	/**
	 * Gespeichertes Passwort (entschlüsselt) – nur, wenn es zum aktuellen Server passt.
	 */
	public static function stored_password(): ?string {
		$stored = get_option( self::PASSWORD_OPTION, null );
		if ( ! is_array( $stored ) || ! isset( $stored['enc'], $stored['bind'] ) || ! is_string( $stored['enc'] ) || ! is_string( $stored['bind'] ) ) {
			return null;
		}
		$server = self::server();
		if ( ! hash_equals( $stored['bind'], self::binding( $server['host'], $server['username'], $server['security'] ) ) ) {
			return null;
		}
		return Crypto::decrypt( $stored['enc'] );
	}

	/**
	 * Zustand des Passworts für die Anzeige: constant, network, none, broken, mismatch, saved.
	 */
	public static function password_state(): string {
		if ( defined( self::CONSTANTS['password'] ) ) {
			return 'constant';
		}
		if ( is_multisite() ) {
			return 'network';
		}
		$stored = get_option( self::PASSWORD_OPTION, null );
		if ( ! is_array( $stored ) || empty( $stored['enc'] ) ) {
			return 'none';
		}
		if ( null === Crypto::decrypt( (string) $stored['enc'] ) ) {
			return 'broken';
		}
		return null === self::stored_password() ? 'mismatch' : 'saved';
	}

	/**
	 * Bereinigung beim Speichern im Formular. Ein eingegebenes Passwort wird verschlüsselt
	 * in einer eigenen Option abgelegt; leeres Feld = bisheriges Passwort behalten.
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $value ): array {
		$value = is_array( $value ) ? $value : array();

		$clean = self::clean( $value );

		if ( ! empty( $value['password_clear'] ) ) {
			delete_option( self::PASSWORD_OPTION );
		} elseif ( isset( $value['password'] ) && is_string( $value['password'] ) && '' !== $value['password'] && ! is_multisite() ) {
			$password = mb_strcut( str_replace( "\0", '', $value['password'] ), 0, 1000, 'UTF-8' );
			// Bindung an die neuen (wirksamen) Server-Angaben – Konstanten haben Vorrang.
			$host     = defined( self::CONSTANTS['host'] ) ? self::clean_host( (string) constant( self::CONSTANTS['host'] ) ) : $clean['host'];
			$username = defined( self::CONSTANTS['username'] ) ? (string) constant( self::CONSTANTS['username'] ) : $clean['username'];
			$security = defined( self::CONSTANTS['security'] ) ? ( '' === (string) constant( self::CONSTANTS['security'] ) ? 'none' : strtolower( (string) constant( self::CONSTANTS['security'] ) ) ) : $clean['security'];
			update_option(
				self::PASSWORD_OPTION,
				array(
					'enc'  => Crypto::encrypt( $password ),
					'bind' => self::binding( $host, $username, $security ),
				),
				false
			);
		}

		if ( isset( $value['host'] ) && is_string( $value['host'] ) && '' !== trim( $value['host'] ) && '' === $clean['host'] && function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::SETTINGS_OPTION, 'mbaio_smtp_host', __( 'Der SMTP-Host ist ungültig. Bitte nur den Servernamen angeben, z. B. smtp.ionos.de.', 'mediabees-all-in-one' ) );
		}
		if ( isset( $value['from_email'] ) && is_string( $value['from_email'] ) && '' !== trim( $value['from_email'] ) && '' === $clean['from_email'] && function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::SETTINGS_OPTION, 'mbaio_smtp_from', __( 'Die E-Mail-Adresse des Absenders ist ungültig.', 'mediabees-all-in-one' ) );
		}
		return $clean;
	}

	/**
	 * Bereinigung beim Import (enthält nie ein Passwort).
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, mixed>
	 */
	public static function sanitize_import( $value ): array {
		// Fehlende Felder behalten ihren bisherigen Wert.
		return self::clean( array_merge( self::settings(), is_array( $value ) ? $value : array() ) );
	}

	/**
	 * Bereinigt alle Felder außer dem Passwort.
	 *
	 * @param array<string, mixed> $value Werte.
	 * @return array<string, mixed>
	 */
	private static function clean( array $value ): array {
		$defaults = self::default_settings();
		$str      = static function ( $raw, int $max ): string {
			return is_scalar( $raw ) ? mb_substr( trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $raw ) ), 0, $max, 'UTF-8' ) : '';
		};

		$email    = isset( $value['from_email'] ) && is_string( $value['from_email'] ) ? sanitize_email( $value['from_email'] ) : '';
		$security = isset( $value['security'] ) && is_string( $value['security'] ) && isset( self::SECURITY_PORTS[ $value['security'] ] ) ? $value['security'] : $defaults['security'];
		$port     = isset( $value['port'] ) && is_numeric( $value['port'] ) ? (int) $value['port'] : $defaults['port'];
		$days     = isset( $value['log_retention'] ) && is_numeric( $value['log_retention'] ) ? (int) $value['log_retention'] : $defaults['log_retention'];

		return array(
			'from_name'       => sanitize_text_field( $str( $value['from_name'] ?? '', 100 ) ),
			'from_email'      => is_email( $email ) ? $email : '',
			'force_from'      => ! empty( $value['force_from'] ),
			'host'            => self::clean_host( $str( $value['host'] ?? '', 253 ) ),
			'port'            => ( $port >= 1 && $port <= 65535 ) ? $port : $defaults['port'],
			'security'        => $security,
			'username'        => $str( $value['username'] ?? '', 200 ),
			'skip_ssl_verify' => ! empty( $value['skip_ssl_verify'] ),
			'debug'           => ! empty( $value['debug'] ),
			'log_enabled'     => ! empty( $value['log_enabled'] ),
			'log_retention'   => min( 365, max( 1, $days ) ),
		);
	}

	/**
	 * Hostname oder IP-Adresse (ohne Protokoll/Port) oder ''.
	 *
	 * @param string $host Eingabe.
	 */
	public static function clean_host( string $host ): string {
		$host = strtolower( trim( $host ) );
		$host = (string) preg_replace( '#^[a-z]+://#', '', $host );
		$host = rtrim( $host, '/' );
		$ip = trim( $host, '[]' );
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return '[' . $ip . ']'; // PHPMailer erwartet IPv6 in eckigen Klammern.
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return $ip;
		}
		return preg_match( '/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/', $host ) ? $host : '';
	}
}
