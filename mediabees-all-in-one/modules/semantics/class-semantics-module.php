<?php
/**
 * Modul „Semantik“: prüft die Überschriften-Struktur (H1–H6) aller Seiten.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Semantics;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;
use MediaBees\AIO\Modules\Link_Checker\Checker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Modul.
 */
final class Semantics_Module extends Module {

	public const ID = 'semantics';

	public const SETTINGS_OPTION = 'mbaio_sem_settings';

	/**
	 * Modul-ID.
	 */
	public static function id(): string {
		return self::ID;
	}

	/**
	 * Name.
	 */
	public function name(): string {
		return __( 'Semantik', 'mediabees-all-in-one' );
	}

	/**
	 * Beschreibung.
	 */
	public function description(): string {
		return __( 'Prüft die Überschriften aller Seiten: genau eine H1, keine übersprungenen Ebenen, keine leeren Überschriften – mit Gliederung pro Seite.', 'mediabees-all-in-one' );
	}

	/**
	 * Symbol.
	 */
	public function icon(): string {
		return 'dashicons-heading';
	}

	/**
	 * Suchbegriffe.
	 *
	 * @return string[]
	 */
	public function keywords(): array {
		return array( __( 'Semantik Überschriften H1 H2 H3 Gliederung Struktur Headings Heading-Struktur SEO Barrierefreiheit Elementor', 'mediabees-all-in-one' ) );
	}

	/**
	 * Start.
	 */
	public function boot(): void {
		add_action( Scanner::CRON_WEEKLY, array( Scanner::class, 'cron_weekly' ) );
		add_action( Scanner::CRON_STEP, array( Scanner::class, 'cron_step' ) );
		add_action( 'init', array( self::class, 'sync_schedule' ) );
		add_filter( 'mbaio_404_log_skip', array( Checker::class, 'skip_for_check' ) );
		add_action( 'mbaio_seo_box_notes', array( Editor_Note::class, 'render' ) );
		$this->register_admin_page();
	}

	/**
	 * Einstellungsseite (auch bei ausgeschaltetem Modul).
	 */
	public function register_admin_page(): void {
		if ( is_admin() ) {
			( new Settings_Page() )->register();
		}
	}

	/**
	 * Standardwerte anlegen.
	 */
	public static function install_defaults(): void {
		add_option( self::SETTINGS_OPTION, self::default_settings() );
	}

	/**
	 * Eingeschaltet.
	 */
	public function on_enable(): void {
		self::sync_schedule();
	}

	/**
	 * Ausgeschaltet: laufende Prüfung abbrechen.
	 */
	public function on_disable(): void {
		Scanner::unschedule();
		Store::save_state( array() );
		Store::unlock();
	}

	/**
	 * Plugin deaktiviert.
	 */
	public static function on_plugin_deactivate(): void {
		Scanner::unschedule();
	}

	/**
	 * Deinstallation.
	 */
	public static function uninstall(): void {
		Scanner::unschedule();
		Store::drop();
		delete_option( self::SETTINGS_OPTION );
	}

	/**
	 * Exportierbare Optionen.
	 *
	 * @return array<string, callable>
	 */
	public static function exportable_options(): array {
		return array( self::SETTINGS_OPTION => array( self::class, 'sanitize_settings' ) );
	}

	/**
	 * Einstellungsseite.
	 */
	public function settings_url(): ?string {
		return Admin_Dashboard::page_url( Settings_Page::SLUG );
	}

	/**
	 * Hinweis auf der Modul-Karte.
	 */
	public function status_notice(): ?string {
		if ( Scanner::running() ) {
			return __( 'Prüfung läuft …', 'mediabees-all-in-one' );
		}
		$summary = Store::summary();
		if ( ! $summary['finished'] ) {
			return __( 'Noch nicht geprüft.', 'mediabees-all-in-one' );
		}
		$bad = self::error_count( $summary );
		if ( $bad ) {
			/* translators: %d: Anzahl */
			return sprintf( _n( '%d Seite mit Fehlern in den Überschriften.', '%d Seiten mit Fehlern in den Überschriften.', $bad, 'mediabees-all-in-one' ), $bad );
		}
		return __( 'Überschriften in Ordnung.', 'mediabees-all-in-one' );
	}

	/**
	 * Zahl für die Leiste: Seiten mit Fehlern (+ Fehler in Header/Footer, einmal gezählt).
	 *
	 * @param array<string, mixed> $summary Ergebnis.
	 */
	public static function error_count( array $summary ): int {
		$raw = get_option( Store::SUMMARY_OPTION, array() );
		return (int) $summary['pages_error'] + (int) ( is_array( $raw ) ? ( $raw['global_errors'] ?? 0 ) : 0 );
	}

	/**
	 * Rote Zahl in der Leiste.
	 *
	 * @return array{type:string, count:int, label:string}|null
	 */
	public function nav_badge(): ?array {
		$bad = self::error_count( Store::summary() );
		if ( $bad < 1 ) {
			return null;
		}
		return array(
			'type'  => 'count',
			'count' => $bad,
			/* translators: %d: Anzahl */
			'label' => sprintf( _n( '%d Seite mit Fehlern in den Überschriften', '%d Seiten mit Fehlern in den Überschriften', $bad, 'mediabees-all-in-one' ), $bad ),
		);
	}

	/**
	 * Wöchentliche Prüfung ein- oder austragen.
	 */
	public static function sync_schedule(): void {
		if ( self::settings()['auto'] ) {
			Scanner::schedule_weekly();
		} elseif ( wp_next_scheduled( Scanner::CRON_WEEKLY ) ) {
			wp_clear_scheduled_hook( Scanner::CRON_WEEKLY );
		}
	}

	/**
	 * Standardwerte.
	 *
	 * @return array{auto:bool, posts:bool}
	 */
	public static function default_settings(): array {
		return array(
			'auto'  => true,
			'posts' => false,
		);
	}

	/**
	 * Einstellungen.
	 *
	 * @return array{auto:bool, posts:bool}
	 */
	public static function settings(): array {
		$value = get_option( self::SETTINGS_OPTION, array() );
		return self::sanitize_settings( array_merge( self::default_settings(), is_array( $value ) ? $value : array() ) );
	}

	/**
	 * Bereinigen.
	 *
	 * @param mixed $value Eingabe.
	 * @return array{auto:bool, posts:bool}
	 */
	public static function sanitize_settings( $value ): array {
		$value = is_array( $value ) ? $value : array();
		return array(
			'auto'  => ! empty( $value['auto'] ),
			'posts' => ! empty( $value['posts'] ),
		);
	}
}
