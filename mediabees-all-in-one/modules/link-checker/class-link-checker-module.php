<?php
/**
 * Modul „Link-Prüfung“: findet defekte interne Links und fehlende Bilder in Seiten,
 * Beiträgen, Elementor-Vorlagen und Menüs – wöchentlich automatisch oder auf Knopfdruck.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Link_Checker;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Link-Prüfung.
 */
final class Link_Checker_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'link-checker';

	/**
	 * Option mit den Einstellungen.
	 */
	public const SETTINGS_OPTION = 'mbaio_lc_settings';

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
		return __( 'Link-Prüfung', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Findet defekte interne Links und fehlende Bilder – auch in Elementor und Menüs. Wöchentlich automatisch, mit Hinweis im Dashboard.', 'mediabees-all-in-one' );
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
		return array( __( 'Link-Prüfung Broken Link Checker defekte Links kaputte Links 404 tote Links fehlende Bilder interne Links prüfen Elementor Menü', 'mediabees-all-in-one' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		add_action( Scanner::CRON_WEEKLY, array( Scanner::class, 'cron_weekly' ) );
		add_action( Scanner::CRON_STEP, array( Scanner::class, 'cron_step' ) );
		add_action( 'init', array( self::class, 'sync_schedule' ) );

		// Eigene Abrufe nicht im 404-Protokoll speichern.
		add_filter( 'mbaio_404_log_skip', array( Checker::class, 'skip_for_check' ) );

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
		self::sync_schedule();
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_disable(): void {
		Scanner::unschedule();
		// Eine laufende Prüfung abbrechen – sonst zeigt die Seite nach dem Wiedereinschalten
		// bis zu zwei Stunden „Prüfung läuft …“. Das letzte fertige Ergebnis bleibt.
		$state = Db::state();
		if ( $state['scan'] > 0 && '' !== $state['phase'] ) {
			Db::delete_scan( (int) $state['scan'] );
			Db::save_state( array() );
		}
		Db::unlock();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function on_plugin_deactivate(): void {
		Scanner::unschedule();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		Scanner::unschedule();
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
	 * {@inheritDoc}
	 */
	public function status_notice(): ?string {
		$summary = Db::summary();
		if ( Scanner::running() ) {
			return __( 'Prüfung läuft …', 'mediabees-all-in-one' );
		}
		if ( ! $summary['finished'] ) {
			return __( 'Noch nicht geprüft.', 'mediabees-all-in-one' );
		}
		if ( $summary['broken'] ) {
			/* translators: %d: Anzahl */
			return sprintf( _n( '%d defekter Link gefunden.', '%d defekte Links gefunden.', $summary['broken'], 'mediabees-all-in-one' ), $summary['broken'] );
		}
		return __( 'Alle Links in Ordnung.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function nav_badge(): ?array {
		$broken = Db::summary()['broken'];
		if ( $broken < 1 ) {
			return null;
		}
		return array(
			'type'  => 'count',
			'count' => $broken,
			/* translators: %d: Anzahl */
			'label' => sprintf( _n( '%d defekter Link', '%d defekte Links', $broken, 'mediabees-all-in-one' ), $broken ),
		);
	}

	/**
	 * Wöchentliche Prüfung ein- oder ausplanen.
	 */
	public static function sync_schedule(): void {
		if ( self::settings()['auto'] ) {
			Scanner::schedule_weekly();
		} elseif ( wp_next_scheduled( Scanner::CRON_WEEKLY ) ) {
			wp_clear_scheduled_hook( Scanner::CRON_WEEKLY );
		}
	}

	/**
	 * Standardeinstellungen.
	 *
	 * @return array<string, bool>
	 */
	public static function default_settings(): array {
		return array(
			'auto' => true,
		);
	}

	/**
	 * Aktuelle Einstellungen.
	 *
	 * @return array<string, bool>
	 */
	public static function settings(): array {
		$value = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		return self::sanitize_settings( array_merge( self::default_settings(), $value ) );
	}

	/**
	 * Bereinigt die Einstellungen. Fehlt ein Schalter (Formular), ist er aus.
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, bool>
	 */
	public static function sanitize_settings( $value ): array {
		$value = is_array( $value ) ? $value : array();
		return array(
			'auto' => ! empty( $value['auto'] ),
		);
	}
}
