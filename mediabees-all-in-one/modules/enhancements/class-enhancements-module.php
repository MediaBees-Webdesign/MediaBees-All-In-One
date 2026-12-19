<?php
/**
 * Modul „Optimierungen“: mehrere kleine Funktionen, einzeln schaltbar
 * (angelehnt an „Admin and Site Enhancements“).
 *
 * @package MediaBees\AIO
 */

namespace MediaBees\AIO\Modules\Enhancements;

use MediaBees\AIO\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optimierungen-Modul.
 */
final class Enhancements_Module extends Module {

	/**
	 * Modul-ID.
	 */
	public const ID = 'enhancements';

	/**
	 * Option mit den Einstellungen.
	 */
	public const SETTINGS_OPTION = 'mbaio_enhancements_settings';

	/**
	 * Funktionen (Schlüssel => Klasse). Feste Liste, nichts wird dynamisch geladen.
	 */
	private const FEATURES = array(
		'classic_editor'        => Classic_Editor::class,
		'disable_comments'      => Disable_Comments::class,
		'disable_gravatar'      => Disable_Gravatar::class,
		'disable_emojis'        => Disable_Emojis::class,
		'duplicate'             => Duplicate_Content::class,
		'search_status'         => Search_Visibility_Status::class,
		'admin_menu'            => Admin_Menu::class,
		'admin_bar'             => Admin_Bar_Cleanup::class,
		'admin_footer'          => Admin_Footer::class,
		'login_branding'        => Login_Branding::class,
		'remove_jquery_migrate' => Remove_Jquery_Migrate::class,
		'dashboard_widgets'     => Dashboard_Widgets::class,
		'mediabees_card'        => Dashboard_Card::class,
		'last_login'            => Last_Login::class,
		'duplicate_menus'       => Menu_Duplicator::class,
		'mute_update_mails'     => Mute_Update_Mails::class,
	);

	/**
	 * Unteroptionen von Funktionen (Schlüssel => Standard).
	 */
	private const SUB_OPTIONS = array(
		'classic_widgets'     => true,
		'remove_block_styles' => false,
		'login_modern'        => true,
		'maintenance_page'    => true,
	);

	/**
	 * Farbe des modernen Login-Designs ('' = automatisch aus Elementor).
	 */
	public const LOGIN_COLOR_FALLBACK = '#2271b1';

	/**
	 * Altes Modul „Classic Editor“ (bis 1.7) – Option wird bei der Deinstallation entfernt.
	 */
	private const LEGACY_CLASSIC_EDITOR_OPTION = 'mbaio_classic_editor_settings';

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
		return __( 'Optimierungen', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Gutenberg aus, Admin-Menü und Admin-Bar anpassen, Kommentare, Emojis und mehr.', 'mediabees-all-in-one' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashicons-admin-tools';
	}

