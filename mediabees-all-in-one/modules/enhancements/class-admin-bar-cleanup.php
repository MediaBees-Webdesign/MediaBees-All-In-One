<?php
/**
 * Admin-Bar (Werkzeugleiste oben) aufräumen: ausgewählte Elemente entfernen.
 * Gilt im Admin-Bereich und im Frontend für alle Benutzer.
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

use WP_Admin_Bar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin-Bar aufräumen.
 */
final class Admin_Bar_Cleanup {

	/**
	 * Option mit den ausgewählten Elementen.
	 */
	public const OPTION = 'mbaio_admin_bar';

	/**
	 * Elemente der Werkzeugleiste (Schlüssel => Node-IDs).
	 * Suche: „command-palette“ ist der Such-Button (⌘K) im Admin-Bereich seit WordPress 7,
	 * „search“ das Suchfeld im Frontend.
	 */
	private const NODES = array(
		'wp_logo'     => array( 'wp-logo' ),
		'updates'     => array( 'updates' ),
		'search'      => array( 'command-palette', 'search' ),
		'comments'    => array( 'comments' ),
		'new_content' => array( 'new-content' ),
	);

	/**
	 * Alle wählbaren Elemente mit Beschriftung (Reihenfolge wie im Formular).
	 *
	 * @return array<string, string>
	 */
	public static function items(): array {
		return array(
			'wp_logo'     => __( 'WordPress-Logo/-Menü entfernen', 'mediabees-all-in-one' ),
			'updates'     => __( 'Aktualisierungs-Zähler/-Link entfernen', 'mediabees-all-in-one' ),
			'search'      => __( 'Suche entfernen (das Tastenkürzel ⌘K bzw. Strg+K funktioniert weiter)', 'mediabees-all-in-one' ),
			'comments'    => __( 'Kommentar-Zähler/-Link entfernen', 'mediabees-all-in-one' ),
			'new_content' => __( 'Menü „Neue Inhalte“ entfernen', 'mediabees-all-in-one' ),
			'howdy'       => __( '„Willkommen“ entfernen', 'mediabees-all-in-one' ),
			'help'        => __( 'Hilfe-Tab und -Bereich entfernen', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * Standard: alle Elemente ausgewählt.
	 *
	 * @return array<string, bool>
	 */
	public static function defaults(): array {
		return array_fill_keys( array_keys( self::items() ), true );
	}

	/**
	 * Gespeicherte Auswahl.
	 *
	 * @return array<string, bool>
	 */
	public static function config(): array {
		$value = get_option( self::OPTION, null );
		if ( null === $value ) {
			return self::defaults();
		}
		return self::sanitize( $value );
	}

	/**
	 * Bereinigt die Auswahl. Fehlt die Option im Formular (alle Haken entfernt), ist alles aus.
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, bool>
	 */
	public static function sanitize( $value ): array {
		$value  = is_array( $value ) ? $value : array();
		$result = array();
		foreach ( array_keys( self::items() ) as $key ) {
			$result[ $key ] = ! empty( $value[ $key ] );
		}
		return $result;
	}

	/**
	 * Hooks registrieren.
	 */
	public function register(): void {
		add_action( 'admin_bar_menu', array( $this, 'clean' ), 999 );
		// Zusätzlich direkt vor der Ausgabe: WordPress und andere Plugins können Einträge
		// (z. B. „Willkommen, Name“) auch erst nach Priorität 999 hinzufügen.
		add_action( 'wp_before_admin_bar_render', array( $this, 'clean_before_render' ), PHP_INT_MAX );
		add_action( 'admin_head', array( $this, 'remove_help' ), 999 );
	}

	/**
	 * Letzter Durchgang unmittelbar vor der Ausgabe der Werkzeugleiste.
	 */
	public function clean_before_render(): void {
		global $wp_admin_bar;
		$this->clean( $wp_admin_bar );
	}

	/**
	 * Elemente aus der Werkzeugleiste entfernen.
	 *
	 * @param WP_Admin_Bar $admin_bar Werkzeugleiste.
	 */
	public function clean( $admin_bar ): void {
		if ( ! $admin_bar instanceof WP_Admin_Bar ) {
			return;
		}
		$config = self::config();

		foreach ( self::NODES as $key => $node_ids ) {
			if ( empty( $config[ $key ] ) ) {
				continue;
			}
			foreach ( $node_ids as $node_id ) {
				$admin_bar->remove_node( $node_id );
			}
		}

		if ( ! empty( $config['howdy'] ) ) {
			$this->remove_howdy( $admin_bar );
		}
	}

	/**
	 * „Willkommen, Name“ → „Name“. Profilbild und Benutzermenü bleiben erhalten.
	 *
	 * @param WP_Admin_Bar $admin_bar Werkzeugleiste.
	 */
	private function remove_howdy( WP_Admin_Bar $admin_bar ): void {
		$node = $admin_bar->get_node( 'my-account' );
		if ( ! $node || ! is_string( $node->title ) ) {
			return;
		}

		// Unabhängig von Sprache und Wortlaut („Willkommen, “, „Howdy, “ …): alles vor dem
		// Namen entfernen. WordPress umschließt den Namen mit <span class="display-name">.
		$position = strpos( $node->title, '<span class="display-name"' );
		if ( false !== $position ) {
			$title = substr( $node->title, $position );
		} else {
			// Unerwarteter Aufbau: Name und Profilbild selbst zusammensetzen.
			$user = wp_get_current_user();
			if ( ! $user || ! $user->exists() ) {
				return;
			}
			$title = '<span class="display-name">' . esc_html( $user->display_name ) . '</span>' . get_avatar( $user->ID, 26 );
		}

		$meta = is_array( $node->meta ?? null ) ? $node->meta : array();
		$user = wp_get_current_user();
		if ( $user && $user->exists() ) {
			// Beschriftung des Untermenüs für Screenreader ebenfalls ohne „Willkommen“.
			$meta['menu_title'] = $user->display_name;
		}

		$admin_bar->add_node(
			array(
				'id'    => 'my-account',
				'title' => $title,
				'meta'  => $meta,
			)
		);
	}

	/**
	 * Hilfe-Tab („Hilfe“ oben rechts) entfernen. Ohne Hilfe-Inhalte blendet WordPress
	 * den Button selbst aus.
	 */
	public function remove_help(): void {
		if ( empty( self::config()['help'] ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && method_exists( $screen, 'remove_help_tabs' ) ) {
			$screen->remove_help_tabs();
			if ( method_exists( $screen, 'set_help_sidebar' ) ) {
				$screen->set_help_sidebar( '' );
			}
		}
	}
}
