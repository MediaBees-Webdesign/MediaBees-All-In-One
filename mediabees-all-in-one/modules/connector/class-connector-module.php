<?php
/**
 * Modul „Connector“: verbindet die Website mit dem MediaBees Cockpit.
 *
 * Übernimmt die Funktionen des Einzel-Plugins „MediaBees Connector“ (1.9.1): automatische
 * Registrierung, stündlicher Heartbeat, täglicher Bericht (Zustand, Updates, SEO, Backups),
 * REST-Endpunkte für das Cockpit (Live-Status, SEO-Tools, Search Console, Backup-Policy)
 * und Erkennung geklonter Installationen. Nicht übernommen: das Mail-Relay
 * (E-Mails laufen über das Modul „SMTP“).
 *
 * Optionen, Cron-Hooks und REST-Routen heißen wie im Einzel-Plugin – so bleibt eine
 * bestehende Verbindung beim Umstieg erhalten.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Connector;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connector-Modul.
 */
final class Connector_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'connector';

	/**
	 * Connector-Version, die ans Cockpit gemeldet wird (Funktionsstand des Einzel-Plugins).
	 */
	public const VERSION = '1.13.2';

	/**
	 * Cron: stündlicher Heartbeat (gleicher Name wie im Einzel-Plugin).
	 */
	public const CRON_HEARTBEAT = 'mbc_heartbeat';

	/**
	 * Cron: täglicher Bericht.
	 */
	public const CRON_DAILY = 'mbc_daily_report';

	/**
	 * Wurde das Einzel-Plugin in diesem Aufruf abgeschaltet?
	 *
	 * @var bool
	 */
	private static bool $standalone_stopped = false;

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
		return __( 'Connector', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Verbindet die Website mit dem MediaBees Cockpit: Heartbeat, Zustand, Updates, SEO und Backups.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-admin-links';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array( __( 'Connector Cockpit MediaBees Verbindung Heartbeat Monitoring Wartung Health Updates Backups WPvivid Search Console GSC REST API Token Diagnose', 'mediabees-all-in-one' ) );
	}

	/**
	 * Läuft das Einzel-Plugin noch (in diesem Aufruf geladen)?
	 */
	public static function standalone_loaded(): bool {
		return defined( 'MBC_VERSION' ) || class_exists( 'MBC_Settings', false );
	}

	/**
	 * Aktive Einzel-Plugins „MediaBees Connector“ (Plugin-Dateien).
	 *
	 * @return string[]
	 */
	public static function active_standalone_plugins(): array {
		$found = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( is_string( $file ) && 'mediabees-connector.php' === basename( $file ) ) {
				$found[] = $file;
			}
		}
		return $found;
	}

	/**
	 * Ist das Einzel-Plugin installiert (aktiv oder nicht)?
	 */
	public static function standalone_installed(): bool {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( 'mediabees-connector.php' === basename( (string) $file ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		// Läuft das Einzel-Plugin noch, übernimmt es – sonst würde alles doppelt gesendet.
		if ( self::standalone_loaded() ) {
			$this->register_admin_page();
			return;
		}

		add_action( self::CRON_HEARTBEAT, array( self::class, 'cron_heartbeat' ) );
		add_action( self::CRON_DAILY, array( self::class, 'cron_daily' ) );
		add_action( 'init', array( self::class, 'bootstrap' ), 5 );
		( new Rest_Api() )->register();
		Sso::register();

		$this->register_admin_page();
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_admin_page(): void {
		if ( is_admin() ) {
			( new Settings_Page() )->register();
			( new Diagnostics_Page() )->register();
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_enable(): void {
		// Einzel-Plugin abschalten: Verbindung (gleiche Optionen) und Cron-Jobs laufen hier weiter.
		$active = self::active_standalone_plugins();
		if ( $active ) {
			if ( ! function_exists( 'deactivate_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			deactivate_plugins( $active, true );
			self::$standalone_stopped = true;
			Logger::log( 'Einzel-Plugin „MediaBees Connector“ deaktiviert – das Modul im All-In-One-Plugin übernimmt.', 'info' );
		}
		Settings::flush_cache();
		Logger::log( 'Modul aktiviert.', 'info' );
		self::schedule();

		// Automatisch verbinden (wie beim Aktivieren des Einzel-Plugins).
		if ( Settings::may_auto_connect() ) {
			Api_Client::auto_register();
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_disable(): void {
		self::unschedule();
		Logger::log( 'Modul deaktiviert.', 'info' );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function on_plugin_deactivate(): void {
		// Läuft das Einzel-Plugin parallel, gehören die Cron-Jobs ihm.
		if ( ! self::standalone_loaded() ) {
			self::unschedule();
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		// Ist das Einzel-Plugin noch installiert, teilt es sich diese Daten – dann bleiben sie.
		if ( self::standalone_installed() ) {
			return;
		}
		self::unschedule();
		foreach ( Settings::all_options() as $option ) {
			delete_option( $option );
		}
		delete_transient( 'mbc_register_try' );
		delete_transient( 'mbc_reauth_try' );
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
		if ( ( self::standalone_loaded() && ! self::$standalone_stopped ) || self::active_standalone_plugins() ) {
			return __( 'Das Einzel-Plugin „MediaBees Connector“ ist noch aktiv und übernimmt die Verbindung. Bitte unter „Plugins“ deaktivieren – die Verbindung bleibt erhalten.', 'mediabees-all-in-one' );
		}
		if ( ! Settings::is_connected() ) {
			return __( 'Noch nicht mit dem MediaBees Cockpit verbunden.', 'mediabees-all-in-one' );
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function nav_badge(): ?array {
		if ( ( self::standalone_loaded() && ! self::$standalone_stopped ) || self::active_standalone_plugins() ) {
			return array(
				'type'  => 'warning',
				'label' => __( 'Einzel-Plugin „MediaBees Connector“ noch aktiv', 'mediabees-all-in-one' ),
			);
		}
		if ( ! Settings::is_connected() ) {
			return array(
				'type'  => 'warning',
				'label' => __( 'Nicht mit dem Cockpit verbunden', 'mediabees-all-in-one' ),
			);
		}
		return null;
	}

	/**
	 * Cron-Jobs einplanen.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HEARTBEAT ) ) {
			wp_schedule_event( time(), 'hourly', self::CRON_HEARTBEAT );
		}
		if ( ! wp_next_scheduled( self::CRON_DAILY ) ) {
			wp_schedule_event( time(), 'daily', self::CRON_DAILY );
		}
	}

	/**
	 * Cron-Jobs entfernen.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HEARTBEAT );
		wp_clear_scheduled_hook( self::CRON_DAILY );
	}

	/**
	 * Stündlich: Heartbeat. Selbstheilung, falls die Registrierung bisher fehlschlug.
	 */
	public static function cron_heartbeat(): void {
		if ( ! Settings::is_connected() ) {
			if ( Settings::may_auto_connect() ) {
				Api_Client::auto_register();
			}
			if ( ! Settings::is_connected() ) {
				return;
			}
		}
		Api_Client::send_heartbeat();
	}

	/**
	 * Täglich: alle Berichte.
	 */
	public static function cron_daily(): void {
		if ( Settings::is_connected() ) {
			Api_Client::send_reports();
		}
	}

	/**
	 * Bei jedem Aufruf (init): Identität prüfen, Cron-Jobs sicherstellen und – gedrosselt –
	 * automatisch verbinden. Remote-Manager wie ManageWP lösen Aktivierungs-Hooks nicht
	 * zuverlässig aus; so verbindet sich die Website trotzdem von selbst.
	 */
	public static function bootstrap(): void {
		self::guard_site_identity();
		self::schedule();

		if ( Settings::may_auto_connect() && ! get_transient( 'mbc_register_try' ) ) {
			set_transient( 'mbc_register_try', 1, 5 * MINUTE_IN_SECONDS );
			Api_Client::auto_register();
		}
	}

	/**
	 * Geerbte Zugangsdaten aus einer geklonten Installation erkennen.
	 *
	 * Das Modul merkt sich, für welche Adresse Token und Site-ID ausgestellt wurden. Passt der
	 * Host nicht mehr (Website aus einer Vorlage geklont), werden sie verworfen und die Website
	 * registriert sich neu.
	 */
	public static function guard_site_identity(): void {
		if ( ! Settings::is_connected() ) {
			return;
		}

		$host = static function ( $url ): string {
			$h = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
			return (string) preg_replace( '#^www\.#', '', $h );
		};

		$stored  = (string) Settings::get( 'connected_url', '' );
		$current = home_url();

		if ( '' === $stored ) {
			// Bestandsinstallation oder frisch geklont: Adresse nachtragen und die Zugangsdaten
			// einmal prüfen. Antwortet das Cockpit mit 401, greift die Selbstheilung.
			Settings::set( 'connected_url', $current );
			if ( ! get_option( 'mbc_identity_checked' ) ) {
				update_option( 'mbc_identity_checked', 1, false );
				Api_Client::send_heartbeat();
			}
			return;
		}

		if ( $host( $stored ) === $host( $current ) ) {
			return;
		}

		Logger::log( 'Adresse hat sich geaendert (' . $host( $stored ) . ' -> ' . $host( $current ) . '). Geerbte Zugangsdaten werden verworfen, Site registriert sich neu.', 'warning' );

		Settings::save(
			array(
				'api_token'     => '',
				'site_id'       => '',
				'connected_url' => '',
			)
		);
		Api_Client::auto_register();
	}
}