	/**
	 * {@inheritDoc}
	 */
	public function keywords(): array {
		return array(
			__( 'Classic Editor Gutenberg Block-Editor deaktivieren TinyMCE klassische Widgets Block-CSS', 'mediabees-all-in-one' ),
			__( 'Kommentare deaktivieren', 'mediabees-all-in-one' ),
			__( 'Gravatar Avatar Profilbild DSGVO', 'mediabees-all-in-one' ),
			__( 'Emojis', 'mediabees-all-in-one' ),
			__( 'Ladezeit Pagespeed jQuery Migrate entfernen Frontend schneller', 'mediabees-all-in-one' ),
			__( 'Duplizieren Kopieren Klonen', 'mediabees-all-in-one' ),
			__( 'Menü duplizieren Navigation kopieren Menüs', 'mediabees-all-in-one' ),
			__( 'Suchmaschinensichtbarkeit Indexieren noindex Admin-Bar Werkzeugleiste', 'mediabees-all-in-one' ),
			__( 'Anmeldeseite Login wp-login Logo Website-Identität Branding modernes Login-Design Markenfarbe', 'mediabees-all-in-one' ),
			__( 'Admin-Menü Seitenleiste Reihenfolge sortieren umbenennen ausblenden Menü reduzieren Alles anzeigen', 'mediabees-all-in-one' ),
			__( 'Admin-Bar Werkzeugleiste aufräumen WordPress-Logo Willkommen Howdy Hilfe Neue Inhalte Aktualisierungen', 'mediabees-all-in-one' ),
			__( 'Fußzeile Footer Danke für dein Vertrauen in WordPress Versionsnummer ausblenden', 'mediabees-all-in-one' ),
			__( 'Dashboard Widgets ausblenden Willkommen Übersicht aufräumen', 'mediabees-all-in-one' ),
			__( 'MediaBees-Karte Dashboard Willkommen Kontakt Telefon Bürozeiten Systemübersicht Server PHP-Version Datenbank Backup WPvivid Besucher', 'mediabees-all-in-one' ),
			__( 'Letzte Anmeldung Benutzerliste Login zuletzt angemeldet', 'mediabees-all-in-one' ),
			__( 'Wartungsseite Wartungsmodus Updates maintenance.php Briefly unavailable for scheduled maintenance', 'mediabees-all-in-one' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		$settings = self::settings();
		foreach ( self::FEATURES as $key => $class ) {
			if ( ! empty( $settings[ $key ] ) ) {
				( new $class() )->register();
			}
		}
		// Modernes Login-Design zeigt immer das Logo der Website (auch ohne „Website-Identität“).
		if ( ! empty( $settings['login_modern'] ) ) {
			if ( empty( $settings['login_branding'] ) ) {
				( new Login_Branding() )->register();
			}
			( new Login_Modern() )->register();
		}
		// Wartungsseite immer anmelden: legt die Datei an bzw. entfernt sie, wenn die Funktion aus ist.
		Maintenance_Page::register();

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
	public static function install_defaults(): void {
		add_option( self::SETTINGS_OPTION, self::default_settings() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_enable(): void {
		Maintenance_Page::mark_stale();
	}

	/**
	 * {@inheritDoc}
	 */
	public function on_disable(): void {
		Maintenance_Page::remove();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function on_plugin_deactivate(): void {
		Maintenance_Page::remove();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function uninstall(): void {
		Maintenance_Page::remove();
		delete_transient( Maintenance_Page::CHECK_TRANSIENT );
		delete_option( self::SETTINGS_OPTION );
		delete_option( self::LEGACY_CLASSIC_EDITOR_OPTION );
		delete_option( Admin_Menu::OPTION );
		delete_option( Admin_Bar_Cleanup::OPTION );
		delete_option( Dashboard_Widgets::OPTION );
		delete_option( Dashboard_Widgets::KNOWN_OPTION );
		Last_Login::uninstall();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function exportable_options(): array {
		return array(
			self::SETTINGS_OPTION     => array( self::class, 'sanitize_settings' ),
			Admin_Menu::OPTION        => array( Admin_Menu::class, 'sanitize' ),
			Admin_Bar_Cleanup::OPTION => array( Admin_Bar_Cleanup::class, 'sanitize' ),
			Dashboard_Widgets::OPTION => array( Dashboard_Widgets::class, 'sanitize' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function status_notice(): ?string {
		$plugin = self::settings()['classic_editor'] ? Classic_Editor::other_plugin() : null;
		if ( null === $plugin ) {
			return null;
		}
		return sprintf(
			/* translators: %s: Plugin-Name */
			__( 'Das Plugin „%s“ ist ebenfalls aktiv. Es stört nicht, wird aber nicht mehr gebraucht und kann deaktiviert werden.', 'mediabees-all-in-one' ),
			$plugin
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function settings_url(): ?string {
		return \MediaBees\AIO\Admin_Dashboard::page_url( Settings_Page::SLUG );
	}

	/**
	 * Standardeinstellungen. Block-Editor-Abschaltung und Admin-Bar-Bereinigung sind bewusst
	 * aus, weil sie das gewohnte Arbeiten bzw. Bild für alle Benutzer ändern.
	 *
	 * @return array<string, bool>
	 */
	public static function default_settings(): array {
		return array(
			'classic_editor'        => false,
			'classic_widgets'       => true,
			'remove_block_styles'   => false,
			'disable_comments'      => true,
			'disable_gravatar'      => true,
			'disable_emojis'        => true,
			'duplicate'             => true,
			'search_status'         => true,
			'admin_menu'            => true,
			'admin_bar'             => false,
			'admin_footer'          => false,
			'login_branding'        => true,
			'login_modern'          => true,
			'login_color'           => '',
			'remove_jquery_migrate' => false,
			'dashboard_widgets'     => false,
			'mediabees_card'        => true,
			'last_login'            => false,
			'duplicate_menus'       => false,
			'mute_update_mails'     => true,
			'maintenance_page'      => true,
			'maintenance_title'     => '',
		);
	}

	/**
	 * Aktuelle Einstellungen.
	 *
	 * @return array<string, bool|string>
	 */
	public static function settings(): array {
		$value = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		return self::sanitize_settings( array_merge( self::default_settings(), $value ) );
	}

	/**
	 * Bereinigt die Einstellungen (nur bekannte Schlüssel, Ja/Nein; Login-Farbe als #rrggbb oder '', Überschrift der Wartungsseite als Text).
	 *
	 * @param mixed $value Rohwert.
	 * @return array<string, bool|string>
	 */
	public static function sanitize_settings( $value ): array {
		$value  = is_array( $value ) ? $value : array();
		$result = array();
		foreach ( array_merge( array_keys( self::FEATURES ), array_keys( self::SUB_OPTIONS ) ) as $key ) {
			$result[ $key ] = ! empty( $value[ $key ] );
		}
		// Leer oder Haken „Automatisch“ = Elementor-Primärfarbe.
		$color                 = isset( $value['login_color'] ) && is_string( $value['login_color'] ) ? \MediaBees\AIO\Elementor_Colors::hex( $value['login_color'] ) : '';
		$result['login_color'] = ! empty( $value['login_color_auto'] ) ? '' : $color;
		// Überschrift der Wartungsseite ('' = Standard).
		$result['maintenance_title'] = Maintenance_Page::sanitize_title( $value['maintenance_title'] ?? '' );
		return $result;
	}
}
