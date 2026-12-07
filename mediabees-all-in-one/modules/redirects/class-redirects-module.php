<?php
/**
 * Modul „Weiterleitungen“: Weiterleitungs-Manager (301/302/410) und 404-Protokoll.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Redirects;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Weiterleitungen-Modul.
 */
final class Redirects_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'redirects';

	/**
	 * Option mit den Einstellungen.
	 */
	public const SETTINGS_OPTION = 'mbaio_redirects_settings';

	/**
	 * Täglicher Aufräum-Job.
	 */
	public const CRON_HOOK = 'mbaio_redirects_daily';

	/**
	 * Grenzen der Aufbewahrungsdauer (Tage).
	 */
	public const RETENTION_MIN = 1;
	public const RETENTION_MAX = 365;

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
		return __( 'Weiterleitungen', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Weiterleitungen (301, 302, 410), 404‑Protokoll und CSV-Import – ideal für Relaunches.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-randomize';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array(
			__( 'Weiterleitung Redirect Umleitung 301 302 410 Relaunch CSV Excel', 'mediabees-all-in-one' ),
			__( '404 nicht gefunden Fehlerseite Protokoll Log defekte Links', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		// Tabellen anlegen, falls sie fehlen (z. B. nach einem Update oder Import).
		Store::maybe_install();

		add_action( self::CRON_HOOK, array( self::class, 'daily_cleanup' ) );
		add_action( 'init', array( self::class, 'schedule' ) );

		( new Handler( self::settings() ) )->register();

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
			add_filter( 'wpmu_drop_tables', array( Store::class, 'drop_tables_on_site_delete' ) );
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
		Store::maybe_install();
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
		Store::drop();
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
		if ( defined( 'REDIRECTION_VERSION' ) ) {
			return __( 'Das Plugin „Redirection“ ist ebenfalls aktiv. Lege Weiterleitungen nur an einer Stelle an, sonst ist unklar, welche greift.', 'mediabees-all-in-one' );
		}
		return null;
	}

	/**
	 * Täglichen Aufräum-Job einplanen (falls noch nicht geschehen).
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Alte Einträge im 404-Protokoll löschen.
	 */
	public static function daily_cleanup(): void {
		Store::maybe_install();
		Log::prune( (int) self::settings()['retention_days'] );
	}

	/**
	 * Standardeinstellungen.
	 *
	 * @return array{log_404:bool, retention_days:int}
	 */
	public static function default_settings(): array {
		return array(
			'log_404'        => true,
			'retention_days' => 30,
		);
	}

	/**
	 * Aktuelle Einstellungen.
	 *
	 * @return array{log_404:bool, retention_days:int}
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
	 * @return array{log_404:bool, retention_days:int}
	 */
	public static function sanitize_settings( $value ): array {
		$value = is_array( $value ) ? $value : array();
		$days  = isset( $value['retention_days'] ) && is_scalar( $value['retention_days'] ) ? (int) $value['retention_days'] : self::default_settings()['retention_days'];
		return array(
			'log_404'        => ! empty( $value['log_404'] ),
			'retention_days' => min( self::RETENTION_MAX, max( self::RETENTION_MIN, $days ) ),
		);
	}
}
