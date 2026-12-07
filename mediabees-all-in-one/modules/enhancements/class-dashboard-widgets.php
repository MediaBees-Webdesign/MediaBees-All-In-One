<?php
/**
 * Dashboard-Widgets ausblenden – für alle Benutzer.
 *
 * Welche Widgets es gibt, weiß WordPress erst beim Aufbau des Dashboards. Deshalb merkt sich
 * das Plugin bei jedem Dashboard-Aufruf die vorhandenen Widgets (zusätzlich zu den bisher
 * bekannten); die Einstellungsseite zeigt diese Liste. Ausgeblendete Widgets werden gar nicht erst erzeugt und fehlen auch unter
 * „Ansicht anpassen“.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dashboard-Widgets.
 */
final class Dashboard_Widgets {

	/**
	 * Option: ausgeblendete Widgets (Liste von IDs). Wird exportiert.
	 */
	public const OPTION = 'mbaio_dashboard_widgets';

	/**
	 * Option: zuletzt gesehene Widgets (ID => Titel). Nicht exportiert.
	 */
	public const KNOWN_OPTION = 'mbaio_dashboard_widgets_known';

	/**
	 * Pseudo-ID für das „Willkommen“-Feld oben im Dashboard.
	 */
	public const WELCOME = 'welcome_panel';

	/**
	 * Standard: ausgeblendete Widgets (WordPress und Elementor).
	 */
	public const DEFAULT_HIDDEN = array(
		self::WELCOME,
		'dashboard_right_now',
		'dashboard_activity',
		'dashboard_quick_press',
		'dashboard_primary',
		'dashboard_site_health',
		'e-dashboard-overview',
	);

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'wp_dashboard_setup', array( self::class, 'remember' ), PHP_INT_MAX - 1 );
		add_action( 'wp_dashboard_setup', array( self::class, 'hide' ), PHP_INT_MAX );
		add_action( 'load-index.php', array( self::class, 'hide_welcome' ) );
	}

	/**
	 * Ausgeblendete Widgets.
	 *
	 * @return string[]
	 */
	public static function hidden(): array {
		$value = get_option( self::OPTION, null );
		// Noch nie gespeichert: alle Widgets von WordPress und Elementor ausblenden, die eigenen bleiben.
		return null === $value ? self::DEFAULT_HIDDEN : self::sanitize( $value );
	}

	/**
	 * Bereinigt die Auswahl (Liste von IDs).
	 *
	 * @param mixed $value Rohwert (Liste oder ID => 1).
	 * @return string[]
	 */
	public static function sanitize( $value ): array {
		$value = is_array( $value ) ? $value : array();
		$ids   = array();
		foreach ( $value as $key => $item ) {
			$id = is_string( $key ) && ! is_numeric( $key ) ? ( empty( $item ) ? '' : $key ) : ( is_string( $item ) ? $item : '' );
			$id = (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $id );
			if ( '' !== $id && strlen( $id ) <= 100 ) {
				$ids[ $id ] = $id;
			}
		}
		return array_values( array_slice( $ids, 0, 100 ) );
	}

	/**
	 * Bekannte Widgets (ID => Titel), „Willkommen“ zuerst.
	 *
	 * @return array<string, string>
	 */
	public static function known(): array {
		$known = get_option( self::KNOWN_OPTION, array() );
		$known = is_array( $known ) ? $known : array();
		return array( self::WELCOME => __( 'Willkommen (Feld oben im Dashboard)', 'mediabees-all-in-one' ) ) + $known;
	}

	/**
	 * Vorhandene Widgets merken (vor dem Ausblenden, damit auch ausgeblendete in der Liste bleiben).
	 */
	public static function remember(): void {
		global $wp_meta_boxes;
		$found = array();
		foreach ( (array) ( $wp_meta_boxes['dashboard'] ?? array() ) as $priorities ) {
			foreach ( (array) $priorities as $boxes ) {
				foreach ( (array) $boxes as $id => $box ) {
					if ( ! is_array( $box ) || empty( $box['id'] ) ) {
						continue;
					}
					$title = trim( wp_strip_all_tags( (string) ( $box['title'] ?? '' ) ) );
					$found[ (string) $id ] = '' !== $title ? mb_substr( $title, 0, 80 ) : (string) $id;
				}
			}
		}
		// Bisher bekannte Widgets bleiben in der Liste: Je nach Rechten sieht nicht jeder Benutzer
		// alle Widgets, und ausgeblendete fehlen ohnehin. Die Liste ist auf 60 Einträge begrenzt.
		$old   = get_option( self::KNOWN_OPTION, array() );
		$old   = is_array( $old ) ? $old : array();
		$found = array_slice( $found + $old, 0, 60, true );
		if ( $found !== $old ) {
			update_option( self::KNOWN_OPTION, $found, false );
		}
	}

	/**
	 * Ausgewählte Widgets entfernen.
	 */
	public static function hide(): void {
		global $wp_meta_boxes;
		foreach ( self::hidden() as $id ) {
			foreach ( array_keys( (array) ( $wp_meta_boxes['dashboard'] ?? array() ) ) as $context ) {
				remove_meta_box( $id, 'dashboard', $context );
			}
		}
	}

	/**
	 * „Willkommen“-Feld entfernen.
	 */
	public static function hide_welcome(): void {
		if ( in_array( self::WELCOME, self::hidden(), true ) ) {
			remove_action( 'welcome_panel', 'wp_welcome_panel' );
		}
	}
}
