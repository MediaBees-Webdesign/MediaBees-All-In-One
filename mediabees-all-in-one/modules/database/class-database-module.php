<?php
/**
 * Modul „Datenbank“: aufräumen (Revisionen, Papierkorb, Spam, abgelaufene Zwischenspeicher,
 * verwaiste Daten …), Revisionen begrenzen, Tabellen optimieren. Nur MediaBees.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Database;

use MediaBees\AIO\Admin_Dashboard;
use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Modul.
 */
final class Database_Module extends Module {

	public const ID = 'database';

	public const SETTINGS_OPTION = 'mbaio_db_settings';

	public const CRON_WEEKLY = 'mbaio_db_weekly';

	/**
	 * Erlaubte Zahl an Revisionen (min, max, Standard).
	 */
	public const REVISIONS = array( 0, 100, 10 );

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
		return __( 'Datenbank', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Räumt die Datenbank auf: alte Revisionen, Papierkorb, Spam, abgelaufene Zwischenspeicher und verwaiste Daten. Begrenzt die Zahl der Revisionen und optimiert Tabellen.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-database';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array( __( 'Datenbank aufräumen bereinigen optimieren Revisionen begrenzen Transients Papierkorb Spam verwaist Autoload WP-Sweep WP-Optimize Advanced Database Cleaner Performance', 'mediabees-all-in-one' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		$settings = self::settings();
		if ( $settings['limit'] ) {
			add_filter( 'wp_revisions_to_keep', array( self::class, 'revisions_to_keep' ), 99, 2 );
		}
		add_action( self::CRON_WEEKLY, array( self::class, 'cron_weekly' ) );
		add_action( 'init', array( self::class, 'sync_schedule' ) );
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
	 * Zahl der Revisionen, die WordPress behält. Beitragsarten ohne Revisionen bleiben bei 0.
	 *
	 * @param int      $num  Bisherige Zahl.
	 * @param \WP_Post $post Beitrag.
	 */
	public static function revisions_to_keep( $num, $post ): int {
		if ( $post instanceof \WP_Post && ! post_type_supports( $post->post_type, 'revisions' ) ) {
			return (int) $num;
		}
		return self::settings()['revisions'];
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
		self::sync_schedule();
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_disable(): void {
		wp_clear_scheduled_hook( self::CRON_WEEKLY );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function on_plugin_deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_WEEKLY );
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		wp_clear_scheduled_hook( self::CRON_WEEKLY );
		delete_option( self::SETTINGS_OPTION );
		delete_option( Settings_Page::LAST_OPTION );
		delete_transient( Settings_Page::MEASURE_TRANSIENT );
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
	 * Wöchentliches Aufräumen ein- oder austragen.
	 */
	public static function sync_schedule(): void {
		if ( self::settings()['auto'] ) {
			if ( ! wp_next_scheduled( self::CRON_WEEKLY ) ) {
				$now  = new \DateTimeImmutable( 'now', wp_timezone() );
				$next = $now->setTime( 3, wp_rand( 0, 59 ) );
				if ( $next <= $now ) {
					$next = $next->modify( '+1 day' );
				}
				wp_schedule_event( $next->getTimestamp(), 'weekly', self::CRON_WEEKLY );
			}
		} elseif ( wp_next_scheduled( self::CRON_WEEKLY ) ) {
			wp_clear_scheduled_hook( self::CRON_WEEKLY );
		}
	}

	/**
	 * Cron: alle Posten aufräumen, die automatisch erlaubt sind (nicht Papierkorb).
	 */
	public static function cron_weekly(): void {
		$done = array();
		foreach ( Cleaner::items() as $key => $item ) {
			if ( $item[2] ) {
				$done[ $key ] = Cleaner::clean( $key, 20.0 )['removed'];
			}
		}
		Settings_Page::remember( $done, 'auto' );
	}

	/**
	 * Standardwerte.
	 *
	 * @return array{limit:bool, revisions:int, auto:bool}
	 */
	public static function default_settings(): array {
		return array(
			'limit'     => true,
			'revisions' => self::REVISIONS[2],
			'auto'      => false,
		);
	}

	/**
	 * Einstellungen.
	 *
	 * @return array{limit:bool, revisions:int, auto:bool}
	 */
	public static function settings(): array {
		$value = get_option( self::SETTINGS_OPTION, array() );
		return self::sanitize_settings( array_merge( self::default_settings(), is_array( $value ) ? $value : array() ) );
	}

	/**
	 * Bereinigen.
	 *
	 * @param mixed $value Eingabe.
	 * @return array{limit:bool, revisions:int, auto:bool}
	 */
	public static function sanitize_settings( $value ): array {
		$value = is_array( $value ) ? $value : array();
		$num   = $value['revisions'] ?? self::REVISIONS[2];
		return array(
			'limit'     => ! empty( $value['limit'] ),
			'revisions' => is_numeric( $num ) ? (int) min( self::REVISIONS[1], max( self::REVISIONS[0], (int) $num ) ) : self::REVISIONS[2],
			'auto'      => ! empty( $value['auto'] ),
		);
	}
}
