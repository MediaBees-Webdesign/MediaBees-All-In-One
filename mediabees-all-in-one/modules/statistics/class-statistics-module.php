<?php
/**
 * Modul „Statistik“: Seitenaufrufe und Besucher zählen – ohne Cookies und ohne externe Dienste.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Statistics;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Statistik-Modul.
 */
final class Statistics_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'statistics';

	/**
	 * Täglicher Aufräum-Job.
	 */
	public const CRON_HOOK = 'mbaio_stats_daily';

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
		return __( 'Statistik', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Seitenaufrufe und Besucher – ohne Cookies, mit Dashboard-Kachel und CSV-Export.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-chart-bar';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array( __( 'Statistik Besucher Seitenaufrufe Aufrufe Analytics Tracking Zugriffe Reichweite WP Statistics Dashboard CSV Export Herkunft Geräte Übernahme Import Burst Independent Analytics', 'mediabees-all-in-one' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		add_action( self::CRON_HOOK, array( Db::class, 'cleanup' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		( new Tracker() )->register();
		$this->register_admin_page();
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_admin_page(): void {
		if ( is_admin() ) {
			( new Stats_Page() )->register();
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public static function register_global_hooks(): void {
		// Immer registriert: bei ausgeschaltetem Modul gibt der Shortcode nichts aus.
		Privacy_Text::register();
		if ( is_multisite() ) {
			add_filter( 'wpmu_drop_tables', array( Db::class, 'drop_tables_on_site_delete' ) );
		}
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
		wp_clear_scheduled_hook( self::CRON_HOOK );
		Tracker::forget();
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
		Tracker::forget();
		Db::drop();
		Import::reset();
		delete_option( Tracker::KEY_OPTION );
	}

	/**
	 * Aufräum-Job einplanen.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings_url(): ?string {
		return Admin_Dashboard::page_url( Stats_Page::SLUG );
	}
}
