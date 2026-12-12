<?php
/**
 * Modul „Lauftext“: Hinweisleiste bzw. Laufband oben auf der Website – mit Zeitplan,
 * mehreren Texten, Farben/Schrift von der Website und Schnellschalter in der Admin-Leiste.
 * Übernimmt Texte und Einstellungen aus dem Einzel-Plugin „MediaBees Lauftext“.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Lauftext;

use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lauftext-Modul.
 */
final class Lauftext_Module extends Module {

	/**
	 * Wurden die Einzel-Plugins in diesem Aufruf deaktiviert?
	 *
	 * @var bool
	 */
	private static bool $standalone_stopped = false;

	/**
	 * Modul-ID.
	 */
	public const ID = 'lauftext';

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
		return __( 'Lauftext', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Hinweisleiste oben auf der Website – mit Zeitplan, mehreren Texten und Schnellschalter.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-megaphone';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array( __( 'Lauftext Laufband Hinweisleiste Hinweis Banner Ankündigung Schließtage Öffnungszeiten Aktion Zeitplan Marquee Ticker Shortcode', 'mediabees-all-in-one' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		// Läuft das Einzel-Plugin noch, übernimmt es die Anzeige – sonst erschiene alles doppelt.
		if ( class_exists( 'MediaBees_Lauftext', false ) ) {
			// Seite trotzdem anbieten, damit der Link im Dashboard funktioniert.
			$this->register_admin_page();
			return;
		}
		add_action( Config::CRON_HOOK, array( Config::class, 'purge_caches' ) );
		add_action( 'update_option_' . Config::OPTION, array( Config::class, 'flush' ) );

		( new Frontend() )->register();
		( new Admin_Page() )->register();
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_admin_page(): void {
		if ( is_admin() ) {
			( new Admin_Page( false ) )->register();
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_enable(): void {
		$source = Config::maybe_import();

		// Einzel-Plugins abschalten, damit die Leiste nicht doppelt erscheint.
		$active = Config::active_standalone_plugins();
		if ( $active ) {
			if ( ! function_exists( 'deactivate_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			deactivate_plugins( $active, true );
			self::$standalone_stopped = true;
			// Geplante Cache-Leerungen des Einzel-Plugins aufräumen (still deaktiviert = ohne dessen Hook).
			wp_unschedule_hook( 'mbl_boundary' );
		}

		if ( '' !== $source ) {
			set_transient( 'mbaio_lauftext_imported', $source, DAY_IN_SECONDS );
		}
		Config::schedule_boundaries();
		Config::purge_caches();
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_disable(): void {
		wp_unschedule_hook( Config::CRON_HOOK );
		Config::purge_caches();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function on_plugin_deactivate(): void {
		wp_unschedule_hook( Config::CRON_HOOK );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		wp_unschedule_hook( Config::CRON_HOOK );
		delete_option( Config::OPTION );
		delete_transient( 'mbaio_lauftext_imported' );
		// Die Optionen der Einzel-Plugins gehören diesen und bleiben unangetastet.
	}

	/**
	 * {@inheritDoc}
	 */
	public static function exportable_options(): array {
		return array( Config::OPTION => array( Config::class, 'sanitize_import' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings_url(): ?string {
		return Admin_Page::url();
	}

	/**
	 * {@inheritDoc}
	 */
	public function status_notice(): ?string {
		// Gerade eben (beim Einschalten) abgeschaltet? Dann ist die Klasse in diesem Aufruf noch geladen.
		if ( ( class_exists( 'MediaBees_Lauftext', false ) && ! self::$standalone_stopped ) || Config::active_standalone_plugins() ) {
			return __( 'Das Einzel-Plugin „MediaBees Lauftext“ ist noch aktiv und übernimmt die Anzeige. Bitte unter „Plugins“ deaktivieren – Texte und Einstellungen bleiben erhalten.', 'mediabees-all-in-one' );
		}
		$settings = Config::get();
		if ( 'an' === Config::bar_status( $settings ) && ! Config::visible_messages( $settings ) ) {
			return __( 'Die Leiste ist an, zeigt aber gerade keinen Text.', 'mediabees-all-in-one' );
		}
		return null;
	}
}
