<?php
/**
 * Hauptklasse: startet Kern und aktive Module.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin-Kern (Singleton).
 */
final class Plugin {

	/**
	 * Option, die ein Neuschreiben der Rewrite-Regeln anfordert.
	 */
	public const FLUSH_OPTION = 'mbaio_flush_rewrite';

	/**
	 * Text-Domain für Übersetzungen.
	 */
	public const TEXT_DOMAIN = 'mediabees-all-in-one';

	/**
	 * Einzige Instanz.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Modul-Verwaltung.
	 *
	 * @var Module_Registry
	 */
	private Module_Registry $registry;

	/**
	 * Liefert die Instanz und startet das Plugin beim ersten Aufruf.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Konstruktor privat – nur über instance().
	 */
	private function __construct() {
		$this->registry = new Module_Registry();
	}

	/**
	 * Modul-Verwaltung für andere Klassen.
	 */
	public function registry(): Module_Registry {
		return $this->registry;
	}

	/**
	 * Startet Kern und Module.
	 */
	private function boot(): void {
		if ( ! self::wp_version_ok() ) {
			add_action( 'admin_notices', array( self::class, 'notice_wp_version' ) );
			return;
		}

		// Zuerst: ordnet die Plugin-Berechtigung zu, bevor Module ihre Seiten anlegen.
		Agency_Lock::register();
		Module_Guard::register();
		Upgrader::maybe_upgrade();
		// Updates über GitHub (auch für automatische Updates per WP-Cron, daher nicht nur im Admin).
		( new Update_Checker() )->register();

		add_action( 'init', array( self::class, 'load_textdomain' ), 1 );
		add_action( 'init', array( self::class, 'maybe_flush_rewrite_rules' ), 999 );

		$this->registry->register_hooks();
		Privacy_Shortcode::register();
		Module_Guard::heal_after_update();
		$this->registry->boot_enabled();

		if ( is_admin() ) {
			$this->registry->register_disabled_admin_pages();
			( new Admin_Dashboard( $this->registry ) )->register();
			Module_Guard::register_admin();
			( new Settings_Transfer() )->register();
			Standard_Profile::register();
			Go_Live::register();
			Overview::register();
		}
	}

	/**
	 * Prüft die WordPress-Mindestversion.
	 */
	public static function wp_version_ok(): bool {
		$wp_version = (string) get_bloginfo( 'version' );
		return version_compare( $wp_version, MBAIO_MIN_WP, '>=' );
	}

	/**
	 * Hinweis bei zu alter WordPress-Version.
	 */
	public static function notice_wp_version(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		echo esc_html(
			sprintf(
				/* translators: %s: WordPress-Version */
				__( 'MediaBees All In One benötigt mindestens WordPress %s. Bitte aktualisiere WordPress.', 'mediabees-all-in-one' ),
				MBAIO_MIN_WP
			)
		);
		echo '</p></div>';
	}

	/**
	 * Lädt Übersetzungen (falls vorhanden).
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( self::TEXT_DOMAIN, false, dirname( plugin_basename( MBAIO_FILE ) ) . '/languages' );
	}

	/**
	 * Fordert an, dass die Rewrite-Regeln beim nächsten Seitenaufruf neu geschrieben werden.
	 */
	public static function schedule_rewrite_flush(): void {
		update_option( self::FLUSH_OPTION, 1, true );
	}

	/**
	 * Schreibt die Rewrite-Regeln neu, wenn angefordert (nachdem alle Regeln registriert sind).
	 */
	public static function maybe_flush_rewrite_rules(): void {
		if ( get_option( self::FLUSH_OPTION ) ) {
			// Auf 0 setzen statt löschen: die Option bleibt im Autoload, kein Extra-Datenbankzugriff.
			update_option( self::FLUSH_OPTION, 0, true );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Aktivierung: Standardwerte anlegen.
	 *
	 * Achtung: In diesem Request wurde boot() nicht ausgeführt.
	 *
	 * @param bool $network_wide Netzwerkweite Aktivierung (Multisite).
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( (int) $site_id );
				Upgrader::maybe_upgrade();
				self::schedule_rewrite_flush();
				restore_current_blog();
			}
			return;
		}

		Upgrader::maybe_upgrade();
		self::schedule_rewrite_flush();
	}

	/**
	 * Deaktivierung: eigene Rewrite-Regeln und Zwischenspeicher entfernen.
	 * Einstellungen und Daten bleiben erhalten.
	 *
	 * @param bool $network_wide Netzwerkweite Deaktivierung (Multisite).
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::deactivate_site();
				restore_current_blog();
			}
			return;
		}
		self::deactivate_site();
	}

	/**
	 * Deaktivierung für eine Website.
	 */
	private static function deactivate_site(): void {
		foreach ( Module_Registry::module_classes() as $class ) {
			$class::on_plugin_deactivate();
		}
		// WordPress baut die Regeln beim nächsten Aufruf ohne unsere Regeln neu auf.
		delete_option( 'rewrite_rules' );
		update_option( self::FLUSH_OPTION, 0, true );
	}
}
