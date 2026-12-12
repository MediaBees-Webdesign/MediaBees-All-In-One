<?php
/**
 * Modul „Aktivitätsprotokoll“: wer hat wann was gemacht – Anmeldungen, Inhalte, Medien,
 * Plugins, Themes, Updates, Benutzer und Einstellungen.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Activity_Log;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aktivitätsprotokoll.
 */
final class Activity_Log_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'activity-log';

	/**
	 * Option mit den Einstellungen.
	 */
	public const SETTINGS_OPTION = 'mbaio_activity_settings';

	/**
	 * Täglicher Cron-Hook zum Aufräumen.
	 */
	public const CRON_PURGE = 'mbaio_activity_purge';

	/**
	 * Wählbare Aufbewahrungszeiten (Tage).
	 */
	public const RETENTION = array( 30, 90, 180, 365 );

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
		return __( 'Aktivitätsprotokoll', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Wer hat wann was gemacht? Protokolliert Anmeldungen und Änderungen an Inhalten, Medien, Plugins, Themes, Benutzern und Einstellungen.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-list-view';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array( __( 'Aktivitätsprotokoll Activity Log Audit Log Protokoll Verlauf wer hat was geändert Anmeldungen Logins Änderungen Benutzer', 'mediabees-all-in-one' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		( new Logger() )->register();
		add_action( self::CRON_PURGE, array( self::class, 'purge' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		$this->register_admin_page();
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_admin_page(): void {
		if ( is_admin() ) {
			( new Settings_Page() )->register();
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public static function register_global_hooks(): void {
		if ( is_multisite() ) {
			add_filter( 'wpmu_drop_tables', array( Db::class, 'drop_tables_on_site_delete' ) );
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
		Db::maybe_install();
		self::schedule();
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_disable(): void {
		wp_clear_scheduled_hook( self::CRON_PURGE );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function on_plugin_deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_PURGE );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		wp_clear_scheduled_hook( self::CRON_PURGE );
		Db::drop();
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
	 * Tägliches Aufräumen einplanen.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_PURGE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_PURGE );
		}
	}

	/**
	 * Alte Einträge löschen.
	 */
	public static function purge(): void {
		Db::purge( (int) self::settings()['retention'] );
	}

	/**
	 * Standardeinstellungen.
	 *
	 * @return array{retention:int, full_ip:bool}
	 */
	public static function default_settings(): array {
		return array(
			'retention' => 90,
			'full_ip'   => false,
		);
	}

	/**
	 * Aktuelle Einstellungen.
	 *
	 * @return array{retention:int, full_ip:bool}
	 */
	public static function settings(): array {
		$value = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		return self::sanitize_settings( array_merge( self::default_settings(), $value ) );
	}

	/**
	 * Bereinigt die Einstellungen. Fehlt der Schalter (Formular), ist er aus.
	 *
	 * @param mixed $value Rohwert.
	 * @return array{retention:int, full_ip:bool}
	 */
	public static function sanitize_settings( $value ): array {
		$value     = is_array( $value ) ? $value : array();
		$retention = isset( $value['retention'] ) ? (int) $value['retention'] : 90;
		return array(
			'retention' => in_array( $retention, self::RETENTION, true ) ? $retention : 90,
			'full_ip'   => ! empty( $value['full_ip'] ),
		);
	}
}
